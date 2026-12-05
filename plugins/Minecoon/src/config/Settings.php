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

    /** Default PhaseWorld template name of the islands. */
    public const string DEFAULT_ISLAND_TEMPLATE = "minecoon_island";

    /** Players must accept the resource pack to join */
    public const string PACK_REQUIRED = "required";
    /** The pack is offered, players may decline it and see the plain forms */
    public const string PACK_OPTIONAL = "optional";
    /** The pack is not registered */
    public const string PACK_OFF = "off";

    /** Default `command` section: the name, aliases and permission of /island and its subcommands (libcommand). */
    public const array DEFAULT_COMMAND = [
        "name" => "island",
        "aliases" => ["섬", "is"],
        "permission" => "true",
        "children" => [
            "go" => ["name" => "go", "aliases" => ["이동"], "permission" => "true"],
            "leave" => ["name" => "leave", "aliases" => ["나가기"], "permission" => "true"],
            "info" => ["name" => "info", "aliases" => ["정보"], "permission" => "true"],
            "sell" => ["name" => "sell", "aliases" => ["판매"], "permission" => "true"],
            "facilities" => ["name" => "facilities", "aliases" => ["시설"], "permission" => "true"],
            "buy" => ["name" => "buy", "aliases" => ["구매"], "permission" => "true"],
            "nodes" => ["name" => "nodes", "aliases" => ["노드"], "permission" => "true"],
            "seeds" => ["name" => "seeds", "aliases" => ["씨앗"], "permission" => "true"],
            "rebirth" => ["name" => "rebirth", "aliases" => ["환생"], "permission" => "true"],
            "ranking" => ["name" => "ranking", "aliases" => ["순위"], "permission" => "true"],
            "invite" => ["name" => "invite", "aliases" => ["초대"], "permission" => "true"],
            "kick" => ["name" => "kick", "aliases" => ["추방"], "permission" => "true"],
            "promote" => ["name" => "promote", "aliases" => ["승급"], "permission" => "true"],
            "demote" => ["name" => "demote", "aliases" => ["강등"], "permission" => "true"],
            "visit" => ["name" => "visit", "aliases" => ["방문"], "permission" => "true"],
            "members" => ["name" => "members", "aliases" => ["구성원"], "permission" => "true"],
            "public" => ["name" => "public", "aliases" => ["공개"], "permission" => "true"],
            "list" => ["name" => "list", "aliases" => ["목록"], "permission" => "true"],
            "help" => ["name" => "help", "aliases" => ["도움말", "?"], "permission" => "true"]
        ]
    ];

    /**
     * @param int                     $autosaveTicks  interval between autosaves of the open islands
     * @param array<array-key, mixed> $database       the `database` section for libdb's Database::create()
     * @param string                  $islandTemplate PhaseWorld template name of the islands
     * @param array<array-key, mixed> $command        the `command` section for libcommand's CommandConfigData
     * @param string                  $resourcePack   one of the PACK_ constants
     * @param bool                    $tutorial       show the hints of the tutorial to new players
     */
    public function __construct(
        public int $autosaveTicks,
        public array $database,
        public string $islandTemplate,
        public array $command,
        public string $resourcePack = self::PACK_REQUIRED,
        public bool $tutorial = true
    ){}

    /**
     * Reads the settings. Warnings stay in the reader: call `$reader->logWarnings()` afterwards.
     * The database section also reads the shared `LIBDB_*` environment variables.
     */
    public static function load(ConfigReader $reader) : self{
        return new self(
            autosaveTicks: $reader->ticks("autosave-interval", self::DEFAULT_AUTOSAVE_SECONDS, min: 20),
            database: $reader->section("database")->withSharedEnv("LIBDB")->resolve(self::DEFAULT_DATABASE_CONFIG),
            islandTemplate: $reader->section("island")->string("template", self::DEFAULT_ISLAND_TEMPLATE),
            command: $reader->has("command") ? $reader->section("command")->getAll() : self::DEFAULT_COMMAND,
            resourcePack: $reader->choice("resource-pack", [self::PACK_REQUIRED, self::PACK_OPTIONAL, self::PACK_OFF], self::PACK_REQUIRED),
            tutorial: $reader->bool("tutorial", true)
        );
    }
}
