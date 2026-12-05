<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

/** Keys of the wallet of an island. The resources in the storage are kept in the wallet too, under `resource:<id>`. */
final class Currencies{
    public const string COIN = "coin";
    public const string RESOURCE_PREFIX = "resource:";

    private function __construct(){}

    public static function resource(string $resource) : string{
        return self::RESOURCE_PREFIX . $resource;
    }
}
