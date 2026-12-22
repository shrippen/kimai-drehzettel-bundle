<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

/**
 * AZV credit of one engagement up to a date (Azv): earned, and what AZV days left of it.
 *
 *   26 shooting days              -> minutes 780, days 1, openMinutes 180
 *   26 shooting days, 1 day taken -> remaining 180, remainingDays 0
 *    5 shooting days, 1 day taken -> remaining -450: taken ahead (TZ 6.3)
 */
final class AzvBalance
{
    /**
     * @param ?\DateTimeImmutable $countsFrom first counted day, null when not eligible
     * @param \DateTimeImmutable $until last counted day, inclusive
     */
    public function __construct(
        public readonly bool $eligible,
        public readonly ?\DateTimeImmutable $countsFrom,
        public readonly \DateTimeImmutable $until,
        public readonly int $shootingDays,
        public readonly int $takenDays = 0,
    ) {
    }

    public static function none(\DateTimeImmutable $until): self
    {
        return new self(false, null, $until, 0);
    }

    public function minutes(): int
    {
        return Azv::minutes($this->shootingDays);
    }

    // Below zero when a day was taken ahead of its credit.
    public function remaining(): int
    {
        return $this->minutes() - $this->takenDays * Azv::DAY_MINUTES;
    }

    public function remainingDays(): int
    {
        return intdiv(max(0, $this->remaining()), Azv::DAY_MINUTES);
    }

    // Whole AZV days of 10 h.
    public function days(): int
    {
        return intdiv($this->minutes(), Azv::DAY_MINUTES);
    }

    // Credit beyond whole AZV days, paid through the time account (PA FAQ) unless the block completes.
    public function openMinutes(): int
    {
        return $this->minutes() % Azv::DAY_MINUTES;
    }
}
