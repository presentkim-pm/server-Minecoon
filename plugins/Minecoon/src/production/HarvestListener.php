<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\production;

use kim\present\minecoon\island\IslandManager;
use pocketmine\block\BlockTypeIds;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\Listener;
use pocketmine\item\StringToItemParser;
use pocketmine\plugin\Plugin;
use pocketmine\scheduler\ClosureTask;

/**
 * Breaking a resource block on an island puts the resource in the storage of the island instead of dropping the block,
 * and the block comes back after a while. The protection of {@link \kim\present\minecoon\island\IslandListener}
 * runs first: a cancelled break gives nothing.
 */
final class HarvestListener implements Listener{
    /** @var array<int, ResourceDefinition> block type id => resource */
    private array $byBlock = [];

    public function __construct(
        private readonly Plugin $plugin,
        private readonly IslandManager $islands,
        private readonly Production $production
    ){
        $parser = StringToItemParser::getInstance();
        foreach($production->getConfig()->resources as $resource){
            foreach($resource->blocks as $name){
                $typeId = $parser->parse($name)?->getBlock()->getTypeId() ?? BlockTypeIds::AIR;
                if($typeId === BlockTypeIds::AIR){
                    $plugin->getLogger()->warning("Unknown block \"$name\" of the resource \"{$resource->id}\" in " . ProductionConfig::FILE);
                    continue;
                }
                $this->byBlock[$typeId] = $resource;
            }
        }
    }

    /** @priority HIGH */
    public function onBreak(BlockBreakEvent $event) : void{
        $block = $event->getBlock();
        $resource = $this->byBlock[$block->getTypeId()] ?? null;
        if($resource === null){
            return;
        }
        $position = $block->getPosition();
        $world = $position->getWorld();
        $opened = $this->islands->getByWorld($world);
        if($opened === null){
            return;
        }
        $this->production->harvest($opened->island, $resource);
        $event->setDrops([]);
        $event->setXpDropAmount(0);

        $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(static function() use ($world, $position, $block) : void{
            if($world->isLoaded() && $world->getBlock($position)->getTypeId() === BlockTypeIds::AIR){
                $world->setBlock($position, $block);
            }
        }), $this->production->getConfig()->regrowTicks);
    }
}
