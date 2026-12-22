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
