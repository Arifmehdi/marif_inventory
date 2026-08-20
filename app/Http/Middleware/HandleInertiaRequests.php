<?php

namespace App\Http\Middleware;

use App\Facades\Setting;
use App\Support\Navigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            // The business name is a setting, so branding follows the company
            // rather than the APP_NAME baked into the environment file.
            'name' => Setting::string('company.name', (string) config('app.name')),

            // Two logos: one legible on light backgrounds, one on dark. Either
            // may be absent, in which case the built-in mark is used.
            'branding' => [
                'logoLight' => $this->logoUrl('company.logo_light'),
                'logoDark' => $this->logoUrl('company.logo_dark'),
            ],
            'auth' => [
                'user' => $user,
                // Flattened so the front end can gate menus and buttons with a
                // simple `can('sales.create')` check instead of walking roles.
                'roles' => $user?->getRoleNames() ?? [],
                'permissions' => $user
                    ? $user->getAllPermissions()->pluck('name')->values()
                    : [],
            ],
            // The menu is filtered server-side, so a role never receives links
            // to screens its permissions would refuse.
            'navigation' => $user ? Navigation::for($user) : [],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Public URL for a configured logo, or null when none is set.
     */
    private function logoUrl(string $key): ?string
    {
        $path = Setting::get($key);

        return is_string($path) && $path !== ''
            ? Storage::disk('public')->url($path)
            : null;
    }
}
