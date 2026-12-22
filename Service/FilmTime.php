<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use App\Entity\MetaTableTypeInterface;
use App\Entity\Timesheet;
use App\Entity\TimesheetMeta;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;

/**
 * Which entries of an engagement count: those of its activities, except entries whose
 * switch "Shooting day" was turned off in Kimai's form (a day in the office, sick leave).
 *
 * The switch is stored with the entry as an invisible custom field once it was turned
 * off. Entries without the field count, as they always did.
 */
final class FilmTime
{
    private const FIELD = 'drehzettel_film_day';
    private const OFF = '0';
    private const ON = '1';

    public static function counts(Engagement $engagement, Timesheet $entry): bool
    {
        return $engagement->appliesToActivity($entry->getActivity()) && !self::isLeftOut($entry);
    }

    public static function isLeftOut(Timesheet $entry): bool
    {
        return self::stored($entry)?->getValue() === self::OFF;
    }

    /**
     * The entry's stored switch. Kimai's form drops custom fields it does not know from the
     * entry before it is submitted: read it first, pass it to leaveOut() and include().
     */
    public static function stored(Timesheet $entry): ?MetaTableTypeInterface
    {
        return $entry->getMetaField(self::FIELD);
    }

    public static function leaveOut(Timesheet $entry, ?MetaTableTypeInterface $stored): void
    {
        self::store($entry, $stored ?? new TimesheetMeta(), self::OFF);
    }

    public static function include(Timesheet $entry, ?MetaTableTypeInterface $stored): void
    {
        if ($stored !== null) {
            self::store($entry, $stored, self::ON);
        }
    }

    private static function store(Timesheet $entry, MetaTableTypeInterface $field, string $value): void
    {
        $field->setName(self::FIELD);
        $field->setValue($value);
        $field->setIsVisible(false);
        $entry->setMetaField($field);
    }
}
