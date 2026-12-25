<?php

namespace App\Services;

use App\Models\StudyPreference;
use App\Models\User;
use Carbon\CarbonImmutable;

final class AvailabilityService
{
    public function preferencesFor(User $user): StudyPreference
    {
        if ($user->relationLoaded('studyPreference') && $user->studyPreference !== null) {
            return $user->studyPreference;
        }

        $prefs = StudyPreference::firstOrCreate(
            ['user_id' => $user->id],
            StudyPreference::DEFAULTS
        );
        $user->setRelation('studyPreference', $prefs);

        return $prefs;
    }

    /**
     * Build normalized available intervals (minute pairs [startMin, endMin]) per day date.
     *
     * Overlaps are merged so capacity is never double-counted. Unavailable exceptions subtract
     * from recurring windows; available exceptions add and merge. Past time is clipped unless
     * $clipPast is false.
     *
     * @return array<string, array<int, array{0: int, 1: int}>>
     */
    public function windowsForPeriod(
        User $user,
        CarbonImmutable $startDate,
        CarbonImmutable $endDate,
        bool $clipPast = true,
        ?CarbonImmutable $now = null,
    ): array {
        return $this->windowsForPeriodWithMeta($user, $startDate, $endDate, $clipPast, $now)['windows'];
    }

