<?php

use App\Entity\Activity;
use App\Entity\Customer;
use App\Entity\Project;
use App\Entity\User;
use App\Kernel;
use KimaiPlugin\DrehzettelBundle\Domain\Ruleset;
use KimaiPlugin\DrehzettelBundle\Domain\RulesetCodec;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;

/**
 * Invented crew and production for one test case, written straight to the database:
 *
 *   mia  ROLE_USER, 1 500 EUR a week, TV FFS, from 2026-03-01
 *   ben  ROLE_USER, the same project, an engagement of his own
 *   lea  ROLE_ADMIN, may manage every engagement
 *   kim  ROLE_SUPER_ADMIN, may change Kimai's settings
 *
 * Example: $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:45')
 */
final class World
{
    public const PASSWORD = 'e2e-only-password';
    private const PEOPLE = ['mia' => ['Mia Beispiel', 'ROLE_USER'], 'ben' => ['Ben Muster', 'ROLE_USER'], 'lea' => ['Lea Leitung', 'ROLE_ADMIN'], 'kim' => ['Kim System', 'ROLE_SUPER_ADMIN']];
    private const PREFIX = 'e2e_';
    private const CUSTOMER = 'E2E Filmproduktion';
    private const ZONE = 'Europe/Berlin';
    private const LOCKDOWN = 'timesheet.rules.lockdown_';

    /** @var array<string, int> */
    private array $users = [];
    /** @var array<string, int> */
    private array $engagements = [];
    private int $projectId = 0;
    private int $activityId = 0;
    private readonly Kernel $kernel;
    private readonly PDO $db;

    public function __construct()
    {
        (new Symfony\Component\Dotenv\Dotenv())->bootEnv('/opt/kimai/.env');
        $this->kernel = new Kernel('prod', false);
        $this->kernel->boot();
        $this->db = $this->manager()->getConnection()->getNativeConnection();
    }

    public function reset(): void
    {
        $this->clear();
        $em = $this->manager();
        $em->clear();

        $customer = new Customer(self::CUSTOMER);
        $customer->setCurrency('EUR');
        $customer->setCountry('DE');
        $customer->setTimezone(self::ZONE);
        $em->persist($customer);

        $project = new Project();
        $project->setName('E2E Musterfilm');
        $project->setCustomer($customer);
        $em->persist($project);

        $activity = new Activity();
        $activity->setName('Set');
        $activity->setProject($project);
        $em->persist($activity);

        $people = [];
        foreach (self::PEOPLE as $key => [$name, $role]) {
            $people[$key] = $this->user($key, $name, $role);
        }
        $em->flush();

        $engagements = [];
        foreach (['mia', 'ben'] as $key) {
            $engagements[$key] = $this->newEngagement($people[$key], $project);
            $em->persist($engagements[$key]);
        }
        $em->flush();

        $this->users = array_map(static fn (User $u): int => (int) $u->getId(), $people);
        $this->engagements = array_map(static fn (Engagement $e): int => (int) $e->getId(), $engagements);
        $this->projectId = (int) $project->getId();
        $this->activityId = (int) $activity->getId();
    }

    /** Removes everything a case left behind; the foreign keys take the rest along. */
    public function clear(): void
    {
        $this->run('DELETE FROM kimai2_customers WHERE name = ?', [self::CUSTOMER]);
        $this->run('DELETE FROM kimai2_users WHERE username LIKE ?', [self::PREFIX . '%']);
        $this->run('DELETE FROM kimai2_configuration WHERE name LIKE ?', [self::LOCKDOWN . '%']);
        $this->settingsChanged();
    }

    /** Kimai's lockdown for all of March 2026. $grace: how long after it entries stay open, e.g. "+50 years". */
    public function lockMarch(string $grace = ''): void
    {
        $settings = ['period_start' => '2026-03-01 00:00:00', 'period_end' => '2026-03-31 23:59:59', 'grace_period' => $grace];
        foreach ($settings as $name => $value) {
            $this->run('REPLACE INTO kimai2_configuration (name, value) VALUES (?, ?)', [self::LOCKDOWN . $name, $value]);
        }
        $this->settingsChanged();
    }

