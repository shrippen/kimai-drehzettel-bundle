<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use App\Entity\Timesheet;
use App\Timesheet\TimesheetService;

class KimaiTimesheetWriter implements TimesheetWriter
{
    public function __construct(
        private readonly TimesheetService $service,
        private readonly AmountKeeper $amounts,
        private readonly EngagementAccess $access,
    ) {
    }

    public function update(Timesheet $timesheet): void
    {
        $this->amounts->during($timesheet, fn () => $this->service->updateTimesheet($timesheet));
    }

    public function mayUpdate(Timesheet $timesheet): bool
    {
        return !$timesheet->isExported() || $this->access->canEditExported();
    }
}
