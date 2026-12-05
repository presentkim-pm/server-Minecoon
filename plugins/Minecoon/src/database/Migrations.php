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
use kim\present\minecoon\tutorial\TutorialStep;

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
            // M3: the ranking. One DDL a step, and safe to run twice (a new database has the columns from step 1)
            2 => static function(Transaction $tx) : Generator{
                yield from self::addColumn($tx, "islands", "score", "DOUBLE NOT NULL DEFAULT 0");
            },
            3 => static function(Transaction $tx) : Generator{
                yield from self::addColumn($tx, "islands", "owner_name", "VARCHAR(32) NOT NULL DEFAULT ''");
            },
            // M3: members and public islands
            4 => static function(Transaction $tx) use ($tables) : Generator{
                yield from $tx->createMissing($tables->members);
            },
            5 => static function(Transaction $tx) : Generator{
                yield from self::addColumn($tx, "islands", "is_public", "INTEGER NOT NULL DEFAULT 0");
            },
            6 => static function(Transaction $tx) : Generator{
                if(yield from self::addColumn($tx, "islands", "tutorial", "INTEGER NOT NULL DEFAULT 0")){
                    // the islands made before the tutorial existed have nothing left to learn
                    yield from $tx->raw("UPDATE islands SET tutorial = " . TutorialStep::last()->value)->run();
                }
            },
        ];
    }

    /**
     * Adds the column if the table does not have it yet. MySQL commits an ALTER TABLE at once, so a step that stopped
     * after it runs again at the next start and must not fail then.
     *
     * @return Generator<mixed, mixed, mixed, bool> whether the column was added
     */
    private static function addColumn(Transaction $tx, string $table, string $column, string $definition) : Generator{
        $found = yield from $tx->raw([
            "sqlite" => "SELECT 1 FROM pragma_table_info('$table') WHERE name = '$column'",
            "mysql" => "SELECT 1 FROM information_schema.COLUMNS "
                . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND COLUMN_NAME = '$column'"
        ])->fetchAll();
        if($found === []){
            yield from $tx->raw("ALTER TABLE $table ADD COLUMN $column $definition")->run();
            return true;
        }
        return false;
    }
}
