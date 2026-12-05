<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\world;

use kim\present\minecoon\island\Island;
use kim\present\minecoon\island\IslandManager;
use kim\present\minecoon\island\OpenIsland;
use kim\present\minecoon\Main;
use kim\present\minecoon\production\FacilityDefinition;
use pocketmine\block\Block;
use pocketmine\block\Leaves;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\Wood;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\item\StringToItemParser;
use pocketmine\world\World;

use function array_values;
use function count;
use function implode;
use function microtime;
use function min;
use function spl_object_id;
use function str_replace;

/**
 * The facilities of an island, built in its world: each facility has a plot, which shows a tree or an ore pillar for
 * each one owned (up to four). A plot is empty grass while its facility is locked, and bare ground (podzol or gravel)
 * while none is owned. Using a block of a plot opens the menu on that facility.
 *
 * The blocks of an island are not saved: the world comes from the template each time the island opens, and sync()
 * builds the plots on it, then again whenever what they show changes (a purchase, a rebirth, a reset).
 */
final class FacilitySites implements Listener{
    /** North-west corners (x, z) of the plots, in the order of the facilities in facilities.yml. Spawn is in the middle */
    public const array PLOTS = [[-7, -7], [-2, -7], [3, -7], [-7, -2], [3, -2], [-7, 3], [-2, 3], [3, 3]];
    /** Plots are SIZE × SIZE */
    public const int SIZE = 4;
    /** Where the units of a plot stand (x, z in the plot), in the order they appear */
    public const array SPOTS = [[0, 0], [3, 3], [3, 0], [0, 3]];
    /** Blocks above the surface that a plot may use, cleared before it is built */
    private const int HEIGHT = 7;
    /** Seconds before a player can open the menu from a plot again (the client repeats the interaction) */
    private const float COOLDOWN = 0.5;

    /** @var array<int, string> spl_object_id of a world => what its plots show (signature) */
    private array $built = [];
    /** @var array<int, float> player id => time the menu was last opened from a plot */
    private array $opened = [];

    public function __construct(
        private readonly Main $plugin,
        private readonly IslandManager $islands
    ){}

    /**
     * The facility of the plot at x, z, null when there is none. With a margin, a plot also takes the blocks that
     * far around it (the leaves of its trees reach one block out)
     */
    public function facilityAt(int $x, int $z, int $margin = 0) : ?FacilityDefinition{
        $facilities = array_values($this->plugin->getProduction()->getConfig()->facilities);
        foreach(self::PLOTS as $index => [$plotX, $plotZ]){
            if($x >= $plotX - $margin && $x < $plotX + self::SIZE + $margin && $z >= $plotZ - $margin && $z < $plotZ + self::SIZE + $margin){
                return $facilities[$index] ?? null;
            }
        }
        return null;
    }

    /** The unlocked facility whose plot has the block at x, z: in the plot, or else one block out of an unlocked plot */
    private function unlockedAt(Island $island, int $x, int $z) : ?FacilityDefinition{
        $production = $this->plugin->getProduction();
        $facility = $this->facilityAt($x, $z);
        if($facility !== null){
            return $production->isUnlocked($island, $facility) ? $facility : null;
        }
        $facilities = array_values($production->getConfig()->facilities);
        foreach(self::PLOTS as $index => [$plotX, $plotZ]){
            $near = $facilities[$index] ?? null;
            if($near !== null && $x >= $plotX - 1 && $x <= $plotX + self::SIZE && $z >= $plotZ - 1 && $z <= $plotZ + self::SIZE && $production->isUnlocked($island, $near)){
                return $near;
            }
        }
        return null;
    }

    /**
     * Builds the plots of the islands when what they show changed, and forgets the worlds of closed islands
     *
     * @param list<OpenIsland> $islands every open island
     */
    public function syncAll(array $islands) : void{
        $open = [];
        foreach($islands as $opened){
            $open[spl_object_id($opened->world)] = true;
            $this->sync($opened);
        }
        foreach($this->built as $id => $_){
            if(!isset($open[$id])){
                unset($this->built[$id]);
            }
        }
    }

    /** Builds the plots of the island when what they show changed. The first time, the whole island is cleared */
    public function sync(OpenIsland $opened) : void{
        $id = spl_object_id($opened->world);
        $signature = $this->signature($opened->island);
        $built = $this->built[$id] ?? null;
        if($built === $signature){
            return;
        }
        if($built === null){
            self::clear($opened->world, -IslandGenerator::HALF_SIZE, -IslandGenerator::HALF_SIZE, IslandGenerator::HALF_SIZE * 2);
        }
        $this->build($opened);
        $this->built[$id] = $signature;
    }

    /** What the plots of the island show: the units of each facility, "-" for a locked one */
    private function signature(Island $island) : string{
        $production = $this->plugin->getProduction();
        $parts = [];
        foreach($production->getConfig()->facilities as $facility){
            $parts[] = $production->isUnlocked($island, $facility) ? (string) min(count(self::SPOTS), $island->getFacility($facility->id)->count) : "-";
        }
        return implode(",", $parts);
    }

