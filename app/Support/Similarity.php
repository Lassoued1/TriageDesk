<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Normalised Levenshtein similarity: 1 − distance / max(len) (§6.4).
 *
 * Computed at send time between the AI draft and what the agent actually sent,
 * and stored on reply_drafts.similarity. A reply counts as "sent unedited" at
 * ≥ 0.95, which is what the acceptance-rate metric aggregates (FR-4.7 / FR-5.2).
 *
 * PHP's own levenshtein() is unusable here on two counts: it returns -1 above
 * 255 bytes, and replies are routinely longer than that; and it counts bytes,
 * so a French reply would score differently from an English one of the same
 * edit distance. This walks characters with a two-row DP instead.
 */
final class Similarity
{
    /**
     * "Sent unedited" cutoff (§6.4). Public because the acceptance-rate query
     * aggregates on the same number — one definition, not two that agree today.
     */
    public const UNEDITED_THRESHOLD = 0.95;

    /**
     * @return float in [0,1], rounded to the 3 decimals the column stores
     */
    public static function between(string $draft, string $sent): float
    {
        if ($draft === $sent) {
            return 1.0;
        }

        $a = mb_str_split($draft);
        $b = mb_str_split($sent);
        $longest = max(count($a), count($b));

        // Only reachable when one side is empty and the other is not: an equal
        // pair (including two empty strings) returned above.
        if ($longest === 0) {
            return 1.0;
        }

        return round(1 - self::distance($a, $b) / $longest, 3);
    }

    /**
     * Whether the agent sent the draft essentially untouched (§6.4).
     */
    public static function isUnedited(float $similarity): bool
    {
        return $similarity >= self::UNEDITED_THRESHOLD;
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private static function distance(array $a, array $b): int
    {
        $rows = count($a);
        $cols = count($b);

        if ($rows === 0 || $cols === 0) {
            return max($rows, $cols);
        }

        // Two rows rather than the full matrix: a pair of 4 kB replies would
        // otherwise allocate millions of cells for a single number.
        $previous = range(0, $cols);
        $current = array_fill(0, $cols + 1, 0);

        for ($i = 1; $i <= $rows; $i++) {
            $current[0] = $i;

            for ($j = 1; $j <= $cols; $j++) {
                $substitution = $previous[$j - 1] + ($a[$i - 1] === $b[$j - 1] ? 0 : 1);

                $current[$j] = min($current[$j - 1] + 1, $previous[$j] + 1, $substitution);
            }

            $previous = $current;
        }

        return $previous[$cols];
    }
}
