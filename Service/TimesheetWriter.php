<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use App\Entity\Timesheet;

// Saves a changed Kimai entry. The app uses Kimai's TimesheetService (its events run); dev scripts flush.
interface TimesheetWriter
{
    public function update(Timesheet $timesheet): void;

    // False for an entry Kimai has locked (see EntryLock).
    public function mayUpdate(Timesheet $timesheet): bool;
}
