<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\Azv;
use KimaiPlugin\DrehzettelBundle\Domain\DayResult;
use KimaiPlugin\DrehzettelBundle\Domain\FilmDayDraft;
use KimaiPlugin\DrehzettelBundle\Domain\Format;
use KimaiPlugin\DrehzettelBundle\Domain\Period;
use KimaiPlugin\DrehzettelBundle\Domain\PeriodSums;
use KimaiPlugin\DrehzettelBundle\Domain\Share;
use KimaiPlugin\DrehzettelBundle\Domain\Tier;
use KimaiPlugin\DrehzettelBundle\Domain\TimeAccount;
use KimaiPlugin\DrehzettelBundle\Domain\Units;
use KimaiPlugin\DrehzettelBundle\Domain\WeekResult;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Enum\Catering;
use KimaiPlugin\DrehzettelBundle\Repository\FilmDayRepository;
use KimaiPlugin\DrehzettelBundle\Repository\MailRecipientRepository;

/**
 * Everything the week page shows, for the page and for the live preview:
 * seven rows, the film day inputs, sums, weekly overtime and warnings.
 *
 * Values stay raw so the template formats them with Kimai's filters:
 * durations in seconds (|duration), money in the currency unit (|money),
 * dates as DateTimeImmutable (|date_short), percent as number (|amount).
 */
class WeekPageBuilder
{
    private const DATE_KEY = 'Y-m-d';
    private const DAYS_PER_WEEK = 7;

    public function __construct(
        private readonly FilmWeekService $weeks,
        private readonly EngagementService $engagements,
        private readonly FilmDayRepository $filmDays,
        private readonly ComplianceChecker $compliance,
        private readonly MailRecipientRepository $mailRecipients,
        private readonly AzvService $azv,
        private readonly DayNotes $notes,
        private readonly DayInputBuilder $inputs,
        private readonly TimeAccountService $accounts,
    ) {
    }

    /**
     * @param array<string, FilmDayDraft> $drafts unsaved input by date, wins over stored data
     * @return array<string, mixed>
     */
    public function build(Engagement $engagement, int $isoYear, int $isoWeek, array $drafts = []): array
    {
        $user = $engagement->getUser();
        $period = Period::week($isoYear, $isoWeek, $user->getDateTimezone());
        $rules = $this->engagements->ruleset($engagement);
        $result = $this->weeks->week($engagement, $isoYear, $isoWeek, $drafts);
        $monday = $period->from;
        $hasPay = $engagement->getGageCents() > 0;
        $today = new \DateTimeImmutable('today', $user->getDateTimezone());

        return [
            'engagement' => $engagement,
            'year' => $isoYear,
            'week' => $isoWeek,
            'monday' => Format::calendarDate($monday),
            'sunday' => Format::calendarDate($period->to),
            'month' => (int) $monday->format('n'),
            'month_year' => (int) $monday->format('Y'),
            'previous' => $this->weekOf($monday->modify('-7 days')),
            'next' => $this->weekOf($monday->modify('+7 days')),
            'is_current' => $period->contains($today),
            'currency' => $engagement->getCurrency(),
            'tiers' => array_map(static fn (Tier $t): float => Units::percent($t->basisPoints), $rules->dailyTiers),
            'night_percent' => Units::percent($rules->nightBasisPoints),
            'rows' => $this->rows($engagement, $result, $period, count($rules->dailyTiers), $this->inputs->leftOutDates($engagement, $period->from, $period->endExclusive())),
            'film' => $this->filmValues($engagement, $period, $drafts),
            'locked_notes' => $this->notes->lockedDates($engagement, $period->from, $period->endExclusive()),
            'sums' => $this->sums(PeriodSums::ofWeek($result, $period, $rules), $hasPay),
            'weekly' => $rules->weeklyTiers === [] ? null : $this->weekly($result, $rules->weeklyTiers),
            'filled' => $hasPay && $result->fillMinutes > 0 ? ['seconds' => self::seconds($result->fillMinutes), 'pay' => Units::amount($result->fillCents)] : null,
            'default_break' => $rules->defaultBreakMinutes,
            'has_pay' => $hasPay,
            'warnings' => $this->compliance->check($result, $this->weeks->lastDayBefore($engagement, $period->from)),
            'mail_to' => $this->mailRecipients->findForEngagement($engagement)?->getEmail() ?? '',
            'azv' => $this->azvValues($engagement, $period, $drafts),
            'account' => $this->accountValues($engagement, $period, $result),
        ];
    }

    /**
     * Seven rows Monday to Sunday; days without a timesheet entry that counts are "empty".
     *
     * @param list<string> $leftOut dates with an entry marked as no shooting day
     * @return list<array<string, mixed>>
     */
    private function rows(Engagement $engagement, WeekResult $result, Period $period, int $tierCount, array $leftOut): array
    {
        $hasPay = $engagement->getGageCents() > 0;
        $byDate = [];
        foreach ($result->days as $day) {
            $byDate[$day->begin->format(self::DATE_KEY)] = $day;
        }
        $free = [];
        foreach ($result->azvDays as $day) {
            $free[$day->date->format(self::DATE_KEY)] = $day;
        }

        $rows = [];
        for ($i = 0; $i < self::DAYS_PER_WEEK; ++$i) {
            $date = $period->from->modify("+$i days");
            $key = $date->format(self::DATE_KEY);
            $day = $byDate[$key] ?? null;
            if ($day !== null) {
                $rows[] = $this->row($day, $key, $date, $tierCount, $hasPay);
                continue;
            }

            $azvDay = $free[$key] ?? null;
            $rows[] = [
                'empty' => true,
                'key' => $key,
                'date' => Format::calendarDate($date),
                'left_out' => \in_array($key, $leftOut, true),
                'azv_day' => $azvDay !== null,
                'azv_allowed' => Azv::allows($engagement, $date),
                'pay' => $hasPay && $azvDay?->cents !== null ? Units::amount($azvDay->cents) : null,
            ];
        }

        return $rows;
    }

