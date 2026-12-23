<?php

namespace KimaiPlugin\DrehzettelBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use KimaiPlugin\DrehzettelBundle\Entity\AzvDay;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;

/**
 * @extends ServiceEntityRepository<AzvDay>
 */
class AzvDayRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AzvDay::class);
    }

    public function findDay(Engagement $engagement, \DateTimeImmutable $date): ?AzvDay
    {
        return $this->findOneBy(['engagement' => $engagement, 'date' => $date]);
    }

    /**
     * @return list<AzvDay> days in [from, to)
     */
    public function findRange(Engagement $engagement, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->createQueryBuilder('d')
            ->where('d.engagement = :engagement')
            ->andWhere('d.date >= :from')
            ->andWhere('d.date < :to')
            ->setParameter('engagement', $engagement)
            ->setParameter('from', $from, 'date_immutable')
            ->setParameter('to', $to, 'date_immutable')
            ->orderBy('d.date', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function save(AzvDay $day): void
    {
        $this->getEntityManager()->persist($day);
        $this->getEntityManager()->flush();
    }

    public function delete(AzvDay $day): void
    {
        $this->getEntityManager()->remove($day);
        $this->getEntityManager()->flush();
    }
}
