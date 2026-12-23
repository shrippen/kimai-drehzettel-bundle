<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use App\Entity\Timesheet;
use KimaiPlugin\DrehzettelBundle\Domain\DayNote;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Repository\TimesheetRangeRepository;

/**
 * Note of a film day = description of the day's Kimai entries (Domain\DayNote).
 * Entries that are no film time (FilmTime) do not count.
 */
class DayNotes
{
    private const DATE_KEY = 'Y-m-d';

    public function __construct(
        private readonly TimesheetRangeRepository $timesheets,
        private readonly TimesheetWriter $writer,
    ) {
    }

    public function read(Engagement $engagement, \DateTimeImmutable $date): ?string
    {
        return $this->byDate($engagement, $date, $date->modify('+1 day'))[$date->format(self::DATE_KEY)] ?? null;
    }

    /**
     * Notes by date (Y-m-d) of the entries beginning in [from, to).
     *
     * @return array<string, string>
     */
    public function byDate(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $descriptions = [];
        foreach ($this->entries($engagement, $from, $to) as $key => $entries) {
            $descriptions[$key] = DayNote::join(array_map(static fn (Timesheet $t): ?string => $t->getDescription(), $entries));
        }

        return array_filter($descriptions, static fn (?string $note): bool => $note !== null);
    }

    /**
     * Stores the note in the descriptions of the day's entries. False when the
     * date has no entry to hold it, or the note is locked.
     */
    public function write(Engagement $engagement, \DateTimeImmutable $date, ?string $note): bool
    {
        $entries = $this->entries($engagement, $date, $date->modify('+1 day'))[$date->format(self::DATE_KEY)] ?? [];
        if ($entries === []) {
            return DayNote::clean($note) === null;
        }

        $assigned = DayNote::assign(array_map(static fn (Timesheet $t): ?string => $t->getDescription(), $entries), $note);
        if ($assigned === null) {
            return true;
        }

        if ($this->locked($entries)) {
            return false;
        }

        foreach ($entries as $i => $entry) {
            if ($entry->getDescription() === $assigned[$i]) {
                continue;
            }
            $entry->setDescription($assigned[$i]);
            $this->writer->update($entry);
        }

        return true;
    }

    // Whether write() would leave this note out because an entry of the day is locked.
    public function refuses(Engagement $engagement, \DateTimeImmutable $date, ?string $note): bool
    {
        $entries = $this->entries($engagement, $date, $date->modify('+1 day'))[$date->format(self::DATE_KEY)] ?? [];

        return $this->locked($entries)
            && DayNote::assign(array_map(static fn (Timesheet $t): ?string => $t->getDescription(), $entries), $note) !== null;
    }

    /**
     * Dates (Y-m-d) in [from, to) whose note the user may not change.
     *
     * @return list<string>
     */
    public function lockedDates(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return array_keys(array_filter($this->entries($engagement, $from, $to), $this->locked(...)));
    }

    /**
     * One locked entry locks the day: a note is spread over all of them.
     *
     * @param list<Timesheet> $entries
     */
    private function locked(array $entries): bool
    {
        foreach ($entries as $entry) {
            if (!$this->writer->mayUpdate($entry)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Film entries by their own local date, as Kimai shows it. A day wider, then
     * matched by date: see DayInputBuilder::spans().
     *
     * @return array<string, list<Timesheet>>
     */
    private function entries(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $fromKey = $from->format(self::DATE_KEY);
        $toKey = $to->format(self::DATE_KEY);

        $byDate = [];
        foreach ($this->timesheets->findStarting($engagement->getUser(), $engagement->getProject(), $from->modify('-1 day'), $to->modify('+1 day')) as $entry) {
            if (!FilmTime::counts($engagement, $entry)) {
                continue;
            }
            $key = EngagementService::dateOf($entry)->format(self::DATE_KEY);
            if ($key >= $fromKey && $key < $toKey) {
                $byDate[$key][] = $entry;
            }
        }

        return $byDate;
    }
}
