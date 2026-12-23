<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\AccountBalance;
use KimaiPlugin\DrehzettelBundle\Domain\AzvBalance;
use KimaiPlugin\DrehzettelBundle\Domain\AzvDayPay;
use KimaiPlugin\DrehzettelBundle\Domain\DayResult;
use KimaiPlugin\DrehzettelBundle\Domain\Format;
use KimaiPlugin\DrehzettelBundle\Domain\PdfOptions;
use KimaiPlugin\DrehzettelBundle\Domain\Period;
use KimaiPlugin\DrehzettelBundle\Domain\PeriodSums;
use KimaiPlugin\DrehzettelBundle\Domain\Ruleset;
use KimaiPlugin\DrehzettelBundle\Domain\Share;
use KimaiPlugin\DrehzettelBundle\Domain\TimesheetMeta;
use KimaiPlugin\DrehzettelBundle\Domain\Units;
use KimaiPlugin\DrehzettelBundle\Domain\WeekResult;
use KimaiPlugin\DrehzettelBundle\Enum\Catering;
use KimaiPlugin\DrehzettelBundle\Enum\PdfOption;
use KimaiPlugin\DrehzettelBundle\Enum\RoundingUnit;

/**
 * Calculated weeks -> the plain array the PDF template renders.
 *
 *   week 1  row row row  ... weekly line | week sums
 *   week 2  row row      ... weekly line | week sums
 *   total (only when the period spans more than one week)
 *
 * Only days inside the period are listed, but weekly overtime always
 * comes from the whole calendar week. It is listed and paid only in the
 * period holding the week's last worked day, so a week across a month
 * boundary is never paid twice (Mon 30.3. - Sat 4.4. -> April).
 */
class TimesheetViewBuilder
{
    private const DATE_KEY = 'Y-m-d';

    // Intl patterns of the long date: "Montag, 15. Juni 2026" / "Monday, 15 June 2026"
    private const DATE_PATTERNS = [
        'de' => 'EEEE, d. MMMM y',
        'en' => 'EEEE, d MMMM y',
    ];

    private const SHORT_DATES = ['de' => 'd.m.Y', 'en' => 'j M Y'];
    // Signature box above the crew signature line (24 % of the landscape page width).
    private const SIGNATURE_MAX_WIDTH_MM = 60.0;
    private const SIGNATURE_MAX_HEIGHT_MM = 14.0;

    // Currency of the timesheet being built, set by build() for the money columns.
    private string $currency = Format::CURRENCY;

    public function __construct(private readonly Labels $labels)
    {
    }

    /**
     * @param list<WeekResult> $weeks
     * @return array<string, mixed>
     */
    public function build(TimesheetMeta $meta, Period $period, array $weeks, Ruleset $rules, PdfOptions $options, ?AzvBalance $azv = null, ?AccountBalance $account = null): array
    {
        $locale = $meta->locale === 'de' ? 'de' : 'en';
        $this->currency = $meta->currency;
        $showPay = $meta->hasPay && $options->has(PdfOption::PAY);

        $blocks = [];
        $worked = [];
        foreach ($weeks as $week) {
            $days = array_values(array_filter($week->days, fn (DayResult $d): bool => $period->contains($d->begin)));
            $dates = $this->shownDates($days, $week->azvDaysIn($period));
            if ($dates === []) {
                continue;
            }
            array_push($worked, ...$dates);
            $blocks[] = $this->weekBlock($week, $days, $dates, $period, $rules, $options, $locale, $showPay);
        }

        $from = $worked === [] ? $period->from : min($worked);
        $to = $worked === [] ? $period->to : max($worked);

        return [
            'locale' => $locale,
            't' => $this->texts($locale, $meta->displayName, $meta->projectName, $meta->role),
            'period' => $this->periodLabel($from, $to, $locale),
            'from' => $from,
            'to' => $to,
            'columns' => $this->columns($rules, $options, $showPay),
            'weeks' => $blocks,
            'total' => count($blocks) > 1 ? $this->formatSums(PeriodSums::ofWeeks($weeks, $period, $rules), $locale, $showPay) : null,
            'notes' => $options->has(PdfOption::NOTES) ? $this->notes($weeks, $period, $locale) : [],
            'rounding' => $options->has(PdfOption::ROUNDING_NOTE) ? $this->roundingNote($rules, $locale) : null,
            'signature_lines' => $options->has(PdfOption::SIGNATURE_LINES),
            'signature_image' => $options->has(PdfOption::SIGNATURE_IMAGE) ? $meta->signatureDataUri : null,
            'signature_size' => $options->has(PdfOption::SIGNATURE_IMAGE) ? $this->signatureSize($meta->signatureDataUri) : null,
            'azv' => $this->azvLine($azv, $locale),
            'account' => $this->accountLine($account, $locale, $showPay),
        ];
    }

