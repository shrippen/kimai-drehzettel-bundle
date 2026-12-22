<?php

// Stand-ins for the optional holiday plugin.

namespace KimaiPlugin\HolidayBundle\Entity {
    class PublicHolidayGroup
    {
        public function __construct(private readonly int $id)
        {
        }

        public function getId(): int
        {
            return $this->id;
        }
    }
}

namespace KimaiPlugin\HolidayBundle\Service {
    use KimaiPlugin\HolidayBundle\Entity\PublicHolidayGroup;

    class UserWorkContract
    {
        public function __construct(private readonly PublicHolidayGroup $group)
        {
        }

        public function getPublicHolidayGroup(\App\Entity\User $user): PublicHolidayGroup
        {
            return $this->group;
        }
    }
}

namespace KimaiPlugin\HolidayBundle\Repository {
    use KimaiPlugin\HolidayBundle\Entity\PublicHolidayGroup;

    class PublicHolidayRepository
    {
        public int $queries = 0;

        /** @param list<string> $days "group id|2026-05-01" */
        public function __construct(private readonly array $days)
        {
        }

        public function findOneByGroupAndDate(PublicHolidayGroup $group, \DateTimeInterface $date): ?object
        {
            $this->queries++;

            return in_array($group->getId() . '|' . $date->format('Y-m-d'), $this->days, true) ? new \stdClass() : null;
        }
    }
}
