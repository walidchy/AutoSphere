<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Services\Access;
use App\Services\Audit;
use App\Services\RentalDates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ContentController extends Controller
{
    public function published(Request $request)
    {
        $data = $request->validate([
            'kind' => 'required|in:page,guide,faq',
            'locale' => 'sometimes|in:en,fr,ar',
            'slug' => 'sometimes|alpha_dash:ascii|max:100',
            'q' => 'sometimes|string|max:80',
        ]);
        $locale = $data['locale'] ?? 'en';
        $query = DB::table('website_entries')->where('kind', $data['kind'])
            ->whereIn('locale', [$locale, 'en'])->whereNotNull('published')->where('published_at', '<=', now())
            ->when($data['slug'] ?? null, fn ($query, $slug) => $query->where('slug', $slug))
            ->when($data['q'] ?? null, fn ($query, $term) => $query->whereRaw(
                "lower(published->>'title') like ?", ['%'.addcslashes(strtolower($term), '\\%_').'%']));

        $entries = $query->orderByRaw('case when locale = ? then 0 else 1 end', [$locale])
            ->orderByDesc('published_at')->limit(100)->get()->unique('slug')->values();
        $covers = MediaAsset::whereIn('id', $entries->pluck('published_media_id')->filter()->unique())->get()->keyBy('id');
        $entries = $entries->map(function ($entry) use ($covers) {
            $copy = json_decode($entry->published, true, flags: JSON_THROW_ON_ERROR);
            if ($media = $covers->get($entry->published_media_id)) {
                $copy['cover'] = $media->url();
                $copy['cover_alt'] = $media->alt_text;
            }

            return ['slug' => $entry->slug, 'kind' => $entry->kind, 'locale' => $entry->locale,
                'content' => $copy, 'published_at' => $entry->published_at];
        });
        if (isset($data['slug'])) {
            abort_if($entries->isEmpty(), 404);
            return $entries->first();
        }
        return $entries;
    }

    public function index(Request $request)
    {
        Access::roles($request->user(), ['content_manager']);
        $entries = DB::table('website_entries')->orderByDesc('updated_at')->orderByDesc('id')->paginate(25);
        $covers = $this->previews($entries->getCollection(), 'draft_media_id');

        return $entries->through(fn ($entry) => $this->editable($entry, $covers->get($entry->draft_media_id)));
    }

    public function save(Request $request, ?int $id = null)
    {
        $actor = $request->user();
        Access::roles($actor, ['content_manager']);
        $data = $request->validate([
            'kind' => 'required|in:page,guide,faq',
            'locale' => 'required|in:en,fr,ar',
            'slug' => ['required', 'alpha_dash:ascii', 'max:100', Rule::unique('website_entries')->where(
                fn ($query) => $query->where('kind', is_string($request->input('kind')) ? $request->input('kind') : '')->where('locale', is_string($request->input('locale')) ? $request->input('locale') : '')
            )->ignore($id)],
            'action' => 'required|in:draft,publish,unpublish',
            'cover_media_id' => 'nullable|uuid',
            'publish_at' => 'nullable|string|size:16',
            'content' => 'required|array:title,summary,body,cover,tags',
            'content.title' => 'required|string|max:120',
            'content.summary' => 'nullable|string|max:240',
            'content.body' => 'required|string|max:18000',
            'content.cover' => ['nullable', 'string', 'max:300', 'regex:~^(?:/images/(?:[a-z0-9-]+/)?[a-zA-Z0-9._-]+|https://[^\s]+)$~D'],
            'content.tags' => 'nullable|string|max:200',
        ]);
        abort_if(!$id && $data['action'] === 'unpublish', 422, 'Only existing content can be unpublished.');
        return DB::transaction(function () use ($actor, $data, $id) {
            $current = $id ? DB::table('website_entries')->lockForUpdate()->find($id) : null;
            if ($id) {
                abort_unless($current, 404);
                abort_unless($current->slug === $data['slug'] && $current->kind === $data['kind'] && $current->locale === $data['locale'],
                    422, 'Create a new entry to change the kind, locale, or address.');
            }
            $mediaId = array_key_exists('cover_media_id', $data) ? $data['cover_media_id'] : ($current->draft_media_id ?? null);
            $media = $mediaId ? MediaAsset::whereNull('branch_id')->lockForUpdate()->find($mediaId) : null;
            abort_if($mediaId && !$media, 422, 'Choose an image from the editorial media collection.');
            $content = json_encode($data['content'], JSON_THROW_ON_ERROR);
            $updated = ['draft' => $content, 'draft_media_id' => $mediaId, 'updated_at' => now()];
            if ($data['action'] === 'publish') {
                $publishedAt = isset($data['publish_at']) ? RentalDates::parse($data['publish_at'], 'publish_at') : now();
                $updated += ['published' => $content, 'published_at' => $publishedAt, 'published_media_id' => $mediaId];
            } elseif ($data['action'] === 'unpublish') {
                $updated += ['published' => null, 'published_at' => null, 'published_media_id' => null];
            }
            if ($id) {
                DB::table('website_entries')->where('id', $id)->update($updated);
            } else {
                $id = DB::table('website_entries')->insertGetId([
                    ...$updated, 'kind' => $data['kind'], 'slug' => $data['slug'], 'locale' => $data['locale'], 'created_at' => now(),
                ]);
            }
            DB::table('website_revisions')->insert(['website_entry_id' => $id, 'user_id' => $actor->id,
                'action' => $data['action'], 'content' => $content, 'media_asset_id' => $mediaId, 'created_at' => now()]);
            Audit::record($actor, 'content.'.$data['action'], 'website_entry', $id);
            return $this->editable(DB::table('website_entries')->find($id), $media);
        });
    }

    public function revisions(Request $request, int $id)
    {
        Access::roles($request->user(), ['content_manager']);
        $history = DB::table('website_revisions')->where('website_entry_id', $id)->latest('id')->limit(25)
            ->get(['id', 'action', 'content', 'created_at', 'media_asset_id']);
        $covers = $this->previews($history, 'media_asset_id');

        return $history->map(fn ($row) => [
                'id' => $row->id, 'action' => $row->action, 'created_at' => $row->created_at,
                'content' => json_decode($row->content, true, flags: JSON_THROW_ON_ERROR),
                'media' => $covers->get($row->media_asset_id)?->photo(preview: true),
            ]);
    }

    private function previews(\Illuminate\Support\Collection $rows, string $key): \Illuminate\Support\Collection
    {
        return MediaAsset::whereIn('id', $rows->pluck($key)->filter()->unique())->get()->keyBy('id');
    }

    private function editable(object $entry, ?MediaAsset $media): array
    {
        return [
            'id' => $entry->id, 'kind' => $entry->kind, 'locale' => $entry->locale, 'slug' => $entry->slug,
            'published_at' => $entry->published_at,
            'draft' => json_decode($entry->draft ?? '{}', true, flags: JSON_THROW_ON_ERROR),
            'media' => $media?->photo(preview: true),
        ];
    }
}
