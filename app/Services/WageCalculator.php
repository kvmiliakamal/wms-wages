<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

final class WageCalculator
{
    // Standard 2-hour regular work blocks (12:00-13:00 is lunch break)
    public const SLOTS = [
        ['08:00', '10:00'],
        ['10:00', '12:00'],
        ['13:00', '15:00'],
        ['15:00', '17:00'],
    ];

    // Historical schedule retained only when editing older saved reports
    public const LEGACY_SLOTS = [
        ['08:00', '10:00'],
        ['10:00', '12:00'],
        ['12:00', '14:00'],
        ['14:00', '17:00'],
    ];

    // Allowed main work categories (subcategories kept only for older historical records)
    public const CATEGORIES = [
        'Housekeeping' => ['Rubbish collection', 'Site cleaning', 'Waste segregation', 'Material arrangement', 'Other housekeeping'],
        'JKR Site Office' => [],
        'Hoarding' => [],
        'Wash Trough' => [],
        'Kongsi' => [],
        'Piling' => [],
        'Site Office' => [],
        'Safety' => ['Safety housekeeping', 'Toolbox briefing', 'Safety inspection', 'Barricades & signage', 'Other safety work'],
        'Formwork' => [],
    ];

    /** Convert HH:MM into minutes since midnight. */
    public static function minutes(string $time): int
    {
        [$hours, $mins] = array_map('intval', explode(':', $time));
        return ($hours * 60) + $mins;
    }

    /** Calculate wage in whole cents (rounded half up). */
    public static function wage(int $minutes, int $rateCents): int
    {
        return intdiv(($minutes * $rateCents) + 30, 60);
    }

    /**
     * Validate and normalize submitted work tasks, calculating minutes and wages server-side.
     */
    public static function normalize(
        array $tasks,
        int $rateCents,
        int $otRateCents,
        ?array $existingLegacySlots = null,
        array $historicalPairs = []
    ): array {
        $normalized = [];
        $seenStarts = [];
        $hasOvertime = false;
        $allowedSlots = $existingLegacySlots ?? self::SLOTS;

        foreach ($tasks as $task) {
            $start = $task['start'];
            $end = $task['end'];
            $isOt = (bool) $task['ot'];
            $minutes = self::minutes($end) - self::minutes($start);

            $invalidRegularSlot = !$isOt && !in_array([$start, $end], $allowedSlots, true);
            $invalidOvertime = $isOt && ($hasOvertime || self::minutes($start) < 17 * 60);

            if ($minutes <= 0 || isset($seenStarts[$start]) || $invalidRegularSlot || $invalidOvertime) {
                throw ValidationException::withMessages([
                    'tasks' => 'Use each available regular slot at most once, with a single optional overtime period after 17:00 ending the same day.',
                ]);
            }

            // Preserve historical category/subcategory when editing an existing slot unchanged
            $slotKey = $isOt ? 'OT' : $start;
            $previous = $historicalPairs[$slotKey] ?? null;
            $sameCategory = $previous !== null && $previous[0] === $task['category'];

            if (!array_key_exists($task['category'], self::CATEGORIES) && !$sameCategory) {
                throw ValidationException::withMessages([
                    'tasks' => 'Select a valid main work category.',
                ]);
            }

            $subcategory = $task['type'] ?? ($sameCategory ? $previous[1] : '');
            $validSubcategory = in_array($subcategory, self::CATEGORIES[$task['category']] ?? [], true);

            if ($subcategory !== '' && !$validSubcategory && (!$sameCategory || $subcategory !== $previous[1])) {
                throw ValidationException::withMessages([
                    'tasks' => 'The saved subcategory does not match this main category.',
                ]);
            }

            $seenStarts[$start] = true;
            $hasOvertime = $hasOvertime || $isOt;

            $normalized[] = [
                'starts_at' => $start . ':00',
                'ends_at' => $end . ':00',
                'category' => $task['category'],
                'subcategory' => $subcategory,
                'description' => $task['detail'],
                'remarks' => $task['remarks'] ?? '',
                'is_ot' => $isOt,
                'minutes' => $minutes,
                'wage_cents' => self::wage($minutes, $isOt ? $otRateCents : $rateCents),
            ];
        }

        usort($normalized, fn (array $a, array $b) => strcmp($a['starts_at'], $b['starts_at']));

        return $normalized;
    }

    /** Summarize regular/overtime hours and wages from a list of saved tasks. */
    public static function totals(iterable $tasks): array
    {
        $regularMinutes = 0;
        $overtimeMinutes = 0;
        $basicCents = 0;
        $overtimeCents = 0;

        foreach ($tasks as $task) {
            if ($task->is_ot) {
                $overtimeMinutes += (int) $task->minutes;
                $overtimeCents += (int) $task->wage_cents;
            } else {
                $regularMinutes += (int) $task->minutes;
                $basicCents += (int) $task->wage_cents;
            }
        }

        return [
            'n' => $regularMinutes / 60,
            'o' => $overtimeMinutes / 60,
            'basic' => $basicCents / 100,
            'ot' => $overtimeCents / 100,
            'total' => ($basicCents + $overtimeCents) / 100,
        ];
    }
}
