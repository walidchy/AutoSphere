<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Vehicle;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class DocumentsController extends Controller
{
    private const VEHICLE_KINDS = ['registration', 'insurance', 'inspection', 'ownership', 'maintenance_receipt'];

    private const BOOKING_KINDS = ['contract', 'handover', 'return_report', 'pickup_photo', 'return_photo'];

    private const MIME_EXTENSIONS = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    private const PUBLIC_COLUMNS = ['id', 'kind', 'title', 'mime', 'bytes', 'expires_on', 'customer_visible', 'created_at'];

    public function vehicleIndex(Request $request, Vehicle $vehicle)
    {
        $this->vehicleAccess($request, $vehicle);
        return DB::table('documents')->where('vehicle_id', $vehicle->id)->orderByDesc('id')->get(self::PUBLIC_COLUMNS);
    }

    public function bookingIndex(Request $request, Booking $booking)
    {
        $staff = $this->bookingAccess($request, $booking);
        return DB::table('documents')->where('booking_id', $booking->id)
            ->when(!$staff, fn ($query) => $query->where('customer_visible', true))
            ->orderByDesc('id')->get(self::PUBLIC_COLUMNS);
    }

    public function vehicleUpload(Request $request, Vehicle $vehicle)
    {
        $this->vehicleAccess($request, $vehicle);
        return $this->store($request, 'vehicle_id', $vehicle->id, $vehicle->branch_id, self::VEHICLE_KINDS);
    }

    public function bookingUpload(Request $request, Booking $booking)
    {
        $this->bookingAccess($request, $booking);
        Access::roles($request->user(), ['branch_manager', 'rental_agent']);
        return $this->store($request, 'booking_id', $booking->id, $booking->branch_id, self::BOOKING_KINDS);
    }

    public function download(Request $request, int $document)
    {
        $record = DB::table('documents')->find($document);
        abort_unless($record, 404);
        if ($record->booking_id) {
            $booking = Booking::findOrFail($record->booking_id);
            $staff = $this->bookingAccess($request, $booking);
            abort_unless($staff || $record->customer_visible, 404);
            $branch = $booking->branch_id;
        } else {
            abort_unless($request->is('api/v1/staff/*'), 404);
            $vehicle = Vehicle::findOrFail($record->vehicle_id);
            $this->vehicleAccess($request, $vehicle);
            $branch = $vehicle->branch_id;
        }
        $storage = Storage::disk('local');
        abort_unless($storage->exists($record->storage_key), 404);
        Audit::record($request->user(), 'document.downloaded', 'document', $record->id, $branch);
        $extension = self::MIME_EXTENSIONS[$record->mime];
        return $storage->download($record->storage_key, 'autosphere-'.$record->kind.'-'.$record->id.'.'.$extension, [
            'Content-Type' => $record->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function store(Request $request, string $subjectColumn, int $subject, int $branch, array $kinds)
    {
        $data = $request->validate([
            'title' => 'required|string|max:140', 'kind' => 'required|in:'.implode(',', $kinds),
            'expires_on' => 'nullable|date_format:Y-m-d', 'customer_visible' => 'sometimes|boolean',
            'file' => 'required|file|max:5120|mimetypes:application/pdf,image/jpeg,image/png',
        ]);
        $file = $request->file('file');
        $mime = $file->getMimeType();
        $extension = self::MIME_EXTENSIONS[$mime] ?? null;
        abort_unless($extension, 422, 'Use a PDF, JPEG, or PNG file.');
        if (str_ends_with($data['kind'], '_photo')) {
            abort_unless(in_array($mime, ['image/jpeg', 'image/png'], true), 422, 'Vehicle photos must be JPEG or PNG.');
        }
        if ($mime === 'application/pdf') {
            $header = file_get_contents($file->getPathname(), length: 5);
            abort_unless($header === '%PDF-', 422, 'The file is an invalid PDF.');
        } else {
            $image = @getimagesize($file->getPathname());
            abort_unless($image && $image['mime'] === $mime && $image[0] <= 12000 && $image[1] <= 12000, 422, 'The image format or dimensions are invalid.');
        }
        $storage = Storage::disk('local');
        $path = $storage->putFileAs('documents', $file, Str::uuid().'.'.$extension);
        abort_unless($path, 500, 'The document could not be stored.');
        try {
            $document = DB::transaction(function () use ($data, $request, $path, $file, $mime, $subjectColumn, $subject, $branch) {
                if ($subjectColumn === 'vehicle_id') {
                    $vehicle = Vehicle::lockForUpdate()->findOrFail($subject);
                    $this->vehicleAccess($request, $vehicle);
                    $branch = $vehicle->branch_id;
                }
                $id = DB::table('documents')->insertGetId([
                    $subjectColumn => $subject, 'uploaded_by' => $request->user()->id, 'kind' => $data['kind'],
                    'title' => $data['title'], 'expires_on' => $data['expires_on'] ?? null, 'storage_key' => $path,
                    'mime' => $mime, 'bytes' => $file->getSize(), 'created_at' => now(), 'updated_at' => now(),
                    'customer_visible' => $subjectColumn === 'booking_id' && ($data['customer_visible'] ?? false),
                ]);
                Audit::record($request->user(), 'document.uploaded', 'document', $id, $branch);
                return DB::table('documents')->find($id, self::PUBLIC_COLUMNS);
            });
        } catch (Throwable $error) {
            $storage->delete($path);
            throw $error;
        }
        return response()->json($document, 201);
    }

    private function vehicleAccess(Request $request, Vehicle $vehicle): void
    {
        Access::roles($request->user(), ['branch_manager', 'fleet_manager']);
        Access::branch($request->user(), $vehicle->branch_id);
    }

    private function bookingAccess(Request $request, Booking $booking): bool
    {
        $staff = $request->is('api/v1/staff/*');
        $actor = $request->user();
        if ($staff) {
            Access::roles($actor, ['branch_manager', 'rental_agent']);
            Access::branch($actor, $booking->branch_id);
        } else {
            abort_unless($actor->id === $booking->user_id, 404);
        }
        return $staff;
    }
}
