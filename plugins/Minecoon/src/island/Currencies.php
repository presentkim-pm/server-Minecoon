<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

use kim\present\bignumber\BigNumber;

/** Keys of the wallet of an island. The resources in the storage are kept in the wallet too, under `resource:<id>`. */
final class Currencies{
    public const string COIN = "coin";
    /** Coins earned by selling since the island started, for the gates of the nodes. Never spent. */
    public const string EARNED = "earned";
    /** Coins earned by selling in every run, kept by a rebirth, for the ranking */
    public const string EARNED_TOTAL = "earned_total";
    /** Kept by a rebirth, which gives them. Buys the nodes of the seed tree. */
    public const string SEED = "seed";
    public const string RESOURCE_PREFIX = "resource:";

    private function __construct(){}

    public static function resource(string $resource) : string{
        return self::RESOURCE_PREFIX . $resource;
    }

    /** A price in whole coins (or seeds): the fraction is rounded up, so a price is never shown or paid in parts */
    public static function price(BigNumber $amount) : BigNumber{
        $whole = $amount->floor();
        return $whole->equals($amount) ? $whole : $whole->add(1);
    }
}
