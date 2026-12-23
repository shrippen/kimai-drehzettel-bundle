<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\Period;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Entity\MailRecipient;
use KimaiPlugin\DrehzettelBundle\Enum\MailStatus;
use KimaiPlugin\DrehzettelBundle\Repository\MailRecipientRepository;
use Psr\Log\LoggerInterface;

/**
 * Sends the automatic timesheet mails that are due (MailSchedule):
 *
 *   cron: bin/console drehzettel:mail:due ──┐
 *   web request end (ScheduledMailSubscriber)├──► sendDue() ──► claim slot ──► PDF + mail
 *
 * A period without film or AZV days is skipped, one after the engagement's end is no event at all. A failed send is retried by the next run,
 * for at most a day after its send time. Each outcome goes to the MailHistory.
 */
class ScheduledMails
{
    private const RETRY_FOR = '+1 day';

    public function __construct(
        private readonly MailRecipientRepository $recipients,
        private readonly MailComposer $composer,
        private readonly PdfExporter $pdf,
        private readonly TimesheetMailer $mailer,
        private readonly DayInputBuilder $days,
        private readonly AzvDays $azvDays,
        private readonly MailHistory $history,
        private readonly LoggerInterface $logger,
    ) {
    }

    // Returns the number of mails sent.
    public function sendDue(\DateTimeImmutable $now): int
    {
        $sent = 0;
        foreach ($this->recipients->findScheduled() as $settings) {
            if ($this->sendIfDue($settings, $now)) {
                ++$sent;
            }
        }

        return $sent;
    }

    private function sendIfDue(MailRecipient $settings, \DateTimeImmutable $now): bool
    {
        $engagement = $settings->getEngagement();
        $local = $now->setTimezone($engagement->getUser()->getDateTimezone());
        $schedule = $settings->getSchedule();
        $slot = $schedule->lastSlot($local);
        if ($slot === null || $settings->isHandled($slot)) {
            return false;
        }

        // Period after the contract: nothing to send and nothing to log. The last one still goes out.
        $period = $schedule->period($slot);
        if ($engagement->endsBefore($period->from)) {
            return false;
        }

        $previous = $this->recipients->claim($settings, $slot);
        if ($previous === false) {
            return false;
        }

        // Everything after the claim: an error must release the send time and not stop the other mails.
        try {
            if ($this->isEmpty($engagement, $period)) {
                $this->logger->info('Drehzettel: automatic mail of engagement {id} skipped, no entries from {from} to {to}', ['id' => $engagement->getId(), 'from' => $period->from->format('Y-m-d'), 'to' => $period->to->format('Y-m-d')]);
                $this->history->automatic($engagement, $slot, $period, $settings->getEmail(), MailStatus::SKIPPED);

                return false; // nothing worked: no empty timesheet
            }

            $document = $this->pdf->export($engagement, $period, $engagement->getPdfOptions());
            $mail = $this->composer->compose($engagement, $period, $settings);
            $this->mailer->send($engagement->getUser(), $settings->getEmail(), $mail, $document);
        } catch (\Throwable $e) {
            $this->logger->error('Drehzettel: automatic mail of engagement {id} failed: {error}', ['id' => $engagement->getId(), 'error' => $e->getMessage()]);
            if ($local < $slot->modify(self::RETRY_FOR)) {
                $this->recipients->release($settings, $previous);
            }
            $this->history->automatic($engagement, $slot, $period, $settings->getEmail(), MailStatus::FAILED, $e->getMessage());

            return false;
        }

        $this->history->automatic($engagement, $slot, $period, $settings->getEmail(), MailStatus::SENT);
        $this->logger->info('Drehzettel: automatic mail of engagement {id} sent to {to} for {from} to {until}', ['id' => $engagement->getId(), 'to' => $settings->getEmail(), 'from' => $period->from->format('Y-m-d'), 'until' => $period->to->format('Y-m-d')]);

        return true;
    }

    // Neither a day with an entry nor a taken AZV day.
    private function isEmpty(Engagement $engagement, Period $period): bool
    {
        return $this->days->build($engagement, $period->from, $period->endExclusive()) === []
            && $this->azvDays->dates($engagement, $period->from, $period->endExclusive()) === [];
    }
}