    /**
     * Signature image size in mm, scaled to fit the signature box with its aspect ratio kept.
     * mPDF ignores CSS height on images in table cells and draws them at their native size,
     * so a large upload would push the signature block onto its own page.
     *
     * @return array{width: float, height: float}|null
     */
    private function signatureSize(?string $dataUri): ?array
    {
        $bytes = $dataUri === null ? false : base64_decode(substr($dataUri, (int) strpos($dataUri, ',') + 1), true);
        $info = $bytes === false ? false : @getimagesizefromstring($bytes);
        if ($info === false || $info[0] <= 0 || $info[1] <= 0) {
            return null;
        }
        $scale = min(self::SIGNATURE_MAX_WIDTH_MM / $info[0], self::SIGNATURE_MAX_HEIGHT_MM / $info[1]);

        return ['width' => round($info[0] * $scale, 2), 'height' => round($info[1] * $scale, 2)];
    }

    // "AZV-Guthaben (TV FFS TZ 6) bis 30.06.2026: 12:30 h aus 25 Drehtagen, davon 1 AZV-Tag (10 h)."
    private function azvLine(?AzvBalance $azv, string $locale): ?string
    {
        if ($azv === null || !$azv->eligible) {
            return null;
        }

        return $this->labels->t($azv->takenDays === 0 ? 'drehzettel.azv.pdf_line' : 'drehzettel.azv.pdf_line_taken', $locale, [
            '%date%' => $azv->until->format(self::SHORT_DATES[$locale]),
            '%hours%' => Format::hm($azv->minutes()),
            '%shooting%' => $azv->shootingDays,
            '%days%' => $this->labels->t('drehzettel.azv.days', $locale, ['%count%' => $azv->takenDays ?: $azv->days()]),
            '%left%' => Format::hm($azv->remaining()),
        ]);
    }

    // "Zeitkonto (TV FFS) bis 31.03.2026: 13:45 h = 412,50 EUR, in der Gage enthalten."
    private function accountLine(?AccountBalance $account, string $locale, bool $showPay): ?string
    {
        if ($account === null) {
            return null;
        }

        $value = $showPay && $account->cents !== null ? ' = ' . Format::money($account->cents, $locale, $this->currency) : '';

        $line = $this->labels->t('drehzettel.account.pdf_line', $locale, [
            '%date%' => $account->until->format(self::SHORT_DATES[$locale]),
            '%balance%' => Format::hm($account->minutes) . ' h' . $value,
        ]);

        return $line . ' ' . $this->labels->t('drehzettel.account.included', $locale);
    }

    /**
     * @param list<DayResult> $days days of this week inside the period
     * @param list<\DateTimeImmutable> $dates of these and of the AZV days
     * @return array<string, mixed>
     */
    private function weekBlock(WeekResult $week, array $days, array $dates, Period $period, Ruleset $rules, PdfOptions $options, string $locale, bool $showPay): array
    {
        $byDate = [];
        foreach ($days as $day) {
            $byDate[$day->begin->format(self::DATE_KEY)] = $day;
        }
        $free = [];
        foreach ($week->azvDaysIn($period) as $day) {
            $free[$day->date->format(self::DATE_KEY)] = $day;
        }

        $rows = [];
        foreach ($this->dates($dates, $period, $options) as $date) {
            $key = $date->format(self::DATE_KEY);
            $day = $byDate[$key] ?? null;
            $rows[] = $day === null ? $this->emptyRow($date, $free[$key] ?? null, $locale, $showPay) : $this->row($day, $rules, $locale, $showPay);
        }

        $owns = PeriodSums::ownsWeekly($week, $period);
        $weekly = $owns && $options->has(PdfOption::WEEKLY_OVERTIME) ? $this->weeklyLine($week, $rules, $locale) : null;
        $sums = PeriodSums::ofWeek($week, $period, $rules);
        // Explains pay and weekly overtime that do not match the hours worked.
        $explains = $showPay || $options->has(PdfOption::WEEKLY_OVERTIME);
        $short = $explains && $sums->short > 0 ? $this->labels->t('drehzettel.week.short_counted', $locale, ['%time%' => Format::hm($sums->short)]) : null;
        $filled = $owns && $showPay ? $this->filledLine($week, $locale) : null;

        return [
            'rows' => $rows,
            'weekly' => implode(' · ', array_filter([$weekly, $short, $filled])) ?: null,
            'sums' => $this->formatSums($sums, $locale, $showPay),
        ];
    }

