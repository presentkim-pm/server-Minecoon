<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

enum BuyResult{
    case BOUGHT;
    case UNKNOWN;
    case LOCKED;
    case NOT_ENOUGH;
}
