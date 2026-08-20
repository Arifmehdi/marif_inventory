<?php

namespace App\Settings;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Reads and writes the application settings.
 *
 * Every value is loaded once per request and cached, because these are read
 * on nearly every page — the currency symbol alone appears on most screens.
 * Anything not stored falls back to the schema default, so a fresh install
 * works before an administrator has saved anything.
 */
class Settings
{
    private const CACHE_KEY = 'app.settings';

    /** @var array<string, mixed>|null */
    private ?array $loaded = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return $all[$key] ?? $default ?? SettingSchema::defaults()[$key] ?? null;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->get($key);

        return is_scalar($value) && $value !== '' ? (string) $value : $default;
    }

    public function float(string $key, float $default = 0.0): float
    {
        $value = $this->get($key);

        return is_numeric($value) ? (float) $value : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /**
     * Every setting, schema defaults merged under whatever is stored.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => $this->readFromDatabase());

        return $this->loaded = array_merge(SettingSchema::defaults(), $stored);
    }

    /**
     * Values for one group, keyed without the group prefix.
     *
     * @return array<string, mixed>
     */
    public function group(string $group): array
    {
        $values = [];

        foreach ($this->all() as $key => $value) {
            if (str_starts_with($key, $group.'.')) {
                $values[substr($key, strlen($group) + 1)] = $value;
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $values  Keyed without the group prefix.
     */
    public function putGroup(string $group, array $values): void
    {
        foreach ($values as $key => $value) {
            DB::table('settings')->updateOrInsert(
                ['key' => "{$group}.{$key}"],
                [
                    'group' => $group,
                    'value' => json_encode($value),
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        $this->flush();
    }

    public function flush(): void
    {
        $this->loaded = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, mixed>
     */
    private function readFromDatabase(): array
    {
        // The table is absent during the very first migration, and settings
        // are read while resolving shared Inertia props.
        try {
            if (! Schema::hasTable('settings')) {
                return [];
            }

            return DB::table('settings')
                ->pluck('value', 'key')
                ->map(fn ($value) => json_decode((string) $value, true))
                ->all();
        } catch (Throwable) {
            return [];
        }
    }
}
