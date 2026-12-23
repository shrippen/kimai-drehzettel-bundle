<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\DayInput;
use KimaiPlugin\DrehzettelBundle\Domain\FilmDayDraft;
use KimaiPlugin\DrehzettelBundle\Domain\NightShoot;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Entity\FilmDay;
use KimaiPlugin\DrehzettelBundle\Enum\Catering;
use KimaiPlugin\DrehzettelBundle\Enum\DayCategory;
use KimaiPlugin\DrehzettelBundle\Enum\DayType;
use KimaiPlugin\DrehzettelBundle\Repository\FilmDayRepository;
use KimaiPlugin\DrehzettelBundle\Service\HolidayLookupInterface;
use KimaiPlugin\DrehzettelBundle\Repository\TimesheetRangeRepository;

/**
 * Kimai timesheet entries + film day data -> calculator input. The note is the
 * entries' own description (DayNotes).
 *
 * One shooting day is one continuous span: earliest begin to latest end
 * of all entries that start on that date, plus an entry after midnight that
 * ends a night shoot by 04:00 (TZ 5.2.4, NightShoot).
 */
class DayInputBuilder
{
    private const DATE_FORMAT = 'Y-m-d';
    private const ISO_SATURDAY = '6';
    private const ISO_SUNDAY = '7';

    public function __construct(
        private readonly TimesheetRangeRepository $timesheets,
        private readonly FilmDayRepository $filmDays,
        private readonly HolidayLookupInterface $holidays,
        private readonly DayNotes $notes,
    ) {
    }

    /**
     * @param array<string, FilmDayDraft> $drafts unsaved film day data by date (Y-m-d), wins over stored data
     * @return list<DayInput> for entries beginning in [from, to), inside the engagement's validity
     */
    public function build(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to, array $drafts = []): array
    {
        $spans = $this->spans($engagement, $from, $to);
        $film = $this->filmDaysByDate($engagement, $from, $to);
        $notes = $this->notes->byDate($engagement, $from, $to);

        $inputs = [];
        foreach ($spans as $key => [$begin, $end]) {
            $extra = isset($drafts[$key]) ? $this->fromDraft($drafts[$key]) : ($film[$key] ?? null);
            $override = $extra?->getCategory();
            $inputs[] = new DayInput(
                begin: $begin,
                end: $end,
                category: $override ?? $this->categoryFor($engagement, $begin),
                type: $extra?->getDayType() ?? DayType::WORKDAY,
                catering: $extra?->getCatering() ?? $engagement->getDefaultCatering(),
                breakMinutes: $extra?->getBreakMinutes(),
                productionDay: $extra?->getProductionDay(),
                note: isset($drafts[$key]) ? $drafts[$key]->note : ($notes[$key] ?? null),
                extraPayCents: $extra?->getExtraPayCents() ?? 0,
                shootingDayNumber: $extra?->getShootingDayNumber(),
                nextCategory: $override === null ? $this->nextCategory($engagement, $begin, $end) : null,
            );
        }

        return $inputs;
    }

    /**
     * Days in [from, to) with an entry that is no travel day, for the AZV count.
     * Lighter than build(): no holiday lookup, no calculator input.
     *
     * @param array<string, FilmDayDraft> $drafts unsaved film day data by date, wins over stored data
     */
    public function shootingDays(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to, array $drafts = []): int
    {
        return count($this->shootingDates($engagement, $from, $to, $drafts));
    }

    /**
     * Dates (Y-m-d) of shootingDays(), e.g. for the marks on Kimai's /contract page.
     *
     * @param array<string, FilmDayDraft> $drafts unsaved film day data by date, wins over stored data
     * @return list<string>
     */
    public function shootingDates(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to, array $drafts = []): array
    {
        $film = $this->filmDaysByDate($engagement, $from, $to);

        $dates = [];
        foreach (array_keys($this->spans($engagement, $from, $to)) as $key) {
            $type = isset($drafts[$key]) ? $drafts[$key]->type : ($film[$key] ?? null)?->getDayType();
            if (($type ?? DayType::WORKDAY) === DayType::WORKDAY) {
                $dates[] = (string) $key;
            }
        }

        return $dates;
    }

    /**
     * Dates (Y-m-d) in [from, to) with film time, travel days included.
     *
     * @return list<string>
     */
    public function workedDates(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return array_map(strval(...), array_keys($this->spans($engagement, $from, $to)));
    }

