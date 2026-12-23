<?php

// Stand-ins for the few Kimai, Doctrine and PSR types the plugin's classes name: the tests run without Kimai.

namespace App\Entity {
    class User
    {
        public function getTimezone(): string
        {
            return 'Europe/Berlin';
        }

        public function getDateTimezone(): \DateTimeZone
        {
            return new \DateTimeZone($this->getTimezone());
        }
    }

    interface MetaTableTypeInterface
    {
    }

    class TimesheetMeta implements MetaTableTypeInterface
    {
        private string $name = '';
        private ?string $value = null;

        public function setName(string $name): void
        {
            $this->name = $name;
        }

        public function getName(): string
        {
            return $this->name;
        }

        public function setValue(string $value): void
        {
            $this->value = $value;
        }

        public function getValue(): ?string
        {
            return $this->value;
        }

        public function setIsVisible(bool $visible): void
        {
        }
    }

    class Activity
    {
        public function getId(): int
        {
            return 3;
        }
    }

    class Timesheet
    {
        /** @var array<string, TimesheetMeta> */
        private array $meta = [];

        public function __construct(private readonly \DateTime $begin, private readonly \DateTime $end)
        {
        }

        public function getBegin(): \DateTime
        {
            return $this->begin;
        }

        public function getEnd(): \DateTime
        {
            return $this->end;
        }

        public function getActivity(): Activity
        {
            return new Activity();
        }

        public function getMetaField(string $name): ?TimesheetMeta
        {
            return $this->meta[$name] ?? null;
        }

        // Like Kimai: an existing field keeps its value.
        public function setMetaField(TimesheetMeta $meta): void
        {
            $this->meta[$meta->getName()] ??= $meta;
        }
    }

    class Customer
    {
        public function __construct(private readonly ?string $currency = 'EUR')
        {
        }

        public function getName(): string
        {
            return 'ACME';
        }

        public function getCurrency(): ?string
        {
            return $this->currency;
        }
    }

    class Project
    {
        public function __construct(private readonly ?Customer $customer = new Customer())
        {
        }

        public function getId(): int
        {
            return 7;
        }

        public function getName(): string
        {
            return 'Musterfilm';
        }

        public function getCustomer(): ?Customer
        {
            return $this->customer;
        }
    }
}

namespace Doctrine\Bundle\DoctrineBundle\Repository {
    class ServiceEntityRepository
    {
    }
}

namespace Psr\Log {
    interface LoggerInterface
    {
    }
}
