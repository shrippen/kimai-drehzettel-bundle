<?php

namespace KimaiPlugin\DrehzettelBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use KimaiPlugin\DrehzettelBundle\Repository\AzvDayRepository;

// An AZV day taken (TV FFS TZ 6.3): a free and paid day, so Kimai has no entry for it.
#[ORM\Entity(repositoryClass: AzvDayRepository::class)]
#[ORM\Table(name: 'kimai2_ext_drehzettel_azv_day')]
#[ORM\UniqueConstraint(name: 'uniq_drehzettel_azv_day', columns: ['engagement_id', 'date'])]
class AzvDay
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Engagement::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Engagement $engagement;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $date;

    public function __construct(Engagement $engagement, \DateTimeImmutable $date)
    {
        $this->engagement = $engagement;
        $this->date = $date;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }
}
