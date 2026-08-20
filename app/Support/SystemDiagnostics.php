<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Health checks for a deployed installation.
 *
 * Shared by the storage:check console command and the System panel in
 * settings, because the machine an administrator can reach is not always the
 * one with a usable terminal — shared hosting in particular.
 *
 * Every check reports its own status so a broken image can be traced to the
 * one thing that actually failed, rather than the browser's single unhelpful
 * "image not found".
 *
 * @phpstan-type Check array{key: string, label: string, status: string, detail: string, fix: string|null}
 */
class SystemDiagnostics
{
    private const OK = 'ok';

    private const WARN = 'warning';

    private const FAIL = 'fail';

    private const INFO = 'info';

    /**
     * @return array<int, Check>
     */
    public function storage(): array
    {
        return array_values(array_filter([
            $this->publicLink(),
            $this->configuredUrl(),
            $this->subdirectory(),
            $this->referencedFiles(),
            $this->writable(),
        ]));
    }

    /**
     * @return array<int, Check>
     */
    public function environment(): array
    {
        // Reported rather than asserted: the application requires PHP 8.3 and
        // would not have got far enough to render this page on anything older,
        // so a pass/fail here could never actually fail.
        $checks = [
            $this->check('php', 'PHP version', PHP_VERSION.' (8.3+ required)', self::INFO, null),
        ];

        foreach (['gd' => 'Image processing', 'exif' => 'Photo orientation', 'fileinfo' => 'Upload type detection', 'pdo_mysql' => 'Database'] as $ext => $why) {
            $loaded = extension_loaded($ext);

            $checks[] = $this->check(
                "ext_{$ext}",
                "PHP extension: {$ext}",
                $loaded ? 'loaded' : 'missing',
                $loaded ? self::OK : self::FAIL,
                $loaded ? null : "Needed for {$why}. Enable it in your hosting control panel.",
            );
        }

        if (extension_loaded('gd')) {
            $info = gd_info();
            $webp = ! empty($info['WebP Support']);

            $checks[] = $this->check('gd_webp', 'GD WebP support', $webp ? 'available' : 'unavailable',
                $webp ? self::OK : self::FAIL,
                $webp ? null : 'Uploaded images are stored as WebP; without this, uploads will fail.');
        }

        $checks[] = $this->check('env', 'Environment', (string) config('app.env'),
            config('app.env') === 'production' ? self::OK : self::WARN,
            config('app.env') === 'production' ? null : 'Set APP_ENV=production on a live server.');

        $checks[] = $this->check('debug', 'Debug mode', config('app.debug') ? 'on' : 'off',
            config('app.debug') ? self::FAIL : self::OK,
            config('app.debug') ? 'Set APP_DEBUG=false on a live server: errors currently expose file paths and configuration.' : null);

        $checks[] = $this->check('app_url', 'APP_URL', (string) config('app.url'), self::INFO, null);

        return $checks;
    }

    /**
     * @return Check
     */
    private function publicLink(): array
    {
        $link = public_path('storage');
        $target = storage_path('app/public');

        if (! file_exists($link)) {
            return $this->check('link', 'Public storage link', 'missing', self::FAIL,
                'Use the "Create storage link" button below, or run: php artisan storage:link');
        }

        // Deliberately not is_link()/is_dir(): on Windows a working symlink
        // reports false for both. What matters is whether it resolves.
        $resolved = realpath($link);
        $expected = realpath($target);

        if ($resolved === false) {
            return $this->check('link', 'Public storage link', 'cannot be resolved', self::FAIL,
                "It is probably a dangling link pointing at another machine's path. Delete public/storage, then recreate it.");
        }

        if ($expected !== false && $resolved !== $expected) {
            return $this->check('link', 'Public storage link', $resolved, self::FAIL,
                "Points somewhere unexpected. Expected: {$expected}");
        }

        if (is_dir($link) && ! is_link($link) && PHP_OS_FAMILY !== 'Windows') {
            return $this->check('link', 'Public storage link', 'a copied folder, not a link', self::WARN,
                'Existing files work, but anything uploaded from now on will not appear. Delete public/storage and recreate the link.');
        }

        return $this->check('link', 'Public storage link', $resolved, self::OK, null);
    }

    /**
     * @return Check
     */
    private function configuredUrl(): array
    {
        $sample = Storage::disk('public')->url('example.png');

        return $this->check('url', 'Images resolve to', $sample, self::INFO, null);
    }

    /**
     * The rewrite rule that most often breaks uploads on shared hosting.
     *
     * @return Check|null
     */
    private function subdirectory(): ?array
    {
        $appUrl = (string) config('app.url');
        $configured = (string) config('filesystems.disks.public.url');
        $path = trim((string) parse_url($appUrl, PHP_URL_PATH), '/');

        if ($path === '') {
            return null;
        }

        $correct = str_starts_with($configured, '/'.$path);

        return $this->check('subdirectory', 'Subdirectory install', $configured,
            $correct ? self::OK : self::FAIL,
            $correct ? null : "The app runs under /{$path} but image URLs point at the domain root. Set FILESYSTEM_PUBLIC_URL={$appUrl}/storage");
    }

    /**
     * @return Check
     */
    private function referencedFiles(): array
    {
        $paths = $this->storedPaths();

        if ($paths === []) {
            return $this->check('files', 'Uploaded images', 'none recorded yet', self::INFO, null);
        }

        $missing = array_values(array_filter(
            $paths,
            fn (string $path) => ! Storage::disk('public')->exists($path),
        ));

        if ($missing === []) {
            return $this->check('files', 'Uploaded images', count($paths).' referenced, all present', self::OK, null);
        }

        return $this->check('files', 'Uploaded images',
            count($missing).' of '.count($paths).' missing from disk', self::FAIL,
            'First missing: '.$missing[0].'. The database was probably copied without storage/app/public.');
    }

    /**
     * @return Check
     */
    private function writable(): array
    {
        $dir = storage_path('app/public');

        return is_writable($dir)
            ? $this->check('writable', 'Storage folder', 'readable and writable', self::OK, null)
            : $this->check('writable', 'Storage folder', 'not writable', self::FAIL,
                'Uploads will fail. Set permissions to 755 on storage/ and its contents.');
    }

    /**
     * Every image path the application has recorded.
     *
     * @return list<string>
     */
    public function storedPaths(): array
    {
        $paths = [];

        try {
            foreach ([
                ['products', 'image_path'],
                ['products', 'thumbnail_path'],
                ['categories', 'image_path'],
                ['brands', 'image_path'],
            ] as [$table, $column]) {
                $paths = array_merge($paths, DB::table($table)->whereNotNull($column)->pluck($column)->all());
            }

            $branding = DB::table('settings')
                ->whereIn('key', ['company.logo_light', 'company.logo_dark', 'company.favicon'])
                ->pluck('value');

            foreach ($branding as $value) {
                $decoded = json_decode((string) $value, true);

                if (is_string($decoded) && $decoded !== '') {
                    $paths[] = $decoded;
                }
            }
        } catch (Throwable) {
            return [];
        }

        return array_values(array_unique(array_filter($paths, is_string(...))));
    }

    /**
     * @return Check
     */
    private function check(string $key, string $label, string $detail, string $status, ?string $fix): array
    {
        return compact('key', 'label', 'status', 'detail', 'fix');
    }
}
