<?php

namespace App\Support;

class AudioRanges
{
    public const GAP_MS = 1500;

    public const COVERAGE = 0.98;

    /**
     * @param  list<array{0: int, 1: int}>  $ranges
     * @return list<array{0: int, 1: int}>
     */
    public static function merge(array $ranges): array
    {
        $clean = [];

        foreach ($ranges as $range) {
            $start = max(0, (int) $range[0]);
            $end = max(0, (int) $range[1]);

            if ($end <= $start) {
                continue;
            }

            $clean[] = [$start, $end];
        }

        usort($clean, fn (array $left, array $right) => $left[0] <=> $right[0]);

        $merged = [];

        foreach ($clean as $range) {
            if ($merged === []) {
                $merged[] = $range;

                continue;
            }

            $last = count($merged) - 1;

            if ($range[0] <= $merged[$last][1] + self::GAP_MS) {
                $merged[$last][1] = max($merged[$last][1], $range[1]);

                continue;
            }

            $merged[] = $range;
        }

        return $merged;
    }

    /**
     * @param  list<array{0: int, 1: int}>  $ranges
     */
    public static function furthestFromStart(array $ranges): int
    {
        $end = 0;

        foreach (self::merge($ranges) as $range) {
            if ($range[0] > $end + self::GAP_MS) {
                break;
            }

            $end = max($end, $range[1]);
        }

        return $end;
    }

    /**
     * Keep only ranges that begin inside audio already reached.
     *
     * @param  list<array{0: int, 1: int}>  $incoming
     * @param  list<array{0: int, 1: int}>  $existing
     * @return list<array{0: int, 1: int}>
     */
    public static function accept(array $existing, array $incoming): array
    {
        $merged = self::merge($existing);
        $furthest = self::furthestFromStart($merged);

        usort($incoming, fn (array $left, array $right) => $left[0] <=> $right[0]);

        foreach ($incoming as $range) {
            $start = max(0, (int) $range[0]);
            $end = max($start, (int) $range[1]);

            if ($start > $furthest + self::GAP_MS) {
                continue;
            }

            $merged[] = [$start, min($end, $start + 20000)];
            $merged = self::merge($merged);
            $furthest = self::furthestFromStart($merged);
        }

        return $merged;
    }

    /**
     * @param  list<array{0: int, 1: int}>  $ranges
     */
    public static function covers(array $ranges, int $durationMs): bool
    {
        if ($durationMs <= 0) {
            return false;
        }

        return self::furthestFromStart($ranges) >= (int) floor($durationMs * self::COVERAGE);
    }
}