    private function build(OpenIsland $opened) : void{
        $world = $opened->world;
        $island = $opened->island;
        $production = $this->plugin->getProduction();
        $facilities = array_values($production->getConfig()->facilities);
        // a tree reaches one block out of its plot: clear around every plot first, then build them all
        foreach(self::PLOTS as [$plotX, $plotZ]){
            self::clear($world, $plotX - 1, $plotZ - 1, self::SIZE + 2);
        }
        foreach(self::PLOTS as $index => [$plotX, $plotZ]){
            $facility = $facilities[$index] ?? null;
            if($facility === null || !$production->isUnlocked($island, $facility)){
                continue;
            }
            $unit = $this->unitOf($facility);
            for($x = 0; $x < self::SIZE; ++$x){
                for($z = 0; $z < self::SIZE; ++$z){
                    $world->setBlockAt($plotX + $x, IslandGenerator::SURFACE_Y, $plotZ + $z, $unit[0], false);
                }
            }
            $units = min(count(self::SPOTS), $island->getFacility($facility->id)->count);
            for($i = 0; $i < $units; ++$i){
                [$x, $z] = self::SPOTS[$i];
                foreach($unit[1] as [$dx, $dy, $dz, $block]){
                    $world->setBlockAt($plotX + $x + $dx, IslandGenerator::SURFACE_Y + $dy, $plotZ + $z + $dz, $block, false);
                }
            }
        }
    }

    /** Grass on the surface and air above it, on a square of the island */
    private static function clear(World $world, int $fromX, int $fromZ, int $size) : void{
        $min = -IslandGenerator::HALF_SIZE;
        $max = IslandGenerator::HALF_SIZE - 1;
        for($x = $fromX; $x < $fromX + $size; ++$x){
            for($z = $fromZ; $z < $fromZ + $size; ++$z){
                if($x < $min || $x > $max || $z < $min || $z > $max){
                    continue;
                }
                $world->setBlockAt($x, IslandGenerator::SURFACE_Y, $z, VanillaBlocks::GRASS(), false);
                for($y = 1; $y <= self::HEIGHT; ++$y){
                    $world->setBlockAt($x, IslandGenerator::SURFACE_Y + $y, $z, VanillaBlocks::AIR(), false);
                }
            }
        }
    }

    /**
     * The ground of the plot and the blocks of one unit: a small tree for a log resource, a pillar of two blocks for
     * the others. The blocks are the resource blocks, so they can be harvested by hand like the others.
     *
     * @return array{Block, list<array{int, int, int, Block}>} ground, then x, y, z (from the spot) and block
     */
    private function unitOf(FacilityDefinition $facility) : array{
        $parser = StringToItemParser::getInstance();
        $name = $this->plugin->getProduction()->getConfig()->resources[$facility->resource]->blocks[0] ?? "stone";
        $block = $parser->parse($name)?->getBlock() ?? VanillaBlocks::STONE();
        if(!$block instanceof Wood){
            return [VanillaBlocks::GRAVEL(), [[0, 1, 0, $block], [0, 2, 0, $block]]];
        }
        $leaves = $parser->parse(str_replace("_log", "_leaves", $name))?->getBlock();
        $leaves = $leaves instanceof Leaves ? $leaves : VanillaBlocks::OAK_LEAVES();
        $leaves->setNoDecay(true);
        $blocks = [[0, 1, 0, $block], [0, 2, 0, $block], [0, 3, 0, $block], [0, 5, 0, $leaves]];
        for($dx = -1; $dx <= 1; ++$dx){
            for($dz = -1; $dz <= 1; ++$dz){
                if($dx !== 0 || $dz !== 0){
                    $blocks[] = [$dx, 3, $dz, $leaves];
                }
                if($dx === 0 || $dz === 0){
                    $blocks[] = [$dx, 4, $dz, $leaves];
                }
            }
        }
        return [VanillaBlocks::PODZOL(), $blocks];
    }

    /**
     * Using a block of an unlocked plot opens the menu on its facility, also with the menu item in hand (which
     * cancels the interaction to open the menu)
     *
     * @priority HIGH
     * @handleCancelled
     */
    public function onInteract(PlayerInteractEvent $event) : void{
        if($event->getAction() !== PlayerInteractEvent::RIGHT_CLICK_BLOCK){
            return;
        }
        $block = $event->getBlock();
        $position = $block->getPosition();
        $opened = $this->islands->getByWorld($position->getWorld());
        if($opened === null || $position->getFloorY() < IslandGenerator::SURFACE_Y){
            return;
        }
        $facility = $this->unlockedAt($opened->island, $position->getFloorX(), $position->getFloorZ());
        if($facility === null){
            return;
        }
        $event->cancel();
        $player = $event->getPlayer();
        $now = microtime(true);
        if($now - ($this->opened[$player->getId()] ?? 0.0) < self::COOLDOWN){
            return;
        }
        $this->opened[$player->getId()] = $now;
        $this->plugin->openFacility($player, $facility->id);
    }
}
