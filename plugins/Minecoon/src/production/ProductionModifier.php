<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

use kim\present\minecoon\island\Island;

/**
 * Bonuses on the production of a facility, from the nodes and the permanent tree. The production is
 * `base × count × level × (1 + additive) × multiplier`: additive bonuses are summed, multipliers are multiplied.
 */
interface ProductionModifier{
    /** Sum of the additive bonuses, 0.1 is +10% */
    public function getAdditive(Island $island, FacilityDefinition $facility) : float;

    /** Product of the multipliers, 1.0 for none */
    public function getMultiplier(Island $island, FacilityDefinition $facility) : float;

    /** Multiplier of the sell price of the resource, 1.0 for none */
    public function getPriceMultiplier(Island $island, ResourceDefinition $resource) : float;
}
