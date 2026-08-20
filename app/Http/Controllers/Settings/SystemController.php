<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Settings\SettingSchema;
use App\Support\SystemDiagnostics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Server-side housekeeping, from the browser.
 *
 * Shared hosting rarely offers a usable terminal, so the two things that
 * routinely need doing after a deploy — creating the public storage link and
 * clearing stale caches — are exposed here rather than requiring SSH.
 *
 * Only these two fixed operations are available. Nothing here accepts a
 * command or a path from the request.
 */
class SystemController extends Controller
{
    public function show(SystemDiagnostics $diagnostics): Response
    {
        return Inertia::render('admin/system', [
            'storage' => $diagnostics->storage(),
            'environment' => $diagnostics->environment(),
            'tabs' => $this->tabs(),
            'linkExists' => file_exists(public_path('storage')),
        ]);
    }

    /**
     * Create the public/storage symlink.
     */
    public function link(): RedirectResponse
    {
        $link = public_path('storage');

        if (file_exists($link) && realpath($link) === realpath(storage_path('app/public'))) {
            $this->toast('The storage link is already in place.', 'info');

            return back();
        }

        try {
            // Remove a dangling or wrongly-pointed link first; artisan refuses
            // to overwrite one, which is the usual reason this fails on a
            // server that was deployed from another machine.
            if (file_exists($link) || is_link($link)) {
                File::delete($link);
            }

            Artisan::call('storage:link');
        } catch (Throwable $e) {
            throw ValidationException::withMessages([
                'system' => 'Could not create the link: '.$e->getMessage().
                    ' Some hosts disable symlinks — ask your provider to enable them, or point the document root at public/.',
            ]);
        }

        if (! file_exists($link)) {
            throw ValidationException::withMessages([
                'system' => 'The command ran but the link was not created. Your host has most likely disabled symlink creation.',
            ]);
        }

        $this->toast('Storage link created.');

        return back();
    }

    /**
     * Drop the cached config, routes and views.
     */
    public function clearCaches(): RedirectResponse
    {
        foreach (['config:clear', 'route:clear', 'view:clear', 'cache:clear'] as $command) {
            try {
                Artisan::call($command);
            } catch (Throwable $e) {
                throw ValidationException::withMessages([
                    'system' => "Failed while running {$command}: ".$e->getMessage(),
                ]);
            }
        }

        $this->toast('Caches cleared.');

        return back();
    }

    /**
     * The settings tab strip, with System appended.
     *
     * @return array<int, array{key: string, label: string, icon: string, href: string}>
     */
    private function tabs(): array
    {
        $tabs = [];

        foreach (SettingSchema::groups() as $key => $definition) {
            $tabs[] = [
                'key' => $key,
                'label' => $definition['label'],
                'icon' => $definition['icon'],
                'href' => route('settings.application', ['group' => $key], absolute: false),
            ];
        }

        $tabs[] = [
            'key' => 'system',
            'label' => 'System',
            'icon' => 'server',
            'href' => route('settings.system', absolute: false),
        ];

        return $tabs;
    }
}