    /**
     * Days without tier shares (travel days) still get one zero per tier column.
     * day_number: n-th working day of the week, the override field's placeholder.
     *
     * @return array<string, mixed>
     */
    private function row(DayResult $day, string $key, \DateTimeImmutable $date, int $tierCount, bool $hasPay): array
    {
        return [
            'empty' => false,
            'key' => $key,
            'date' => Format::calendarDate($date),
            'begin' => $day->begin,
            'end' => $day->end,
            'work' => self::seconds($day->workMinutes),
            'tiers' => array_pad(array_map(static fn (Share $s): int => self::seconds($s->minutes), $day->dailyShares), $tierCount, 0),
            'night' => self::seconds($day->nightMinutes),
            'under' => self::seconds($day->underMinutes),
            'pay' => $hasPay && $day->amountCents !== null ? Units::amount($day->amountCents) : null,
            'day_number' => $day->dayNumber,
            'day_number_shown' => $day->showsDayNumber(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sums(PeriodSums $sums, bool $hasPay): array
    {
        return [
            'work' => self::seconds($sums->work),
            'tiers' => array_map(self::seconds(...), $sums->tiers),
            'surcharges' => self::seconds($sums->surcharges()),
            'night' => self::seconds($sums->night),
            'under' => self::seconds($sums->under),
            'short' => self::seconds($sums->short),
            'catering' => $sums->catering,
            'pay' => $hasPay ? Units::amount($sums->cents) : null,
        ];
    }

    /**
     * @param list<Tier> $tiers
     * @return list<array{seconds: int, percent: float}>
     */
    private function weekly(WeekResult $result, array $tiers): array
    {
        $parts = [];
        foreach ($tiers as $i => $tier) {
            $parts[] = [
                'seconds' => self::seconds($result->weeklyShares[$i]->minutes ?? 0),
                'percent' => Units::percent($tier->basisPoints),
            ];
        }

        return $parts;
    }

    /**
     * Film day inputs by date: stored values, replaced by drafts.
     *
     * @param array<string, FilmDayDraft> $drafts
     * @return array<string, array<string, mixed>>
     */
    private function filmValues(Engagement $engagement, Period $period, array $drafts): array
    {
        $values = [];
        // Days without stored data show the engagement's catering default.
        if ($engagement->isCateringDefault()) {
            for ($date = $period->from; $date < $period->endExclusive(); $date = $date->modify('+1 day')) {
                $values[$date->format(self::DATE_KEY)] = ['catering' => true];
            }
        }
        $notes = $this->notes->byDate($engagement, $period->from, $period->endExclusive());
        foreach ($notes as $key => $note) {
            $values[$key] = ['note' => $note] + ($values[$key] ?? []);
        }
        foreach ($this->filmDays->findRange($engagement, $period->from, $period->endExclusive()) as $day) {
            $values[$day->getDate()->format(self::DATE_KEY)] = [
                'break' => $day->getBreakMinutes(),
                'catering' => $day->getCatering() === Catering::YES,
                'category' => $day->getCategory()?->value,
                'type' => $day->getDayType()->value,
                'production_day' => $day->getProductionDay(),
                'note' => $notes[$day->getDate()->format(self::DATE_KEY)] ?? '',
                'extra_pay' => Units::amount($day->getExtraPayCents()),
                'shooting_day' => $day->getShootingDayNumber(),
            ];
        }

        foreach ($drafts as $key => $draft) {
            $values[$key] = [
                'break' => $draft->breakMinutes,
                'catering' => $draft->catering === Catering::YES,
                'category' => $draft->category?->value,
                'type' => $draft->type->value,
                'production_day' => $draft->productionDay,
                'note' => (string) $draft->note,
                'extra_pay' => Units::amount($draft->extraPayCents),
                'shooting_day' => $draft->shootingDayNumber,
            ];
        }

        return $values;
    }

    /**
     * AZV credit left at the end of the week, below zero when taken ahead; null when the engagement has none.
     *
     * @param array<string, FilmDayDraft> $drafts
     * @return ?array{seconds: int, days: int}
     */
    private function azvValues(Engagement $engagement, Period $period, array $drafts): ?array
    {
        $balance = $this->azv->balance($engagement, $period->endExclusive(), $drafts);
        if (!$balance->eligible) {
            return null;
        }

        return [
            'seconds' => self::seconds($balance->remaining()),
            'days' => $balance->remainingDays(),
        ];
    }

    /**
     * Time account up to the end of the week, null when the engagement has none.
     *
     * @return ?array{seconds: int, value: ?float, week: int}
     */
    private function accountValues(Engagement $engagement, Period $period, WeekResult $result): ?array
    {
        $balance = $this->accounts->balance($engagement, $period->endExclusive(), $result);
        if ($balance === null) {
            return null;
        }

        return [
            'seconds' => self::seconds($balance->minutes),
            'value' => $balance->cents === null ? null : Units::amount($balance->cents),
            'week' => self::seconds(TimeAccount::weekMinutes($result, $this->engagements->ruleset($engagement))),
        ];
    }

    /**
     * @return array{year: int, week: int}
     */
    private function weekOf(\DateTimeImmutable $monday): array
    {
        return ['year' => (int) $monday->format('o'), 'week' => (int) $monday->format('W')];
    }

    private static function seconds(int $minutes): int
    {
        return $minutes * Units::SECONDS_PER_MINUTE;
    }
}
