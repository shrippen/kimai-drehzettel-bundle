<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use App\Entity\Timesheet;
use App\Timesheet\LockdownService;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Entries Kimai no longer lets the user change, by the rules of its
 * TimesheetVoter. Asking the voter itself would also demand the permission
 * edit_other_timesheet, which managers of engagements need not have.
 *
 *   exported                  open with edit_exported_timesheet
 *   lockdown period           open with lockdown_override_timesheet, in its grace period,
 *                             or after that with lockdown_grace_timesheet
 *   before that period        open with lockdown_override_timesheet
 *   project locked until      open for nobody
 */
class EntryLock
{
    private const EXPORTED = 'edit_exported_timesheet';
    private const OVERRIDE = 'lockdown_override_timesheet';
    private const GRACE = 'lockdown_grace_timesheet';

    public function __construct(
        private readonly Security $security,
        private readonly LockdownService $lockdown,
    ) {
    }

    public function isLocked(Timesheet $timesheet): bool
    {
        if ($timesheet->isExported() && !$this->security->isGranted(self::EXPORTED)) {
            return true;
        }

        return $this->inLockdown($timesheet) || $this->inLockedProject($timesheet);
    }

    private function inLockdown(Timesheet $timesheet): bool
    {
        if (!$this->lockdown->isLockdownActive() || $this->security->isGranted(self::OVERRIDE)) {
            return false;
        }

        return !$this->lockdown->isEditable($timesheet, new \DateTimeImmutable(), $this->security->isGranted(self::GRACE));
    }

    // Kimai leaves a running entry open, or it could never be stopped.
    private function inLockedProject(Timesheet $timesheet): bool
    {
        $begin = $timesheet->getBegin();
        if ($begin === null || $timesheet->isRunning()) {
            return false;
        }

        return $timesheet->getProject()?->isLockedAtDate($begin) ?? false;
    }
}
