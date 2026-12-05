<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

use kim\present\configreader\ConfigReader;

use function is_array;

/** The resources and facilities of facilities.yml. */
final readonly class ProductionConfig{
    public const string FILE = "facilities.yml";

    /** The content of resources/facilities.yml, used when the file of the server has no resources at all. */
    public const array DEFAULTS = [
        "manual-harvest" => ["amount" => 1, "regrow" => 5],
        "resources" => [
            "oak_log" => ["price" => 1, "blocks" => ["oak_log"]],
            "stone" => ["price" => 0.5, "blocks" => ["stone", "cobblestone"]],
            "coal" => ["price" => 4, "blocks" => ["coal_ore"]]
        ],
        "facilities" => [
            "oak_lumber" => [
                "resource" => "oak_log", "base" => 0.3, "level-bonus" => 0.25,
                "cost" => 8, "cost-growth" => 1.25, "start" => 1, "unlock" => ""
            ],
            "stone_mine" => [
                "resource" => "stone", "base" => 0.5, "level-bonus" => 0.25,
                "cost" => 60, "cost-growth" => 1.25, "start" => 0, "unlock" => "mining"
            ],
            "coal_mine" => [
                "resource" => "coal", "base" => 0.1, "level-bonus" => 0.25,
                "cost" => 300, "cost-growth" => 1.25, "start" => 0, "unlock" => "coal"
            ]
        ]
    ];

    /**
     * @param array<string, ResourceDefinition> $resources
     * @param array<string, FacilityDefinition> $facilities
     * @param int                               $harvestAmount resources a player gets for breaking a block
     * @param int                               $regrowTicks   ticks before a harvested block comes back
     */
    public function __construct(
        public array $resources,
        public array $facilities,
        public int $harvestAmount,
        public int $regrowTicks
    ){}

    public static function load(ConfigReader $reader) : self{
        if(!is_array($reader->get("resources"))){
            $reader = ConfigReader::fromArray(self::DEFAULTS, $reader->getPath());
        }
        $harvest = $reader->section("manual-harvest");

        $resources = [];
        $section = $reader->section("resources");
        foreach($section->getKeys() as $id){
            $resource = $section->section($id);
            $resources[$id] = new ResourceDefinition(
                $id,
                $resource->stringList("blocks"),
                $resource->float("price", 0.0, min: 0.0)
            );
        }

        $facilities = [];
        $section = $reader->section("facilities");
        foreach($section->getKeys() as $id){
            $facility = $section->section($id);
            $resource = $facility->string("resource", "");
            if(!isset($resources[$resource])){
                $facility->warn("resource", "must be one of the resources, ignoring the facility");
                continue;
            }
            $facilities[$id] = new FacilityDefinition(
                $id,
                $resource,
                $facility->float("base", 1.0, min: 0.0),
                $facility->float("level-bonus", 0.25, min: 0.0),
                $facility->float("cost", 10.0, min: 0.0),
                $facility->float("cost-growth", 1.15, min: 1.0),
                $facility->int("start", 0, min: 0),
                $facility->string("unlock", "", allowEmpty: true)
            );
        }

        return new self(
            $resources,
            $facilities,
            $harvest->int("amount", 1, min: 0),
            $harvest->ticks("regrow", 5.0, min: 1)
        );
    }
}