    // Kimai caches its settings for a day (App\Configuration\ConfigurationService).
    private function settingsChanged(): void
    {
        $this->kernel->getContainer()->get('cache.app')->deleteItem('configurations');
    }

    /** @return int id of the new entry, as Kimai would store it at 20 EUR an hour */
    public function entry(string $person, string $begin, string $end, ?string $note = null): int
    {
        $zone = new DateTimeZone(self::ZONE);
        $utc = new DateTimeZone('UTC');
        $from = (new DateTimeImmutable($begin, $zone))->setTimezone($utc);
        $to = (new DateTimeImmutable($end, $zone))->setTimezone($utc);
        $seconds = $to->getTimestamp() - $from->getTimestamp();
        $this->run(
            'INSERT INTO kimai2_timesheet (user, activity_id, project_id, start_time, end_time, date_tz, duration, description, rate, hourly_rate, internal_rate, timezone, exported, billable, category, modified_at, break)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 20, ?, ?, 0, 1, "work", NOW(), 0)',
            [$this->users[$person], $this->activityId, $this->projectId, $from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s'), substr($begin, 0, 10), $seconds, $note, $seconds / 180, $seconds / 180, self::ZONE],
        );

        return (int) $this->db->lastInsertId();
    }

    /** @return array<string, mixed> */
    public function row(string $table, int $id, string $columns = '*'): array
    {
        return $this->run("SELECT $columns FROM $table WHERE id = ?", [$id])->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param array<string, mixed> $values */
    public function change(string $table, int $id, array $values): void
    {
        $set = implode(', ', array_map(static fn (string $column): string => "$column = ?", array_keys($values)));
        $this->run("UPDATE $table SET $set WHERE id = ?", [...array_values($values), $id]);
    }

    public function engagement(string $person): int
    {
        return $this->engagements[$person];
    }

    public function userId(string $person): int
    {
        return $this->users[$person];
    }

    public function projectId(): int
    {
        return $this->projectId;
    }

    public function activityId(): int
    {
        return $this->activityId;
    }

    public function browser(string $person): Browser
    {
        return new Browser(self::PREFIX . $person, self::PASSWORD);
    }

    public function run(string $sql, array $values = []): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);

        return $statement;
    }

    public function manager(): Doctrine\ORM\EntityManagerInterface
    {
        return $this->kernel->getContainer()->get('doctrine')->getManager();
    }

    public function kernel(): Kernel
    {
        return $this->kernel;
    }

    private function newEngagement(User $user, Project $project): Engagement
    {
        $rules = Rulesets::tvFfs2024();
        $engagement = new Engagement();
        $engagement->setUser($user);
        $engagement->setProject($project);
        $engagement->setRole('Beleuchtung');
        $engagement->setGageCents(150000);
        $engagement->setValidFrom(new DateTimeImmutable('2026-03-01'));
        $engagement->setRulesetName($rules->name);
        $engagement->setRules(RulesetCodec::toArray($rules));

        return $engagement;
    }

    private function user(string $key, string $name, string $role): User
    {
        $user = new User();
        $user->setUserIdentifier(self::PREFIX . $key);
        $user->setAlias($name);
        $user->setEmail(self::PREFIX . $key . '@example.test');
        $user->setEnabled(true);
        $user->addRole($role);
        $user->setPassword(password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]));
        $user->setTimezone(self::ZONE);
        $user->setLanguage('de');
        // Onboarding done: otherwise every page redirects to /wizard/intro.
        $user->setWizardAsSeen('intro');
        $user->setWizardAsSeen('profile');
        $this->manager()->persist($user);

        return $user;
    }
}
