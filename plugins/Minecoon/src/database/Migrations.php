<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\database;

use Closure;
use Generator;
use kim\present\libdb\Transaction;

/**
 * Numbered schema steps of the plugin, applied once by libdb's `migrate()`.
 *
 * Rules (see libdb docs/schema.md): never change or renumber a released step, add a new one instead; write steps so
 * that running them twice does no harm (`IF NOT EXISTS`), because MySQL commits DDL at once.
 */
final class Migrations{
    /**
     * The owner name in the `libdb_migrations` table. It is not the plugin name on purpose: the plugin may be
     * renamed, and a new name here would run every step again on an existing database.
     */
    public const string OWNER = "minecoon-core";

    private function __construct(){}

    /** @return array<int, Closure(Transaction) : Generator<mixed, mixed, mixed, mixed>> version => step */
    public static function steps(Tables $tables) : array{
        return [
            // M1: islands (saves) and what belongs to them. CREATE TABLE IF NOT EXISTS, safe to run twice
            1 => static function(Transaction $tx) use ($tables) : Generator{
                yield from $tx->createMissing($tables->islands, $tables->wallets, $tables->nodes, $tables->facilities);
            },
        ];
    }
}
