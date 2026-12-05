<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

use kim\present\minecoon\island\Island;

/** No bonus at all. */
final class NoModifier implements ProductionModifier{
    public function getAdditive(Island $island, FacilityDefinition $facility) : float{
        return 0.0;
    }

    public function getMultiplier(Island $island, FacilityDefinition $facility) : float{
        return 1.0;
    }

    public function getPriceMultiplier(Island $island, ResourceDefinition $resource) : float{
        return 1.0;
    }
}