    /**
     * Dates (Y-m-d) in [from, to) with an entry whose switch "Film day" is off.
     *
     * @return list<string>
     */
    public function leftOutDates(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $dates = [];
        foreach ($this->timesheets->findClosed($engagement->getUser(), $engagement->getProject(), $from->modify('-1 day'), $to->modify('+1 day')) as $entry) {
            if (FilmTime::isLeftOut($entry)) {
                $dates[] = EngagementService::dateOf($entry)->format(self::DATE_FORMAT);
            }
        }

        return $dates;
    }

    // A draft is applied through a throw-away FilmDay, so both sources read alike.
    private function fromDraft(FilmDayDraft $draft): FilmDay
    {
        $day = new FilmDay();
        $day->setBreakMinutes($draft->breakMinutes);
        $day->setCatering($draft->catering);
        $day->setCategory($draft->category);
        $day->setDayType($draft->type);
        $day->setProductionDay($draft->productionDay);
        $day->setExtraPayCents($draft->extraPayCents);
        $day->setShootingDayNumber($draft->shootingDayNumber);

        return $day;
    }

    /**
     * @return array<string, array{\DateTimeImmutable, \DateTimeImmutable}>
     */
    private function spans(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        // Days are keyed by the entry's own local date, as Kimai shows it. That zone can differ
        // from the user's zone of [from, to) (Berlin 00:30 Monday = UTC 22:30 Sunday), so query
        // a day wider and filter by key: otherwise such an entry lands in the wrong week.
        $entries = $this->timesheets->findClosed($engagement->getUser(), $engagement->getProject(), $from->modify('-1 day'), $to->modify('+1 day'));
        $fromKey = $from->format(self::DATE_FORMAT);
        $toKey = $to->format(self::DATE_FORMAT);

        $valid = [];
        foreach ($entries as $entry) {
            if (!FilmTime::counts($engagement, $entry)) {
                // e.g. a private "Anfahrt"/commute activity on the same project, or the entry's
                // switch is off - not film time, must not inflate the paid shooting-day span either.
                continue;
            }
            $begin = \DateTimeImmutable::createFromInterface($entry->getBegin());
            if ($this->isValid($engagement, $begin->format(self::DATE_FORMAT))) {
                $valid[] = [$begin, \DateTimeImmutable::createFromInterface($entry->getEnd())];
            }
        }

        // Group before cutting to the range: a Sunday night shoot may end in Monday's week.
        $spans = NightShoot::byWorkingDay($valid);

        return array_filter($spans, static fn (string $key): bool => $key >= $fromKey && $key < $toKey, ARRAY_FILTER_USE_KEY);
    }

    private function isValid(Engagement $engagement, string $dateKey): bool
    {
        $from = $engagement->getValidFrom()->format(self::DATE_FORMAT);
        $to = $engagement->getValidTo()?->format(self::DATE_FORMAT);

        return $dateKey >= $from && ($to === null || $dateKey <= $to);
    }

    /**
     * @return array<string, FilmDay>
     */
    private function filmDaysByDate(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $byDate = [];
        foreach ($this->filmDays->findRange($engagement, $from, $to) as $day) {
            $byDate[$day->getDate()->format(self::DATE_FORMAT)] = $day;
        }

        return $byDate;
    }

    // Category of the calendar day after begin, for a day that works past midnight (TZ 5.6.1).
    private function nextCategory(Engagement $engagement, \DateTimeImmutable $begin, \DateTimeImmutable $end): ?DayCategory
    {
        $next = $begin->setTime(0, 0)->modify('+1 day');

        return $end > $next ? $this->categoryFor($engagement, $next) : null;
    }

    // A film day override always wins (checked by the caller); this is only the fallback.
    public function categoryFor(Engagement $engagement, \DateTimeImmutable $date): DayCategory
    {
        if ($this->holidays->isHoliday($engagement->getUser(), $date)) {
            return DayCategory::HOLIDAY;
        }

        return $this->weekdayCategory($date);
    }

    private function weekdayCategory(\DateTimeImmutable $date): DayCategory
    {
        return match ($date->format('N')) {
            self::ISO_SATURDAY => DayCategory::SATURDAY,
            self::ISO_SUNDAY => DayCategory::SUNDAY,
            default => DayCategory::WORKDAY,
        };
    }
}
