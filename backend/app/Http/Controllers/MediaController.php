<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Access;
use App\Services\Audit;
use App\Services\MediaImages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class MediaController extends Controller
{
    private const ROLES = ['content_manager', 'fleet_manager', 'branch_manager'];

    private const UPLOAD = 'required|file|max:8192|mimetypes:image/jpeg,image/png,image/webp';

    public function index(Request $request)
    {
        $actor = $request->user();
        Access::roles($actor, self::ROLES);
        $filters = $request->validate([
            'q' => 'nullable|string|max:80', 'collection' => 'nullable|string|max:80',
            'scope' => 'nullable|in:global,vehicle', 'branch_id' => 'nullable|integer|min:1',
        ]);
        $query = $this->editable($actor);
        if (($filters['scope'] ?? null) === 'global') {
            $query->whereNull('branch_id');
        } elseif (($filters['scope'] ?? null) === 'vehicle') {
            $query->where(fn ($scope) => $scope->where('branch_id', $filters['branch_id'] ?? $actor->branch_id ?? -1)
                ->when($actor->role === 'owner', fn ($owned) => $owned->orWhereNull('branch_id')));
        }
        if ($filters['collection'] ?? null) {
            $query->where('collection', $filters['collection']);
        }
        if ($filters['q'] ?? null) {
            $pattern = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn ($search) => $search->where('title', 'ilike', $pattern)
                ->orWhere('alt_text', 'ilike', $pattern)->orWhere('collection', 'ilike', $pattern));
        }

        return $query->latest()->orderByDesc('id')->paginate(16)->through(fn (MediaAsset $asset) => $this->describe($asset));
    }

    public function store(Request $request, MediaImages $images)
    {
        $actor = $request->user();
        Access::roles($actor, self::ROLES);
        $data = $request->validate([
            ...$this->metadataRules(), 'branch_id' => 'nullable|integer|exists:branches,id', 'file' => self::UPLOAD,
        ]);
        $branch = $data['branch_id'] ?? $actor->branch_id;
        if ($actor->role === 'content_manager') {
            abort_if($branch !== null, 403);
        } elseif ($actor->role !== 'owner') {
            abort_unless($branch !== null && (int) $branch === $actor->branch_id, 403);
        }
        $processed = $images->encode($data['file']);
        $asset = new MediaAsset([
            'title' => $data['title'], 'alt_text' => $data['alt_text'], 'collection' => $data['collection'] ?? null,
            'branch_id' => $branch, 'uploaded_by' => $actor->id,
            'revision' => Str::uuid()->toString(), 'width' => $processed['width'], 'height' => $processed['height'],
        ]);
        $asset->setAttribute('id', $asset->newUniqueId());
        $images->write($asset->id, $asset->revision, $processed['variants']);
        try {
            DB::transaction(function () use ($actor, $asset) {
                $asset->save();
                Audit::record($actor, 'media.uploaded', 'media', $asset->id, $asset->branch_id);
            });
        } catch (Throwable $error) {
            $images->remove($asset->id, $asset->revision);
            throw $error;
        }

        return response()->json($this->describe($asset), 201);
    }

    public function update(Request $request, string $id)
    {
        $actor = $request->user();
        Access::roles($actor, self::ROLES);
        $data = $request->validate($this->metadataRules());
        $asset = DB::transaction(function () use ($actor, $id, $data) {
            $asset = $this->editable($actor)->lockForUpdate()->findOrFail($id);
            $asset->update($data);
            Audit::record($actor, 'media.updated', 'media', $asset->id, $asset->branch_id);

            return $asset;
        });

        return $this->describe($asset);
    }

    public function replace(Request $request, string $id, MediaImages $images)
    {
        $actor = $request->user();
        Access::roles($actor, self::ROLES);
        $this->editable($actor)->findOrFail($id);
        $data = $request->validate(['file' => self::UPLOAD]);
        $processed = $images->encode($data['file']);
        $revision = Str::uuid()->toString();
        $images->write($id, $revision, $processed['variants']);
        try {
            [$asset, $previous] = DB::transaction(function () use ($actor, $id, $revision, $processed) {
                $asset = $this->editable($actor)->lockForUpdate()->findOrFail($id);
                $previous = $asset->revision;
                $asset->update(['revision' => $revision, 'width' => $processed['width'], 'height' => $processed['height']]);
                Audit::record($actor, 'media.replaced', 'media', $id, $asset->branch_id);

                return [$asset, $previous];
            });
        } catch (Throwable $error) {
            $images->remove($id, $revision);
            throw $error;
        }
        $images->remove($id, $previous);

        return $this->describe($asset);
    }

    public function usage(Request $request, string $id): array
    {
        $actor = $request->user();
        Access::roles($actor, self::ROLES);
        $asset = $this->editable($actor)->findOrFail($id);
        $vehicles = DB::table('vehicle_media')->join('vehicles', 'vehicles.id', '=', 'vehicle_media.vehicle_id')
            ->where('vehicle_media.media_asset_id', $id);
        if ($actor->role !== 'owner') {
            $vehicles->where('vehicles.branch_id', $actor->branch_id ?? -1);
        }

        return [
            'vehicles' => $vehicles->orderBy('vehicles.reference')->limit(50)->get(['vehicles.id', 'vehicles.reference']),
            'content' => $asset->branch_id === null ? $this->contentUsage($id)->orderBy('slug')->limit(50)->get(['kind', 'slug', 'locale']) : [],
            'revisions' => DB::table('website_revisions')->where('media_asset_id', $id)->count(),
            'in_use' => $this->inUse($id),
        ];
    }

    public function destroy(Request $request, string $id, MediaImages $images)
    {
        $actor = $request->user();
        Access::roles($actor, self::ROLES);
        $revision = DB::transaction(function () use ($actor, $id) {
            $asset = $this->editable($actor)->lockForUpdate()->findOrFail($id);
            abort_if($this->inUse($id), 409, 'Remove the image from all listings and content before deleting it.');
            $asset->delete();
            Audit::record($actor, 'media.deleted', 'media', $id, $asset->branch_id);

            return $asset->revision;
        });
        $images->remove($id, $revision);

        return response()->noContent();
    }

    public function published(string $id, string $variant)
    {
        $asset = MediaAsset::findOrFail($id);
        $listed = Vehicle::listed()->whereExists(fn ($query) => $query->selectRaw('1')->from('vehicle_media')
            ->whereColumn('vehicle_media.vehicle_id', 'vehicles.id')->where('media_asset_id', $id))->exists();
        $editorial = DB::table('website_entries')->where('published_media_id', $id)->whereNotNull('published')
            ->where('published_at', '<=', now())->exists();
        abort_unless($listed || $editorial, 404);

        return $this->stream($asset, $variant, 'public, max-age=60');
    }

    public function preview(Request $request, string $id, string $variant)
    {
        $actor = $request->user();
        Access::roles($actor, self::ROLES);
        $asset = $this->editable($actor)->find($id);
        if (!$asset && in_array($actor->role, ['fleet_manager', 'branch_manager'], true)
            && DB::table('vehicle_media')->join('vehicles', 'vehicles.id', '=', 'vehicle_media.vehicle_id')
                ->where('media_asset_id', $id)->where('vehicles.branch_id', $actor->branch_id ?? -1)->exists()) {
            $asset = MediaAsset::find($id);
        }
        abort_unless($asset, 404);

        return $this->stream($asset, $variant, 'private, no-store');
    }

    private function stream(MediaAsset $asset, string $variant, string $cache)
    {
        $stream = Storage::disk('local')->readStream(MediaImages::path($asset->id, $asset->revision, $variant));
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, ['Content-Type' => 'image/webp', 'Cache-Control' => $cache, 'X-Content-Type-Options' => 'nosniff']);
    }

    private function editable(User $actor): Builder
    {
        return match ($actor->role) {
            'owner' => MediaAsset::query(),
            'content_manager' => MediaAsset::whereNull('branch_id'),
            default => MediaAsset::where('branch_id', $actor->branch_id ?? -1),
        };
    }

    private function describe(MediaAsset $asset): array
    {
        return [
            ...$asset->photo(preview: true), 'branch_id' => $asset->branch_id, 'collection' => $asset->collection,
            'width' => $asset->width, 'height' => $asset->height, 'created_at' => $asset->created_at,
        ];
    }

    private function metadataRules(): array
    {
        return ['title' => 'required|string|max:120', 'alt_text' => 'required|string|max:250', 'collection' => 'nullable|string|max:80'];
    }

    private function contentUsage(string $id)
    {
        return DB::table('website_entries')->where(fn ($entry) => $entry->where('draft_media_id', $id)->orWhere('published_media_id', $id));
    }

    private function inUse(string $id): bool
    {
        return DB::table('vehicle_media')->where('media_asset_id', $id)->exists()
            || $this->contentUsage($id)->exists() || DB::table('website_revisions')->where('media_asset_id', $id)->exists();
    }
}
