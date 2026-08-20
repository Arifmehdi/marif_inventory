<?php

namespace App\Facades;

use App\Settings\Settings;
use Illuminate\Support\Facades\Facade;

/**
 * @method static mixed get(string $key, mixed $default = null)
 * @method static string string(string $key, string $default = '')
 * @method static float float(string $key, float $default = 0.0)
 * @method static int int(string $key, int $default = 0)
 * @method static bool bool(string $key, bool $default = false)
 * @method static array<string, mixed> all()
 * @method static array<string, mixed> group(string $group)
 * @method static void putGroup(string $group, array<string, mixed> $values)
 * @method static void flush()
 *
 * @see Settings
 */
class Setting extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Settings::class;
    }
}
