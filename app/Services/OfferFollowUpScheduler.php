<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class OfferFollowUpScheduler
{
    public function __construct(private readonly BusinessCalendar $calendar)
    {
    }

    public function businessDaysForTags(array $tags): int
    {
        $rules = config('offer_follow_up');

        return count(array_intersect($rules['special_tags'], $tags)) > 0
            ? (int) $rules['special_days']
            : (int) $rules['default_days'];
    }

    public function dueDate(string $sentDate, array $tags): CarbonImmutable
    {
        $cursor = CarbonImmutable::parse($sentDate, BusinessCalendar::TIMEZONE)->startOfDay();
        $remaining = $this->businessDaysForTags($tags);

        while ($remaining > 0) {
            $cursor = $cursor->addDay();
            if ($cursor->isWeekend() || $this->calendar->isBlockedDate($cursor)) {
                continue;
            }
            $remaining--;
        }

        return $cursor;
    }
}
