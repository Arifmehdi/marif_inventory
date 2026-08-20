<?php

namespace App\Support;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Human-readable document references such as PO-000071 or JV-001546.
 *
 * The number is derived from the highest existing reference carrying the same
 * prefix, never from the table's auto-increment id. Those two are unrelated:
 * a table holds several prefixes (a payment is RCP or PAY), and imported or
 * seeded rows carry numbers that have nothing to do with their id. Deriving
 * from the id produced references that already existed on an older row.
 */
class Sequence
{
    private const WIDTH = 6;

    /**
     * Next free reference for the given prefix.
     */
    public static function next(string $table, string $prefix): string
    {
        $last = DB::table($table)
            ->where('reference', 'like', $prefix.'-%')
            // Longest first, then highest: correct even once the number grows
            // past the zero-padded width and plain string ordering would lie.
            ->orderByRaw('LENGTH(reference) DESC')
            ->orderBy('reference', 'desc')
            ->value('reference');

        $number = $last !== null
            ? ((int) substr((string) $last, strlen($prefix) + 1)) + 1
            : 1;

        return sprintf('%s-%0'.self::WIDTH.'d', $prefix, $number);
    }

    /**
     * Run a write that allocates references, retrying if another request
     * happened to claim the same number first.
     *
     * Two concurrent transactions can read the same highest reference; the
     * unique index then rejects the loser. Recomputing and retrying is
     * cheaper and simpler than locking the table.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function claiming(Closure $callback, int $attempts = 3)
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $callback();
            } catch (QueryException $e) {
                if ($attempt >= $attempts || ! self::isDuplicateReference($e)) {
                    throw $e;
                }
            }
        }
    }

    private static function isDuplicateReference(QueryException $e): bool
    {
        // 23000 covers integrity constraint violations on both MySQL and SQLite.
        return $e->getCode() === '23000'
            && str_contains($e->getMessage(), 'reference');
    }
}
