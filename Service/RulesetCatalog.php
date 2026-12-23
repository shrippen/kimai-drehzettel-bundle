<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\Ruleset;
use KimaiPlugin\DrehzettelBundle\Domain\RulesetCodec;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Repository\FilmRulesetRepository;

/**
 * Ruleset templates: built-in presets first, then user-defined by name.
 */
class RulesetCatalog
{
    public const TV_FFS_2024 = 'tv_ffs_2024';
    public const TV_FFS_2024_REDUCED = 'tv_ffs_2024_reduced';
    public const QUARTER_HOUR = 'quarter_hour';
    public const PRESETS = [self::TV_FFS_2024, self::TV_FFS_2024_REDUCED, self::QUARTER_HOUR];

    public function __construct(private readonly FilmRulesetRepository $custom)
    {
    }

    /**
     * @return list<string> keys usable in get()
     */
    public function keys(): array
    {
        $keys = self::PRESETS;
        foreach ($this->custom->findAllSorted() as $ruleset) {
            $keys[] = $ruleset->getName();
        }

        return $keys;
    }

    // Preset keys win in get(): a custom ruleset of that name could never be picked.
    public function isPresetKey(string $name): bool
    {
        return \in_array($name, self::PRESETS, true);
    }

    public function get(string $key): Ruleset
    {
        if ($key === self::TV_FFS_2024) {
            return Rulesets::tvFfs2024();
        }
        if ($key === self::TV_FFS_2024_REDUCED) {
            return Rulesets::tvFfs2024Reduced();
        }
        if ($key === self::QUARTER_HOUR) {
            return Rulesets::quarterHour();
        }

        $custom = $this->custom->findByName($key);
        if ($custom === null) {
            throw new \InvalidArgumentException("Unknown ruleset '$key'.");
        }

        return RulesetCodec::fromArray($custom->getRules());
    }
}
