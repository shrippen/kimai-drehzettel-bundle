<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\Azv;
use KimaiPlugin\DrehzettelBundle\Entity\AzvDay;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Repository\AzvDayRepository;

/**
 * AZV days taken (TV FFS TZ 6.3): "einen freien und bezahlten Tag (in der Zeit von Montag bis
 * Freitag)". Also ahead of the credit, as TZ 6.3 puts it before the 20th shooting day.
 *
 * A day with film time is no free day: an entry added later wins, the stored day then counts
 * nowhere and comes back when the entry goes.
 */
class AzvDays
{
    private const DATE_FORMAT = 'Y-m-d';

    public function __construct(
        private readonly AzvDayRepository $days,
        private readonly DayInputBuilder $inputs,
    ) {
    }

    /**
     * @return list<\DateTimeImmutable> AZV days in [from, to), midnight in the user's time zone
     */
    public function dates(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $stored = $this->days->findRange($engagement, $from, $to);
        if ($stored === []) {
            return [];
        }

        $worked = $this->inputs->workedDates($engagement, $from, $to);
        $dates = [];
        foreach ($stored as $day) {
            $date = $this->local($engagement, $day->getDate());
            if (Azv::allows($engagement, $date) && !\in_array($date->format(self::DATE_FORMAT), $worked, true)) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    public function canTake(Engagement $engagement, \DateTimeImmutable $date): bool
    {
        $date = $this->local($engagement, $date);

        return Azv::allows($engagement, $date) && $this->inputs->workedDates($engagement, $date, $date->modify('+1 day')) === [];
    }

    // False when the day cannot be one. Taking it twice changes nothing.
    public function take(Engagement $engagement, \DateTimeImmutable $date): bool
    {
        if (!$this->canTake($engagement, $date)) {
            return false;
        }

        if ($this->days->findDay($engagement, $date) === null) {
            $this->days->save(new AzvDay($engagement, $date));
        }

        return true;
    }

    public function giveBack(Engagement $engagement, \DateTimeImmutable $date): void
    {
        $day = $this->days->findDay($engagement, $date);
        if ($day !== null) {
            $this->days->delete($day);
        }
    }

    private function local(Engagement $engagement, \DateTimeImmutable $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date->format(self::DATE_FORMAT), $engagement->getUser()->getDateTimezone());
    }
}
