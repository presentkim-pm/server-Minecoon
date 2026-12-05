<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\prestige;

use kim\present\configreader\ConfigReader;

/** The rebirth of prestige.yml. */
final readonly class PrestigeConfig{
    public const string FILE = "prestige.yml";

    public const float DEFAULT_REQUIREMENT = 1_000_000.0;
    public const float DEFAULT_SEED_BASE = 1.0;
    public const float DEFAULT_SEED_EXPONENT = 0.5;

    /**
     * @param float $requirement  coins the island must have earned by selling in this run to be reborn
     * @param float $seedBase     seeds for exactly the requirement
     * @param float $seedExponent seeds = seedBase × (earned / requirement)^seedExponent, rounded down
     */
    public function __construct(
        public float $requirement = self::DEFAULT_REQUIREMENT,
        public float $seedBase = self::DEFAULT_SEED_BASE,
        public float $seedExponent = self::DEFAULT_SEED_EXPONENT
    ){}

    public static function load(ConfigReader $reader) : self{
        $seeds = $reader->section("seeds");
        return new self(
            $reader->float("requirement", self::DEFAULT_REQUIREMENT, min: 1.0),
            $seeds->float("base", self::DEFAULT_SEED_BASE, min: 0.0),
            $seeds->float("exponent", self::DEFAULT_SEED_EXPONENT, min: 0.0)
        );
    }
}
