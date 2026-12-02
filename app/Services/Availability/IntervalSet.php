<?php

namespace App\Services\Availability;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * A normalized set of half-open intervals [start, end) on the absolute
 * time line (Unix seconds). Working on absolute time makes DST transitions
 * a non-issue: local wall-clock times are converted once, at the edges.
 *
 * Immutable: every operation returns a new set.
 */
final class IntervalSet
{
    /** @var list<array{0: int, 1: int}> sorted, non-overlapping, non-touching */
    private array $intervals = [];

    /**
     * @param  iterable<array{0: DateTimeInterface|int, 1: DateTimeInterface|int}>  $intervals
     */
    public function __construct(iterable $intervals = [])
    {
        foreach ($intervals as [$start, $end]) {
            $this->intervals = self::merge($this->intervals, self::ts($start), self::ts($end));
        }
    }

    public static function empty(): self
    {
        return new self;
    }

    public function add(DateTimeInterface|int $start, DateTimeInterface|int $end): self
    {
        $copy = clone $this;
        $copy->intervals = self::merge($this->intervals, self::ts($start), self::ts($end));

        return $copy;
    }

    public function union(self $other): self
    {
        $copy = clone $this;

        foreach ($other->intervals as [$start, $end]) {
            $copy->intervals = self::merge($copy->intervals, $start, $end);
        }

        return $copy;
    }

    public function subtract(DateTimeInterface|int $start, DateTimeInterface|int $end): self
    {
        $s = self::ts($start);
        $e = self::ts($end);

        if ($e <= $s) {
            return $this;
        }

        $result = [];

        foreach ($this->intervals as [$a, $b]) {
            if ($b <= $s || $a >= $e) {
                $result[] = [$a, $b];

                continue;
            }

            if ($a < $s) {
                $result[] = [$a, $s];
            }

            if ($b > $e) {
                $result[] = [$e, $b];
            }
        }

        $copy = clone $this;
        $copy->intervals = $result;

        return $copy;
    }

    public function subtractSet(self $other): self
    {
        $result = $this;

        foreach ($other->intervals as [$start, $end]) {
            $result = $result->subtract($start, $end);
        }

        return $result;
    }

    public function intersect(self $other): self
    {
        $result = [];
        $i = $j = 0;
        $left = $this->intervals;
        $right = $other->intervals;

        while ($i < count($left) && $j < count($right)) {
            $start = max($left[$i][0], $right[$j][0]);
            $end = min($left[$i][1], $right[$j][1]);

            if ($start < $end) {
                $result[] = [$start, $end];
            }

            $left[$i][1] < $right[$j][1] ? $i++ : $j++;
        }

        $copy = clone $this;
        $copy->intervals = $result;

        return $copy;
    }

    /**
     * Whether [start, end) lies entirely inside one interval of the set.
     */
    public function fits(DateTimeInterface|int $start, DateTimeInterface|int $end): bool
    {
        $s = self::ts($start);
        $e = self::ts($end);

        if ($e <= $s) {
            return false;
        }

        foreach ($this->intervals as [$a, $b]) {
            if ($a <= $s && $e <= $b) {
                return true;
            }

            if ($a > $s) {
                break;
            }
        }

        return false;
    }

    public function isEmpty(): bool
    {
        return $this->intervals === [];
    }

    /**
     * @return list<array{0: int, 1: int}>
     */
    public function toArray(): array
    {
        return $this->intervals;
    }

    /**
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public function toCarbon(string $timezone): array
    {
        return array_map(
            fn (array $i) => [
                CarbonImmutable::createFromTimestamp($i[0], $timezone),
                CarbonImmutable::createFromTimestamp($i[1], $timezone),
            ],
            $this->intervals,
        );
    }

    /**
     * Human-readable "HH:MM–HH:MM, …" in the given timezone (diagnostics).
     */
    public function describe(string $timezone): string
    {
        if ($this->isEmpty()) {
            return '—';
        }

        return implode(', ', array_map(
            fn (array $i) => $i[0]->format('H:i').'–'.($i[1]->format('H:i') === '00:00' && $i[1]->gt($i[0]) && ! $i[1]->isSameDay($i[0]) ? '24:00' : $i[1]->format('H:i')),
            $this->toCarbon($timezone),
        ));
    }

    /**
     * @param  list<array{0: int, 1: int}>  $intervals
     * @return list<array{0: int, 1: int}>
     */
    private static function merge(array $intervals, int $start, int $end): array
    {
        if ($end <= $start) {
            return $intervals;
        }

        $result = [];
        $placed = false;

        foreach ($intervals as [$a, $b]) {
            if ($b < $start) {
                $result[] = [$a, $b];
            } elseif ($a > $end) {
                if (! $placed) {
                    $result[] = [$start, $end];
                    $placed = true;
                }
                $result[] = [$a, $b];
            } else {
                // Overlapping or touching: absorb.
                $start = min($start, $a);
                $end = max($end, $b);
            }
        }

        if (! $placed) {
            $result[] = [$start, $end];
        }

        return $result;
    }

    private static function ts(DateTimeInterface|int $value): int
    {
        return $value instanceof DateTimeInterface ? $value->getTimestamp() : $value;
    }
}
