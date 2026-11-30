<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Stores uploaded images privately (storage/app/private) with EXIF rotation fixed and a thumbnail. */
class ImageService
{
    public function store(UploadedFile $file, string $dir, int $max = 1800, int $thumb = 480): array
    {
        $src = $this->load($file->getRealPath());
        $src = $this->orient($src, $file->getRealPath());
        $name = now()->format('Ymd-His').'-'.Str::random(6).'.jpg';

        [$main, $w, $h] = $this->resize($src, $max);
        [$small] = $this->resize($src, $thumb);

        $path = trim($dir, '/').'/'.$name;
        $thumbPath = trim($dir, '/').'/thumbs/'.$name;
        Storage::disk('local')->put($path, $this->jpeg($main, 86));
        Storage::disk('local')->put($thumbPath, $this->jpeg($small, 80));

        return ['path' => $path, 'thumb_path' => $thumbPath, 'width' => $w, 'height' => $h];
    }

    /** JPEG bytes at a max size, for sending to Claude. */
    public function forAi(string $absolutePath, int $max = 1568): string
    {
        [$img] = $this->resize($this->load($absolutePath), $max);

        return $this->jpeg($img, 85);
    }

    private function load(string $path): \GdImage
    {
        $data = file_get_contents($path);
        $img = @imagecreatefromstring($data);
        if (! $img) {
            throw new RuntimeException('Unsupported image. Please upload a JPEG, PNG or WebP.');
        }

        return $img;
    }

    private function orient(\GdImage $img, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data($path);
        $o = $exif['Orientation'] ?? 1;

        return match ((int) $o) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => $img,
        };
    }

    private function resize(\GdImage $src, int $max): array
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, $max / max($w, $h));
        $nw = (int) round($w * $scale);
        $nh = (int) round($h * $scale);
        if ($scale >= 1) {
            return [$src, $w, $h];
        }
        $dst = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return [$dst, $nw, $nh];
    }

    private function jpeg(\GdImage $img, int $q): string
    {
        // Flatten transparency (PNG screenshots) onto white.
        $w = imagesx($img);
        $h = imagesy($img);
        $bg = imagecreatetruecolor($w, $h);
        imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
        imagecopy($bg, $img, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($bg, null, $q);

        return (string) ob_get_clean();
    }
}
