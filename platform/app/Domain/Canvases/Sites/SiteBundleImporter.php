<?php

namespace App\Domain\Canvases\Sites;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Unpacks an uploaded static site (.zip or a single .html) into a private directory (ADR-011).
 * Every limit is enforced while copying bytes, because zip headers can lie about sizes.
 */
class SiteBundleImporter
{
    public const DISK = 'local';

    public const MAX_FILES = 500;

    public const MAX_TOTAL_BYTES = 100 * 1024 * 1024;

    public const MAX_FILE_BYTES = 25 * 1024 * 1024;

    /** Extension => Content-Type served for it. Anything else is skipped on import. */
    public const TYPES = [
        'html' => 'text/html; charset=UTF-8', 'htm' => 'text/html; charset=UTF-8',
        'css' => 'text/css; charset=UTF-8', 'js' => 'text/javascript; charset=UTF-8', 'mjs' => 'text/javascript; charset=UTF-8',
        'json' => 'application/json', 'map' => 'application/json', 'webmanifest' => 'application/manifest+json',
        'txt' => 'text/plain; charset=UTF-8', 'xml' => 'application/xml', 'svg' => 'image/svg+xml',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'avif' => 'image/avif', 'ico' => 'image/x-icon', 'bmp' => 'image/bmp',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf', 'eot' => 'application/vnd.ms-fontobject',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg',
        'pdf' => 'application/pdf',
    ];

    /**
     * @return array{root: string, entry: string, files: int, skipped: int, bytes: int}
     */
    public function import(int $workspaceId, UploadedFile $file): array
    {
        $root = "workspaces/{$workspaceId}/sites/".Str::lower((string) Str::ulid());
        $extension = strtolower($file->getClientOriginalExtension());

        try {
            $result = in_array($extension, ['html', 'htm'], true)
                ? $this->importSingleHtml($root, $file)
                : $this->importZip($root, $file);
        } catch (\Throwable $exception) {
            Storage::disk(self::DISK)->deleteDirectory($root);

            throw $exception;
        }

        return ['root' => $root, ...$result];
    }

    public function discard(string $root): void
    {
        Storage::disk(self::DISK)->deleteDirectory($root);
    }

    /** @return array{entry: string, files: int, skipped: int, bytes: int} */
    private function importSingleHtml(string $root, UploadedFile $file): array
    {
        $size = (int) $file->getSize();
        if ($size > self::MAX_FILE_BYTES) {
            throw ValidationException::withMessages(['file' => 'Files can be up to 25 MB.']);
        }
        Storage::disk(self::DISK)->put($root.'/index.html', (string) file_get_contents($file->getRealPath()));

        return ['entry' => 'index.html', 'files' => 1, 'skipped' => 0, 'bytes' => $size];
    }

    /** @return array{entry: string, files: int, skipped: int, bytes: int} */
    private function importZip(string $root, UploadedFile $file): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file->getRealPath(), ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['file' => 'Upload a .zip of your site, or a single .html file.']);
        }

        try {
            $entries = $this->safeEntries($zip);
            if ($entries === []) {
                throw ValidationException::withMessages(['file' => 'The .zip has no web files.']);
            }
            if (count($entries) > self::MAX_FILES) {
                throw ValidationException::withMessages(['file' => 'A site can have up to '.self::MAX_FILES.' files.']);
            }

            $prefix = $this->commonFolder(array_column($entries, 'path'));
            $disk = Storage::disk(self::DISK);
            $total = 0;
            $written = [];

            foreach ($entries as ['index' => $index, 'path' => $path]) {
                $relative = $prefix !== '' ? substr($path, strlen($prefix)) : $path;
                $stream = $zip->getStreamIndex($index);
                if ($stream === false) {
                    continue;
                }
                $bytes = '';
                while (! feof($stream)) {
                    $chunk = fread($stream, 1024 * 1024);
                    if ($chunk === false) {
                        break;
                    }
                    $bytes .= $chunk;
                    if (strlen($bytes) > self::MAX_FILE_BYTES) {
                        fclose($stream);
                        throw ValidationException::withMessages(['file' => "A file in the .zip is larger than 25 MB ({$relative})."]);
                    }
                    if ($total + strlen($bytes) > self::MAX_TOTAL_BYTES) {
                        fclose($stream);
                        throw ValidationException::withMessages(['file' => 'The unpacked site is larger than 100 MB.']);
                    }
                }
                fclose($stream);
                $total += strlen($bytes);
                $disk->put($root.'/'.$relative, $bytes);
                $written[] = $relative;
            }

            $entry = $this->entry($written);
            if ($entry === null) {
                throw ValidationException::withMessages(['file' => 'The .zip needs at least one .html page (ideally index.html).']);
            }

            $fileEntries = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $fileEntries += str_ends_with((string) $zip->getNameIndex($i), '/') ? 0 : 1;
            }

            return ['entry' => $entry, 'files' => count($written), 'skipped' => $fileEntries - count($written), 'bytes' => $total];
        } finally {
            $zip->close();
        }
    }

    /**
     * Entries that are safe to unpack: regular web files with clean relative paths.
     *
     * @return list<array{index: int, path: string}>
     */
    private function safeEntries(ZipArchive $zip): array
    {
        $entries = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);
            $path = $this->cleanPath($name);
            if ($path === null || str_ends_with($name, '/')) {
                continue;
            }
            // Unix mode in the upper 16 bits of the external attributes: skip symlinks.
            if ($zip->getExternalAttributesIndex($index, $opsys, $attributes) && $opsys === ZipArchive::OPSYS_UNIX && ((($attributes >> 16) & 0170000) === 0120000)) {
                continue;
            }
            if (! array_key_exists(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::TYPES)) {
                continue;
            }
            $entries[] = ['index' => $index, 'path' => $path];
            if (count($entries) > self::MAX_FILES) {
                break;
            }
        }

        return $entries;
    }

    /** A clean relative path, or null for anything unsafe or junk. */
    public function cleanPath(string $name): ?string
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\') || strlen($name) > 255) {
            return null;
        }
        if (str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name)) {
            return null;
        }
        $segments = explode('/', $name);
        foreach ($segments as $segment) {
            if ($segment === '..' || $segment === '.') {
                return null;
            }
            if ($segment !== '' && ($segment[0] === '.' || $segment === '__MACOSX')) {
                return null;
            }
        }
        $clean = implode('/', array_filter($segments, fn ($segment) => $segment !== ''));

        return $clean === '' ? null : $clean;
    }

    /** "site/" when every file sits in one top-level folder, so it can be flattened. @param list<string> $paths */
    private function commonFolder(array $paths): string
    {
        $first = explode('/', $paths[0])[0] ?? '';
        if ($first === '' || ! str_contains($paths[0], '/')) {
            return '';
        }
        foreach ($paths as $path) {
            if (! str_starts_with($path, $first.'/')) {
                return '';
            }
        }

        return $first.'/';
    }

    /** @param list<string> $files */
    private function entry(array $files): ?string
    {
        $html = array_values(array_filter($files, fn ($file) => preg_match('/\.html?$/i', $file) === 1));
        if ($html === []) {
            return null;
        }
        if (in_array('index.html', $files, true)) {
            return 'index.html';
        }
        $rootHtml = array_values(array_filter($html, fn ($file) => ! str_contains($file, '/')));
        if (count($rootHtml) === 1) {
            return $rootHtml[0];
        }
        sort($html);

        return $html[0];
    }
}
