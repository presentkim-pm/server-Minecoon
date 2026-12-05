<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\island;

use Closure;
use Generator;
use kim\present\minecoon\world\IslandWorlds;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\world\World;
use SOFe\AwaitGenerator\Await;
use Throwable;

use function array_values;
use function count;

/**
 * Opens and closes islands. An island is open while its owner plays on it: its save is in memory and its world is a
 * PhaseWorld instance. Closing saves it and closes the world.
 */
final class IslandManager{
    /** @var array<string, OpenIsland> owner uuid => open island */
    private array $open = [];
    /** @var array<int, OpenIsland> world id => open island */
    private array $byWorld = [];
    /** @var array<string, list<array{Closure(OpenIsland) : void, Closure(Throwable) : void}>> owner uuid => waiters */
    private array $opening = [];

    /**
     * @param Closure(Island, bool) : void $preparer prepares an island that open() loaded (false) or created (true):
     *                                              starting facilities, offline progress...
     */
    public function __construct(
        private readonly Server $server,
        private readonly IslandRepository $repository,
        private readonly IslandWorlds $worlds,
        private readonly Closure $preparer
    ){}

    public function get(string $owner) : ?OpenIsland{
        return $this->open[$owner] ?? null;
    }

    public function getByWorld(World $world) : ?OpenIsland{
        return $this->byWorld[$world->getId()] ?? null;
    }

    /** @return list<OpenIsland> */
    public function getAll() : array{
        return array_values($this->open);
    }

    /**
     * Opens the island of the owner, creating it on the first time. Opening an island that is open or opening
     * returns the same one.
     *
     * @return Generator<mixed, mixed, mixed, OpenIsland>
     * @throws Throwable when the island cannot be loaded or its world cannot be created
     */
    public function open(string $owner) : Generator{
        if(isset($this->open[$owner])){
            return $this->open[$owner];
        }
        if(isset($this->opening[$owner])){
            /** @var OpenIsland $opened */
            $opened = yield from Await::promise(function(Closure $resolve, Closure $reject) use ($owner) : void{
                $this->opening[$owner][] = [$resolve, $reject];
            });
            return $opened;
        }

        $this->opening[$owner] = [];
        try{
            $island = yield from $this->repository->load($owner);
            $created = $island === null;
            $island ??= yield from $this->repository->create($owner);
            ($this->preparer)($island, $created);
            $opened = new OpenIsland($island, $this->worlds->create());
        }catch(Throwable $e){
            foreach($this->takeWaiters($owner) as [, $reject]){
                $reject($e);
            }
            throw $e;
        }
        $this->open[$owner] = $opened;
        $this->byWorld[$opened->world->getId()] = $opened;
        foreach($this->takeWaiters($owner) as [$resolve]){
            $resolve($opened);
        }
        return $opened;
    }

    /**
     * Removes and returns the callers waiting for the island of the owner. A method of its own, because the waiters
     * are added while open() is suspended, which static analysis cannot see.
     *
     * @return list<array{Closure(OpenIsland) : void, Closure(Throwable) : void}>
     */
    private function takeWaiters(string $owner) : array{
        $waiters = $this->opening[$owner] ?? [];
        unset($this->opening[$owner]);
        return $waiters;
    }

    /**
     * Saves the island and closes it. The players on it are moved to the spawn of the default world first.
     *
     * @return Generator<mixed, mixed, mixed, void>
     */
    public function close(string $owner) : Generator{
        $opened = $this->forget($owner);
        if($opened === null){
            return;
        }
        $this->evacuate($opened->world);
        try{
            yield from $this->repository->save([$opened->island]);
        }finally{
            $this->worlds->close($opened->world);
        }
    }

    /**
     * The world of an island is being closed by someone else (PhaseWorld's command, its disabling): save the island
     * and forget it. The world is not touched.
     *
     * @return Generator<mixed, mixed, mixed, void>
     */
    public function onWorldClosing(World $world) : Generator{
        $opened = $this->getByWorld($world);
        if($opened === null){
            return;
        }
        $this->forget($opened->island->getOwner());
        $this->evacuate($world);
        yield from $this->repository->save([$opened->island]);
    }

    /**
     * Saves every open island that changed since its last save, in one transaction.
     *
     * @return Generator<mixed, mixed, mixed, int> the number of saved islands
     */
    public function saveDirty() : Generator{
        $dirty = [];
        foreach($this->open as $opened){
            if($opened->island->isDirty()){
                $dirty[] = $opened->island;
            }
        }
        yield from $this->repository->save($dirty);
        return count($dirty);
    }

    /**
     * Saves one island now, after an important change such as a rebirth.
     *
     * @return Generator<mixed, mixed, mixed, void>
     */
    public function save(OpenIsland $opened) : Generator{
        yield from $this->repository->save([$opened->island]);
    }

    /**
     * Saves every open island in one transaction, for the shutdown. The worlds are left to PhaseWorld.
     *
     * @return Generator<mixed, mixed, mixed, void>
     */
    public function saveAll() : Generator{
        $islands = [];
        foreach($this->open as $opened){
            $islands[] = $opened->island;
        }
        yield from $this->repository->save($islands);
    }

    private function forget(string $owner) : ?OpenIsland{
        $opened = $this->open[$owner] ?? null;
        if($opened !== null){
            unset($this->open[$owner], $this->byWorld[$opened->world->getId()]);
        }
        return $opened;
    }

    private function evacuate(World $world) : void{
        $default = $this->server->getWorldManager()->getDefaultWorld();
        if($default === null || $default === $world){
            return;
        }
        $spawn = $default->getSafeSpawn();
        foreach($world->getPlayers() as $player){
            if($player instanceof Player && $player->isConnected()){
                $player->teleport($spawn);
            }
        }
    }
}