    /**
     * Build normalized available intervals alongside whether availability is configured,
     * avoiding duplicate exists() queries against study_availabilities and availability_exceptions.
     *
     * @return array{windows: array<string, array<int, array{0: int, 1: int}>>, has_availability: bool}
     */
    public function windowsForPeriodWithMeta(
        User $user,
        CarbonImmutable $startDate,
        CarbonImmutable $endDate,
        bool $clipPast = true,
        ?CarbonImmutable $now = null,
    ): array {
        $now ??= CarbonImmutable::now();
        $recurringRows = $user->studyAvailabilities()->get();
        $exceptionRows = $user->availabilityExceptions()
            ->whereBetween('exception_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->get();

        $hasAvailability = $recurringRows->isNotEmpty()
            || $exceptionRows->contains('exception_type', 'available');

        $recurring = $recurringRows->groupBy('day_of_week');
        $exceptions = $exceptionRows->groupBy(fn ($e) => $e->exception_date->toDateString());

        $result = [];
        $cursor = $startDate->startOfDay();
        $end = $endDate->startOfDay();

        while ($cursor->lte($end)) {
            $dateStr = $cursor->toDateString();
            $dow = $cursor->dayOfWeekIso; // 1..7

            $intervals = [];
            foreach ($recurring->get($dow, collect()) as $row) {
                $s = $this->toMinutes((string) $row->start_time);
                $e = $this->toMinutes((string) $row->end_time);
                if ($e > $s) {
                    $intervals[] = [$s, $e];
                }
            }

            $intervals = $this->mergeIntervals($intervals);

            $dayExceptions = $exceptions->get($dateStr, collect());
            foreach ($dayExceptions->where('exception_type', 'available') as $ex) {
                $s = $this->toMinutes((string) $ex->start_time);
                $e = $this->toMinutes((string) $ex->end_time);
                if ($e > $s) {
                    $intervals[] = [$s, $e];
                }
            }
            $intervals = $this->mergeIntervals($intervals);

            foreach ($dayExceptions->where('exception_type', 'unavailable') as $ex) {
                $s = $this->toMinutes((string) $ex->start_time);
                $e = $this->toMinutes((string) $ex->end_time);
                if ($e > $s) {
                    $intervals = $this->subtractInterval($intervals, [$s, $e]);
                }
            }

            if ($clipPast) {
                if ($cursor->isBefore($now->startOfDay())) {
                    $intervals = [];
                } elseif ($cursor->isSameDay($now)) {
                    // Round current time up to next 5-minute mark so blocks never start in the past
                    $nowMinutes = (int) ceil(($now->hour * 60 + $now->minute + ($now->second > 0 ? 1 : 0)) / 5) * 5;
                    $intervals = $this->subtractInterval($intervals, [0, min(1440, $nowMinutes)]);
                }
            }

            $result[$dateStr] = $this->mergeIntervals($intervals);
            $cursor = $cursor->addDay();
        }

        return [
            'windows' => $result,
            'has_availability' => $hasAvailability,
        ];
    }

    /**
     * Subtract an occupied interval [s, e] from a list of free intervals.
     *
     * @param  array<int, array{0: int, 1: int}>  $intervals
     * @param  array{0: int, 1: int}  $cut
     * @return array<int, array{0: int, 1: int}>
     */
    public function subtractInterval(array $intervals, array $cut): array
    {
        [$cutStart, $cutEnd] = $cut;
        $out = [];

        foreach ($intervals as [$s, $e]) {
            if ($cutEnd <= $s || $cutStart >= $e) {
                $out[] = [$s, $e];

                continue;
            }
            if ($cutStart > $s) {
                $out[] = [$s, $cutStart];
            }
            if ($cutEnd < $e) {
                $out[] = [$cutEnd, $e];
            }
        }

        return $out;
    }

    /**
     * Merge overlapping or adjacent intervals.
     *
     * @param  array<int, array{0: int, 1: int}>  $intervals
     * @return array<int, array{0: int, 1: int}>
     */
    public function mergeIntervals(array $intervals): array
    {
        if (count($intervals) <= 1) {
            return array_values($intervals);
        }

        usort($intervals, fn (array $a, array $b) => ($a[0] <=> $b[0]) ?: ($a[1] <=> $b[1]));

        $merged = [$intervals[0]];
        for ($i = 1; $i < count($intervals); $i++) {
            $lastIdx = count($merged) - 1;
            if ($intervals[$i][0] <= $merged[$lastIdx][1]) {
                $merged[$lastIdx][1] = max($merged[$lastIdx][1], $intervals[$i][1]);
            } else {
                $merged[] = $intervals[$i];
            }
        }

        return $merged;
    }

    /**
     * Compute gross minutes in a list of intervals.
     *
     * @param  array<int, array{0: int, 1: int}>  $intervals
     */
    public function totalMinutes(array $intervals): int
    {
        $sum = 0;
        foreach ($intervals as [$s, $e]) {
            $sum += max(0, $e - $s);
        }

        return $sum;
    }

    /**
     * Compute usable study minutes for a single day after daily limit, break ratio, and flexibility reserve.
     */
    public function usableDailyMinutes(int $grossMinutes, StudyPreference $prefs): int
    {
        if ($grossMinutes <= 0) {
            return 0;
        }

        $effectiveBlock = max(1, $prefs->preferred_block_minutes);
        $breakRatio = $effectiveBlock / ($effectiveBlock + max(0, $prefs->break_minutes));
        $afterBreaks = (int) floor($grossMinutes * $breakRatio);
        $capped = min($afterBreaks, $prefs->max_daily_study_minutes);
        $reserveFactor = max(0, min(100, 100 - $prefs->flexibility_reserve_percent)) / 100;

        return (int) floor($capped * $reserveFactor);
    }

    public function weeklyGrossMinutes(User $user): int
    {
        $grouped = $user->studyAvailabilities()->get()->groupBy('day_of_week');
        $total = 0;

        for ($dow = 1; $dow <= 7; $dow++) {
            $intervals = [];
            foreach ($grouped->get($dow, collect()) as $row) {
                $s = $this->toMinutes((string) $row->start_time);
                $e = $this->toMinutes((string) $row->end_time);
                if ($e > $s) {
                    $intervals[] = [$s, $e];
                }
            }
            $total += $this->totalMinutes($this->mergeIntervals($intervals));
        }

        return $total;
    }

    public function toMinutes(string $time): int
    {
        $parts = explode(':', $time);
        $h = (int) ($parts[0] ?? 0);
        $m = (int) ($parts[1] ?? 0);

        return max(0, min(1440, $h * 60 + $m));
    }

    public function fromMinutes(int $minutes): string
    {
        $minutes = max(0, min(1440, $minutes));
        if ($minutes === 1440) {
            return '23:59:00';
        }

        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }
}
