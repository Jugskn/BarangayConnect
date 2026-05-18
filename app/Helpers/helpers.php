<?php

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

if (! function_exists('public_storage_disk')) {
    function public_storage_disk(): string
    {
        return 'public';
    }
}

if (! function_exists('public_storage_uses_s3')) {
    function public_storage_uses_s3(): bool
    {
        return config('filesystems.disks.public.driver') === 's3';
    }
}

if (! function_exists('public_storage_url')) {
    function public_storage_url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        $relative = ltrim(preg_replace('#^/?storage/#', '', $path), '/');

        if (! Storage::disk(public_storage_disk())->exists($relative)) {
            return null;
        }

        return Storage::disk(public_storage_disk())->url($relative);
    }
}

if (! function_exists('public_storage_download')) {
    function public_storage_download(string $path, ?string $name = null): StreamedResponse
    {
        $relative = ltrim(preg_replace('#^/?storage/#', '', $path), '/');

        return Storage::disk(public_storage_disk())->download($relative, $name);
    }
}

if (! function_exists('public_storage_write_csv')) {
    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    function public_storage_write_csv(string $path, array $rows): void
    {
        $handle = fopen('php://temp', 'r+');

        if ($rows !== []) {
            fputcsv($handle, array_keys($rows[0]));
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
        }

        rewind($handle);
        Storage::disk(public_storage_disk())->put($path, stream_get_contents($handle) ?: '');
        fclose($handle);
    }
}
