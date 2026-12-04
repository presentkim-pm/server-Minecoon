<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\config;

use kim\present\configreader\ConfigReader;

/**
 * The settings of config.yml, read and validated once at start-up.
 * Bad values never stop the plugin: config-reader falls back to the default and records a warning.
 */
final readonly class Settings{
    /** Default autosave interval in seconds (design doc: every 5 minutes). */
    public const float DEFAULT_AUTOSAVE_SECONDS = 300.0;

    /** Default libdb config, so that keys missing from an old config.yml can still be set by environment variables. */
    public const array DEFAULT_DATABASE_CONFIG = [
        "type" => "sqlite",
        "sqlite" => ["file" => "data.sqlite"],
        "mysql" => [
            "host" => "127.0.0.1",
            "port" => 3306,
            "username" => "root",
            "password" => "",
            "schema" => "minecoon",
            "ssl" => false,
            "init-commands" => []
        ],
        "worker-limit" => 2
    ];

    /**
     * @param int                     $autosaveTicks interval between autosaves of the open islands
     * @param array<array-key, mixed> $database      the `database` section for libdb's Database::create()
     */
    public function __construct(
        public int $autosaveTicks,
        public array $database
    ){}

    /**
     * Reads the settings. Warnings stay in the reader: call `$reader->logWarnings()` afterwards.
     * The database section also reads the shared `LIBDB_*` environment variables.
     */
    public static function load(ConfigReader $reader) : self{
        return new self(
            autosaveTicks: $reader->ticks("autosave-interval", self::DEFAULT_AUTOSAVE_SECONDS, min: 20),
            database: $reader->section("database")->withSharedEnv("LIBDB")->resolve(self::DEFAULT_DATABASE_CONFIG)
        );
    }
}
