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
        "offline" => ["max-hours" => 8, "efficiency" => 0.5],
        "auto-sell" => ["interval" => 10],
        "resources" => [
            "oak_log" => ["price" => 1, "blocks" => ["oak_log"]],
            "stone" => ["price" => 0.5, "blocks" => ["stone", "cobblestone"]],
            "coal" => ["price" => 4, "blocks" => ["coal_ore"]],
            "birch_log" => ["price" => 3, "blocks" => ["birch_log"]],
            "copper" => ["price" => 15, "blocks" => ["copper_ore"]],
            "iron" => ["price" => 40, "blocks" => ["iron_ore"]],
            "gold" => ["price" => 120, "blocks" => ["gold_ore"]]
        ],
        "facilities" => [
            "oak_lumber" => ["resource" => "oak_log", "base" => 0.3, "level-bonus" => 0.25, "cost" => 8, "cost-growth" => 1.25, "start" => 1, "unlock" => ""],
            "stone_mine" => ["resource" => "stone", "base" => 0.5, "level-bonus" => 0.25, "cost" => 60, "cost-growth" => 1.25, "start" => 0, "unlock" => "mining"],
            "coal_mine" => ["resource" => "coal", "base" => 0.1, "level-bonus" => 0.25, "cost" => 300, "cost-growth" => 1.25, "start" => 0, "unlock" => "coal"],
            "birch_lumber" => ["resource" => "birch_log", "base" => 0.3, "level-bonus" => 0.25, "cost" => 2000, "cost-growth" => 1.25, "start" => 0, "unlock" => "birch"],
            "copper_mine" => ["resource" => "copper", "base" => 0.2, "level-bonus" => 0.25, "cost" => 5000, "cost-growth" => 1.25, "start" => 0, "unlock" => "copper"],
            "iron_mine" => ["resource" => "iron", "base" => 0.1, "level-bonus" => 0.25, "cost" => 25000, "cost-growth" => 1.25, "start" => 0, "unlock" => "iron"],
            "gold_mine" => ["resource" => "gold", "base" => 0.1, "level-bonus" => 0.25, "cost" => 200000, "cost-growth" => 1.25, "start" => 0, "unlock" => "gold"]
        ]
    ];

    /**
     * @param array<string, ResourceDefinition> $resources
     * @param array<string, FacilityDefinition> $facilities
     * @param int                               $harvestAmount resources a player gets for breaking a block
     * @param int                               $regrowTicks   ticks before a harvested block comes back
     * @param float                             $offlineHours  hours of production kept while the island is closed
     * @param float                             $offlineEfficiency share of the production made while it is closed
     * @param int                               $autoSellSeconds seconds between two sales of the auto-sell node
     */
    public function __construct(
        public array $resources,
        public array $facilities,
        public int $harvestAmount,
        public int $regrowTicks,
        public float $offlineHours = 8.0,
        public float $offlineEfficiency = 0.5,
        public int $autoSellSeconds = 10
    ){}

    public static function load(ConfigReader $reader) : self{
        if(!is_array($reader->get("resources"))){
            $reader = ConfigReader::fromArray(self::DEFAULTS, $reader->getPath());
        }
        $harvest = $reader->section("manual-harvest");
        $offline = $reader->section("offline");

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
            $harvest->ticks("regrow", 5.0, min: 1),
            $offline->float("max-hours", 8.0, min: 0.0),
            $offline->float("efficiency", 0.5, min: 0.0, max: 1.0),
            $reader->section("auto-sell")->int("interval", 10, min: 1)
        );
    }
}
