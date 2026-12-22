<?php

require_once dirname(__DIR__) . '/support.php';

use KimaiPlugin\DrehzettelBundle\Domain\MailSchedule;
use KimaiPlugin\DrehzettelBundle\Domain\MailTemplate;
use KimaiPlugin\DrehzettelBundle\Domain\PdfDocument;
use KimaiPlugin\DrehzettelBundle\Domain\PdfOptions;
use KimaiPlugin\DrehzettelBundle\Domain\Period;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Entity\MailRecipient;
use KimaiPlugin\DrehzettelBundle\Enum\MailRhythm;
use KimaiPlugin\DrehzettelBundle\Enum\MailStatus;
use KimaiPlugin\DrehzettelBundle\Repository\MailRecipientRepository;
use KimaiPlugin\DrehzettelBundle\Service\DayInputBuilder;
use KimaiPlugin\DrehzettelBundle\Service\MailComposer;
use KimaiPlugin\DrehzettelBundle\Service\MailHistory;
use KimaiPlugin\DrehzettelBundle\Service\PdfExporter;
use KimaiPlugin\DrehzettelBundle\Service\ScheduledMails;
use KimaiPlugin\DrehzettelBundle\Service\TimesheetMailer;

// Which automatic mails go out and what the log says. Storage, PDF and mail server are stubbed.

if (!class_exists('App\Entity\User')) {
    eval('namespace App\Entity; class User {
        public function getTimezone(): string { return "Europe/Berlin"; }
        public function getDateTimezone(): \DateTimeZone { return new \DateTimeZone("Europe/Berlin"); } }');
}
if (!class_exists('Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository')) {
    eval('namespace Doctrine\Bundle\DoctrineBundle\Repository; class ServiceEntityRepository {}');
}
if (!interface_exists('Psr\Log\LoggerInterface')) {
    eval('namespace Psr\Log; interface LoggerInterface {}');
}

/** What the run did: mails sent, log rows "<recipient> <status>", send times given back for a retry. */
final class MailRun
{
    /** @var list<string> */
    public array $sent = [];
    /** @var list<string> */
    public array $log = [];
    /** @var list<string> */
    public array $released = [];
}

// Weekly mail on Monday 07:00 for an engagement with these dates.
function mailSettings(string $email, ?string $validTo = null): MailRecipient
{
    $engagement = new Engagement();
    $engagement->setUser(new App\Entity\User());
    $engagement->setRole($email);
    $engagement->setValidFrom(new DateTimeImmutable('2026-03-01'));
    $engagement->setValidTo($validTo === null ? null : new DateTimeImmutable($validTo));

    $settings = new MailRecipient();
    $settings->setEngagement($engagement);
    $settings->setEmail($email);
    $settings->setSchedule(new MailSchedule(MailRhythm::WEEKLY, 1, 7));

    return $settings;
}

/** @param list<MailRecipient> $scheduled */
function scheduledRecipients(array $scheduled, MailRun $run): MailRecipientRepository
{
    return new class($scheduled, $run) extends MailRecipientRepository {
        public function __construct(private readonly array $scheduled, private readonly MailRun $run)
        {
        }

        public function findScheduled(): array
        {
            return $this->scheduled;
        }

        public function claim(MailRecipient $recipient, DateTimeImmutable $slot): string|null|false
        {
            return null;
        }

        public function release(MailRecipient $recipient, ?string $previous): void
        {
            $this->run->released[] = $recipient->getEmail();
        }
    };
}

/**
 * @param list<MailRecipient> $scheduled
 * @param Closure(string): array<mixed> $days days of an engagement by its recipient; may throw
 */
function sendDue(array $scheduled, string $now, Closure $days): MailRun
{
    $run = new MailRun();

    $composer = new class extends MailComposer {
        public function __construct()
        {
        }

        public function compose(Engagement $engagement, Period $period, ?MailRecipient $settings): MailTemplate
        {
            return new MailTemplate('Stundenzettel', 'Anbei');
        }
    };
    $pdf = new class extends PdfExporter {
        public function __construct()
        {
        }

        public function export(Engagement $engagement, Period $period, PdfOptions $options, ?string $locale = null): PdfDocument
        {
            return new PdfDocument('x.pdf', 'x');
        }
    };
    $mailer = new class($run) extends TimesheetMailer {
        public function __construct(private readonly MailRun $run)
        {
        }

        public function send(App\Entity\User $sender, string $toAddress, MailTemplate $mail, PdfDocument $document): void
        {
            $this->run->sent[] = $toAddress;
        }
    };
    $inputs = new class($days) extends DayInputBuilder {
        public function __construct(private readonly Closure $days)
        {
        }

        public function build(Engagement $engagement, DateTimeImmutable $from, DateTimeImmutable $to, array $drafts = []): array
        {
            return ($this->days)($engagement->getRole());
        }
    };
    $history = new class($run) extends MailHistory {
        public function __construct(private readonly MailRun $run)
        {
        }

        public function automatic(Engagement $engagement, DateTimeImmutable $slot, Period $period, string $recipient, MailStatus $status, ?string $error = null): void
        {
            $this->run->log[] = trim("$recipient {$status->value} $error");
        }
    };
    $logger = new class implements Psr\Log\LoggerInterface {
        public function __call(string $level, array $arguments): void
        {
        }
    };

    (new ScheduledMails(scheduledRecipients($scheduled, $run), $composer, $pdf, $mailer, $inputs, $history, $logger))->sendDue(new DateTimeImmutable($now, new DateTimeZone('Europe/Berlin')));

    return $run;
}

$worked = static fn (): array => ['a day'];
$nothing = static fn (): array => [];

$run = sendDue([mailSettings('a@example.test')], '2026-03-16 08:00', $worked);
check('due mail sent and logged', [['a@example.test'], ['a@example.test sent']], [$run->sent, $run->log]);
$run = sendDue([mailSettings('a@example.test')], '2026-03-16 08:00', $nothing);
check('week without entries skipped', [[], ['a@example.test skipped']], [$run->sent, $run->log]);

// Contract until Wed 2026-03-11: its last week (9-15 March) still goes out, the next one is no event.
$ended = static fn (): array => [mailSettings('a@example.test', '2026-03-11')];
$run = sendDue($ended(), '2026-03-16 08:00', $worked);
check('last week of the contract sent', [['a@example.test'], ['a@example.test sent']], [$run->sent, $run->log]);
$run = sendDue($ended(), '2026-03-23 08:00', $nothing);
check('week after the contract: no mail, no log', [[], []], [$run->sent, $run->log]);
// Ended on a Sunday: the week from Monday on is after it.
$run = sendDue([mailSettings('a@example.test', '2026-03-15')], '2026-03-23 08:00', $nothing);
check('week right after the contract: no log', [], $run->log);

// One engagement whose days cannot be calculated: logged as failed, retried, the next one still gets its mail.
$broken = static fn (string $email): array => $email === 'kaputt@example.test' ? throw new RuntimeException('bad day') : ['a day'];
$two = static fn (): array => [mailSettings('kaputt@example.test'), mailSettings('b@example.test')];
$caught = static function (Closure $send): MailRun|string {
    try {
        return $send();
    } catch (RuntimeException $e) {
        return 'thrown: ' . $e->getMessage();
    }
};
$run = $caught(static fn (): MailRun => sendDue($two(), '2026-03-16 08:00', $broken));
check('broken engagement: others are sent, failure logged', [['b@example.test'], ['kaputt@example.test failed bad day', 'b@example.test sent'], ['kaputt@example.test']], $run instanceof MailRun ? [$run->sent, $run->log, $run->released] : $run);