    // A day without work: blank, or an AZV day with its pay.
    /** @return array<string, mixed> */
    private function emptyRow(\DateTimeImmutable $date, ?AzvDayPay $azvDay, string $locale, bool $showPay): array
    {
        return [
            'empty' => true,
            'key' => $date->format(self::DATE_KEY),
            'date' => $this->dateLabel($date, $locale),
            'azv_day' => $azvDay === null ? '' : $this->labels->t('drehzettel.azv.day', $locale),
            'pay' => $showPay && $azvDay?->cents !== null ? Format::money($azvDay->cents, $locale, $this->currency) : '',
        ];
    }

    /**
     * @param list<DayResult> $days
     * @param list<AzvDayPay> $free
     * @return list<\DateTimeImmutable> midnight of each, in order
     */
    private function shownDates(array $days, array $free): array
    {
        $dates = [
            ...array_map(static fn (DayResult $d): \DateTimeImmutable => $d->begin->setTime(0, 0), $days),
            ...array_map(static fn (AzvDayPay $d): \DateTimeImmutable => $d->date, $free),
        ];
        sort($dates);

        return $dates;
    }

    /**
     * @param list<\DateTimeImmutable> $shown
     * @return list<\DateTimeImmutable>
     */
    private function dates(array $shown, Period $period, PdfOptions $options): array
    {
        if (!$options->has(PdfOption::ALL_WEEKDAYS)) {
            return $shown;
        }

        $monday = $shown[0]->modify('monday this week');
        $dates = [];
        for ($i = 0; $i < 7; ++$i) {
            $date = $monday->modify("+$i days");
            if ($period->contains($date)) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(DayResult $day, Ruleset $rules, string $locale, bool $showPay): array
    {
        return [
            'empty' => false,
            'key' => $day->begin->format(self::DATE_KEY),
            'date' => $this->dateLabel($day->begin, $locale),
            'shooting_day' => $day->shootingDayNumber === null ? '' : $this->labels->t('drehzettel.shooting_day.label', $locale, ['%number%' => $day->shootingDayNumber]),
            'day_number' => $day->showsDayNumber() ? $this->labels->t('drehzettel.production_day.label', $locale, ['%number%' => $day->dayNumber]) : '',
            'begin' => $day->begin->format('H:i'),
            'end' => $day->end->format('H:i'),
            'break' => Format::hm($day->breakMinutes),
            'work' => Format::hours($day->workMinutes),
            'tiers' => array_map(static fn (Share $s): string => Format::hours($s->minutes), $day->dailyShares),
            'night' => Format::hours($day->nightMinutes),
            'under' => Format::hours($day->underMinutes),
            'catering' => $this->labels->t($day->catering === Catering::YES ? 'drehzettel.pdf.yes' : 'drehzettel.pdf.no', $locale),
            'day_type' => $this->labels->t('drehzettel.day_type.' . $day->dayType->value, $locale),
            'pay' => $showPay && $day->amountCents !== null ? Format::money($day->amountCents, $locale, $this->currency) : '',
            'extra_pay' => $showPay && $day->extraPayCents > 0 ? $this->labels->t('drehzettel.pdf.extra_pay', $locale, ['%amount%' => Format::money($day->extraPayCents, $locale, $this->currency)]) : '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSums(PeriodSums $sums, string $locale, bool $showPay): array
    {
        return [
            'work' => Format::hours($sums->work),
            'tiers' => array_map(static fn (int $m): string => Format::hours($m), $sums->tiers),
            'night' => Format::hours($sums->night),
            'under' => Format::hours($sums->under),
            'catering' => $sums->catering . 'x',
            'pay' => $showPay ? Format::money($sums->cents, $locale, $this->currency) : '',
        ];
    }

    // "Auf die volle Wochengage aufgefüllt: 10:00 h, 300,00 EUR"
    private function filledLine(WeekResult $week, string $locale): ?string
    {
        if ($week->fillMinutes === 0) {
            return null;
        }

        return $this->labels->t('drehzettel.week.filled', $locale, [
            '%time%' => Format::hm($week->fillMinutes),
            '%amount%' => Format::money($week->fillCents, $locale, $this->currency),
        ]);
    }

    private function weeklyLine(WeekResult $week, Ruleset $rules, string $locale): ?string
    {
        if ($rules->weeklyTiers === []) {
            return null;
        }

        $parts = [];
        foreach ($rules->weeklyTiers as $i => $tier) {
            $parts[] = $this->labels->t('drehzettel.pdf.weekly_part', $locale, [
                '%time%' => Format::hours($week->weeklyShares[$i]->minutes),
                '%percent%' => $this->percent($tier->basisPoints, $locale),
            ]);
        }

        return $this->labels->t('drehzettel.pdf.weekly_overtime', $locale, ['%parts%' => implode(', ', $parts)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function columns(Ruleset $rules, PdfOptions $options, bool $showPay): array
    {
        $tiers = [];
        foreach ($rules->dailyTiers as $tier) {
            $tiers[] = '+ ' . $this->percent($tier->basisPoints, 'en');
        }

        return [
            'break' => $options->has(PdfOption::BREAK),
            'tiers' => $options->has(PdfOption::TIERS) ? $tiers : [],
            'night' => $options->has(PdfOption::NIGHT),
            'under' => $options->has(PdfOption::UNDER),
            'catering' => $options->has(PdfOption::CATERING),
            'day_type' => $options->has(PdfOption::DAY_TYPE),
            'pay' => $showPay,
            'night_percent' => $this->percent($rules->nightBasisPoints, 'en'),
        ];
    }

    /**
     * @param list<WeekResult> $weeks
     * @return list<array{date: string, text: string}>
     */
    private function notes(array $weeks, Period $period, string $locale): array
    {
        $notes = [];
        foreach ($weeks as $week) {
            foreach ($week->days as $day) {
                if ($day->note === null || trim($day->note) === '' || !$period->contains($day->begin)) {
                    continue;
                }
                $notes[] = ['date' => $this->dateLabel($day->begin, $locale), 'text' => trim($day->note)];
            }
        }

        return $notes;
    }

    private function roundingNote(Ruleset $rules, string $locale): string
    {
        return $this->labels->t('drehzettel.pdf.rounding', $locale, [
            '%work%' => $this->roundingLabel($rules->workRounding->unit, $rules->workRounding->mode->value, $locale),
            '%surcharge%' => $this->roundingLabel($rules->surchargeRounding->unit, $rules->surchargeRounding->mode->value, $locale),
        ]);
    }

    private function roundingLabel(RoundingUnit $unit, string $mode, string $locale): string
    {
        if ($unit === RoundingUnit::MINUTE) {
            return $this->labels->t('drehzettel.rounding.exact', $locale);
        }

        return $this->labels->t('drehzettel.rounding.rule', $locale, [
            '%unit%' => $this->labels->t('drehzettel.rounding.unit.' . $unit->value, $locale),
            '%mode%' => $this->labels->t('drehzettel.rounding.mode.' . $mode, $locale),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function texts(string $locale, string $name, string $project, string $role): array
    {
        $keys = [
            'title', 'period', 'name', 'project', 'role', 'date', 'begin', 'end', 'break', 'work', 'night', 'under',
            'catering', 'day_type', 'pay', 'notes', 'production', 'crew', 'total', 'week',
        ];
        $texts = [];
        foreach ($keys as $key) {
            $texts[$key] = $this->labels->t('drehzettel.pdf.' . $key, $locale);
        }
        $texts['name_line'] = $this->labels->t('drehzettel.pdf.name_line', $locale, ['%value%' => $name]);
        $texts['project_line'] = $this->labels->t('drehzettel.pdf.project_line', $locale, ['%value%' => $project]);
        $texts['role_line'] = $this->labels->t('drehzettel.pdf.role_line', $locale, ['%value%' => $role]);

        return $texts;
    }

    // "Montag, 15. Juni 2026" / "Monday, 15 June 2026"
    public function dateLabel(\DateTimeImmutable $date, string $locale): string
    {
        $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $date->getTimezone(), \IntlDateFormatter::GREGORIAN, self::DATE_PATTERNS[$locale]);

        return (string) $formatter->format($date);
    }

    private function periodLabel(\DateTimeImmutable $from, \DateTimeImmutable $to, string $locale): string
    {
        $firstWeek = (int) $from->format('W');
        $lastWeek = (int) $to->format('W');
        $weeks = $firstWeek === $lastWeek ? "KW $firstWeek" : "KW $firstWeek-$lastWeek";
        if ($locale !== 'de') {
            $weeks = str_replace('KW', 'CW', $weeks);
        }

        return $this->dateLabel($from, $locale) . ' - ' . $this->dateLabel($to, $locale) . ' / ' . $weeks;
    }

    // 2500 -> "25%", 1250 -> "12,5%" (de) / "12.5%" (en)
    private function percent(int $basisPoints, string $locale): string
    {
        $value = Units::percent($basisPoints);
        $text = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return ($locale === 'de' ? str_replace('.', ',', $text) : $text) . '%';
    }
}
