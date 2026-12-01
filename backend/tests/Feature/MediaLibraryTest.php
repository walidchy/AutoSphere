<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_scoped_media_can_be_reordered_replaced_and_deleted_after_detaching(): void
    {
        Storage::fake('local');
        $origin = DB::table('branches')->insertGetId(['name' => 'North', 'city' => 'Tangier', 'address' => 'Demo address']);
        $remote = DB::table('branches')->insertGetId(['name' => 'South', 'city' => 'Rabat', 'address' => 'Demo address']);
        $category = DB::table('categories')->insertGetId(['name' => 'Compact', 'slug' => 'compact']);
        $vehicle = Vehicle::create(['branch_id' => $origin, 'category_id' => $category, 'reference' => 'MEDIA-V1',
            'slug' => 'media-vehicle', 'brand' => 'Dacia', 'model' => 'Sandero', 'year' => 2024, 'published' => false]);
        $staff = User::factory()->create(['role' => 'fleet_manager', 'branch_id' => $origin]);
        $outside = User::factory()->create(['role' => 'fleet_manager', 'branch_id' => $remote]);
        $root = '/api/v1/staff/media';
        $gallery = '/api/v1/staff/vehicles/'.$vehicle->id.'/gallery';

        $this->actingAs(User::factory()->create())->getJson($root)->assertForbidden();
        $this->actingAs($staff)->post($root, [
            'title' => 'Fake photo', 'alt_text' => 'Fake photo', 'file' => UploadedFile::fake()->create('fake.svg', 5, 'image/svg+xml'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
        $front = $this->upload($staff, 'Front view');
        $side = $this->upload($staff, 'Side view');
        $this->getJson($root.'?collection=Showroom&q=front')->assertJsonPath('total', 1);
        $first = $this->get($front['small'])->assertOk()->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([480, 300], array_slice(getimagesizefromstring($first->streamedContent()), 0, 2));
        $this->assertStringNotContainsString('original source marker', $first->streamedContent());
        $public = '/api/v1/media/'.$front['id'].'/large';
        $this->get($public)->assertNotFound();
        $this->actingAs($outside)->get($front['small'])->assertNotFound();
        $this->getJson($root)->assertJsonPath('total', 0);
        $this->putJson($gallery, ['images' => [$front['id']]])->assertForbidden();

        $this->actingAs($staff)->putJson($gallery, ['images' => [$front['id'], $front['id']]])->assertUnprocessable();
        $this->putJson($gallery, ['images' => [$front['id'], $side['id']]])->assertOk()->assertJsonPath('0.id', $front['id']);
        $this->get($public)->assertNotFound();
        $vehicle->update(['published' => true]);
        $this->get($public)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->deleteJson($root.'/'.$front['id'])->assertConflict();
        $this->getJson($root.'/'.$front['id'].'/usage')->assertJsonPath('vehicles.0.reference', 'MEDIA-V1');
        $this->putJson($gallery, ['images' => [$side['id'], $front['id']]])->assertOk()->assertJsonPath('0.id', $side['id']);
        $this->getJson('/api/v1/catalog/vehicles/media-vehicle')->assertJsonPath('gallery.0.alt', 'Side view');
        $listing = $this->getJson('/api/v1/catalog')->assertOk()->json('data.0.image');
        $this->assertStringContainsString($side['id'], $listing);

        $new = $this->post($root.'/'.$front['id'].'/replace', ['file' => $this->image(600, 320)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('width', 600)->json();
        $this->assertNotSame($front['large'], $new['large']);
        $this->get($public)->assertOk();
        $this->putJson($gallery, ['images' => []])->assertOk()->assertExactJson([]);
        $this->get($public)->assertNotFound();
        $this->deleteJson($root.'/'.$front['id'])->assertNoContent();
        $this->assertDatabaseMissing('media_assets', ['id' => $front['id']]);
        $this->assertSame([], Storage::disk('local')->allFiles('marketing/'.$front['id']));
    }

    public function test_editorial_cover_stays_private_until_publication(): void
    {
        Storage::fake('local');
        $editor = User::factory()->create(['role' => 'content_manager']);
        $media = $this->upload($editor, 'Editorial photo');
        $url = '/api/v1/media/'.$media['id'].'/large';
        $content = ['kind' => 'guide', 'locale' => 'en', 'slug' => 'demo-media', 'cover_media_id' => $media['id'],
            'content' => ['title' => 'Demo guide', 'body' => 'Demo article']];
        $entry = $this->postJson('/api/v1/staff/content', $content + ['action' => 'draft'])
            ->assertOk()->assertJsonPath('media.id', $media['id'])->json('id');
        $this->get($url)->assertNotFound();
        $this->get($media['large'])->assertOk();
        $path = '/api/v1/staff/content/'.$entry;
        $this->postJson($path, $content + ['action' => 'publish'])->assertOk();
        $this->get($url)->assertOk();
        $this->getJson('/api/v1/content?kind=guide&slug=demo-media')->assertOk()->assertJsonPath('content.cover_alt', 'Editorial photo');
        $this->postJson($path, $content + ['action' => 'unpublish'])->assertOk();
        $this->get($url)->assertNotFound();
        $this->getJson($path.'/revisions')->assertJsonPath('0.media.id', $media['id']);
        $this->deleteJson('/api/v1/staff/media/'.$media['id'])->assertConflict();
    }

    private function upload(User $actor, string $title): array
    {
        return $this->actingAs($actor)->post('/api/v1/staff/media', [
            'file' => $this->image(800, 500), 'title' => $title, 'alt_text' => $title, 'collection' => 'Showroom',
        ], ['Accept' => 'application/json'])->assertCreated()->json();
    }

    private function image(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 25, 130, 90));
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();

        return UploadedFile::fake()->createWithContent('fixture.png', $bytes.'original source marker');
    }
}
