<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class MediaImages
{
    private const TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    public const VARIANTS = ['small' => 480, 'large' => 1600];

    public static function supported(): bool
    {
        return extension_loaded('gd') && (gd_info()['WebP Support'] ?? false);
    }

    public function encode(UploadedFile $file): array
    {
        abort_unless(self::supported(), 503, 'Image processing is temporarily unavailable.');
        $bytes = $file->get();
        $size = @getimagesizefromstring($bytes);
        if (!$size || !in_array($size[2], self::TYPES, true) || $size['mime'] !== $file->getMimeType()
            || $size[0] > 6000 || $size[1] > 6000 || $size[0] * $size[1] > 16000000) {
            throw ValidationException::withMessages(['file' => 'Choose a valid JPEG, PNG or WebP image under 16 megapixels.']);
        }
        $source = @imagecreatefromstring($bytes);
        if (!$source) {
            throw ValidationException::withMessages(['file' => 'The image could not be decoded.']);
        }
        $image = $size[2] === IMAGETYPE_JPEG ? $this->orientJpeg($source, $file) : $source;
        $variants = [];
        foreach (self::VARIANTS as $name => $longEdge) {
            $scale = min(1, $longEdge / max(imagesx($image), imagesy($image)));
            $width = max(1, (int) round(imagesx($image) * $scale));
            $height = max(1, (int) round(imagesy($image) * $scale));
            $variant = imagecreatetruecolor($width, $height);
            if (!$variant) {
                throw new RuntimeException('Could not allocate image variant.');
            }
            imagealphablending($variant, false);
            imagesavealpha($variant, true);
            if (!imagecopyresampled($variant, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image))) {
                throw new RuntimeException('Could not resize image.');
            }
            ob_start();
            try {
                $encoded = imagewebp($variant, null, 83);
                $output = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            if (!$encoded || !is_string($output) || strlen($output) < 12 || substr($output, 8, 4) !== 'WEBP') {
                throw new RuntimeException('Could not encode image variant.');
            }
            $variants[$name] = $output;
        }

        return ['width' => imagesx($image), 'height' => imagesy($image), 'variants' => $variants];
    }

    public function write(string $asset, string $revision, array $variants): void
    {
        $storage = Storage::disk('local');
        try {
            foreach ($variants as $variant => $data) {
                if (!$storage->put(self::path($asset, $revision, $variant), $data)) {
                    throw new RuntimeException('Image storage could not be written.');
                }
            }
        } catch (Throwable $error) {
            $this->remove($asset, $revision);
            throw $error;
        }
    }

    public function remove(string $asset, string $revision): void
    {
        if (!Storage::disk('local')->deleteDirectory('marketing/'.$asset.'/'.$revision)) {
            logger()->warning('Image revision could not be removed.', ['asset' => $asset, 'revision' => $revision]);
        }
    }

    public static function path(string $asset, string $revision, string $variant): string
    {
        return 'marketing/'.$asset.'/'.$revision.'/'.$variant.'.webp';
    }

    private function orientJpeg(GdImage $image, UploadedFile $file): GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = (int) (@exif_read_data($file->getPathname(), 'IFD0')['Orientation'] ?? 1);
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }
}
