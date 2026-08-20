<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\ImageService;
use App\Settings\Settings;
use App\Settings\SettingSchema;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Application-wide settings, editable by anyone holding settings.manage.
 *
 * The form is generated from SettingSchema, so adding a setting there is the
 * only change needed for it to appear here, validate and persist.
 */
class ApplicationController extends Controller
{
    public function edit(Request $request, Settings $settings, ?string $group = null): Response
    {
        $group ??= 'company';

        if (! SettingSchema::isGroup($group)) {
            throw new NotFoundHttpException("Unknown settings group [{$group}].");
        }

        $groups = SettingSchema::groups();

        return Inertia::render('admin/settings', [
            'group' => $group,
            'definition' => $groups[$group],
            'values' => $this->presentValues($group, $settings->group($group)),
            'updateUrl' => route('settings.application.update', ['group' => $group], absolute: false),
            'tabs' => [
                ...collect($groups)->map(fn (array $definition, string $key) => [
                    'key' => $key,
                    'label' => $definition['label'],
                    'icon' => $definition['icon'],
                    'href' => route('settings.application', ['group' => $key], absolute: false),
                ])->values()->all(),
                // Not a settings group: diagnostics and server housekeeping.
                [
                    'key' => 'system',
                    'label' => 'System',
                    'icon' => 'server',
                    'href' => route('settings.system', absolute: false),
                ],
            ],
            'canEdit' => $request->user()?->can('settings.manage') === true,
        ]);
    }

    public function update(Request $request, Settings $settings, ImageService $images, string $group): RedirectResponse
    {
        if (! SettingSchema::isGroup($group)) {
            throw new NotFoundHttpException("Unknown settings group [{$group}].");
        }

        $validated = $request->validate(SettingSchema::rulesFor($group));

        $values = $this->cast($group, $validated['values'] ?? [])
            + $this->uploads($request, $group, $settings, $images);

        $settings->putGroup($group, $values);

        $this->toast(SettingSchema::groups()[$group]['label'].' settings saved.');

        return back();
    }

    /**
     * Turn stored image paths into URLs the form can preview.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function presentValues(string $group, array $values): array
    {
        foreach (SettingSchema::groups()[$group]['fields'] as $key => $field) {
            if ($field['type'] === 'image' && is_string($values[$key] ?? null)) {
                $values[$key] = Storage::disk('public')->url($values[$key]);
            }
        }

        return $values;
    }

    /**
     * Handle any image fields in this group: store a new upload, clear one
     * that was removed, and leave an untouched logo exactly as it is.
     *
     * @return array<string, string|null>
     */
    private function uploads(
        Request $request,
        string $group,
        Settings $settings,
        ImageService $images,
    ): array {
        $stored = [];

        foreach (SettingSchema::groups()[$group]['fields'] as $key => $field) {
            if ($field['type'] !== 'image') {
                continue;
            }

            $current = $settings->get("{$group}.{$key}");

            if ($request->hasFile($key)) {
                $images->delete(is_string($current) ? $current : null);

                // A favicon is squared and written as PNG; a logo keeps its
                // aspect ratio and is written as WebP.
                $stored[$key] = $key === 'favicon'
                    ? $images->storeFavicon($request->file($key), $group)
                    : $images->storeLogo($request->file($key), $group);

                continue;
            }

            if ($request->boolean("remove_{$key}")) {
                $images->delete(is_string($current) ? $current : null);
                $stored[$key] = null;
            }
        }

        return $stored;
    }

    /**
     * Coerce submitted strings into the types the schema declares, so a
     * checkbox is stored as a real boolean and a rate as a number.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function cast(string $group, array $values): array
    {
        $fields = SettingSchema::groups()[$group]['fields'];
        $cast = [];

        foreach ($values as $key => $value) {
            $type = $fields[$key]['type'] ?? 'text';

            $cast[$key] = match ($type) {
                'boolean' => filter_var($value, FILTER_VALIDATE_BOOL),
                'number' => $value === null || $value === '' ? null : (float) $value,
                default => $value,
            };
        }

        return $cast;
    }
}
