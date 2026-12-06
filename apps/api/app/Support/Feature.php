<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Feature-flag reads. `Feature::enabled('x')` → config('features.x').
 * Flags are env-provided (config/features.php); a future admin surface
 * can layer settings-table overrides behind the same read path.
 */
final class Feature
{
    public static function enabled(string $flag): bool
    {
        return (bool) config("features.{$flag}", false);
    }
}
