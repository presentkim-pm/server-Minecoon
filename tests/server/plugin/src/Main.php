<?php

/**
 * Runs Minecoon's island cycle on a real server and writes the result to result.json in its data folder, then stops
 * the server. Built and started by tests/server/run.sh; it is never shipped.
 *
 * Await-generator is used from Minecoon's phar, where the builder shaded it to kim\present\minecoon\libs\SOFe\...
 */

declare(strict_types=1);

namespace minecoontest;

use Closure;
use Generator;
use kim\present\minecoon\libs\SOFe\AwaitGenerator\Await;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\IslandMember;
use kim\present\minecoon\island\IslandRole;
use kim\present\minecoon\island\RankingKind;
use kim\present\minecoon\Main as Minecoon;
use kim\present\minecoon\tutorial\TutorialStep;
use kim\present\minecoon\world\IslandGenerator;
use pocketmine\block\VanillaBlocks;
use pocketmine\console\ConsoleCommandSender;
use pocketmine\event\HandlerListManager;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\SetTimePacket;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskHandler;
use pocketmine\world\World;
use ReflectionClass;
use Throwable;

use function in_array;

final class Main extends PluginBase{
    private const string OWNER = "00000000-0000-4000-8000-00000000c0de";
    private const string MEMBER = "00000000-0000-4000-8000-00000000beef";
    /** uuid of plugins/Minecoon/resources/pack/manifest.json */
    private const string PACK_UUID = "2b80c551-9141-4a2e-bd72-d99893a0d68f";

    /** @var array<string, bool|string> */
    private array $checks = [];
    private ?TaskHandler $waiting = null;

    protected function onEnable() : void{
        $this->waiting = $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            $minecoon = $this->getServer()->getPluginManager()->getPlugin("Minecoon");
            if(!$minecoon instanceof Minecoon || !$minecoon->isEnabled()){
                $this->finish(["minecoon enabled" => false]);
                return;
            }
            if(!$minecoon->isReady()){
                return;
            }
            $this->waiting?->cancel();
            Await::f2c(function() use ($minecoon) : Generator{
                try{
                    yield from $this->run($minecoon);
                }catch(Throwable $e){
                    $this->checks["exception"] = $e::class . ": " . $e->getMessage();
                    $this->getLogger()->logException($e);
                }
                $this->finish($this->checks);
            });
        }), 10);
    }

    private function run(Minecoon $minecoon) : Generator{
        $this->checkCommands();
        $this->checkJoinPacket();
        $this->checkLobby();
        $islands = $minecoon->getIslands();

        $opened = yield from $islands->open(self::OWNER);
        $packs = $this->getServer()->getResourcePackManager();
        $this->checks["pack: registered"] = $packs->getPackById(self::PACK_UUID) !== null;
        $this->checks["pack: required"] = $packs->resourcePacksRequired();
        $this->checks["open: world is a PhaseWorld instance"] = str_starts_with($opened->world->getFolderName(), ".phase_instance/");
        $this->checks["open: same island twice"] = (yield from $islands->open(self::OWNER)) === $opened;

        yield from $this->populate($opened->world, -1, -1);
        yield from $this->populate($opened->world, 0, 0);
        $surface = IslandGenerator::SURFACE_Y;
        $this->checks["generator: grass at the spawn"] = $opened->world->getBlockAt(0, $surface, 0)->hasSameTypeId(VanillaBlocks::GRASS());
        $this->checks["generator: oak log of the tree"] = $opened->world->getBlockAt(-5, $surface + 1, -5)->hasSameTypeId(VanillaBlocks::OAK_LOG());
        $this->checks["generator: coal ore of the mine"] = $opened->world->getBlockAt(3, $surface, 3)->hasSameTypeId(VanillaBlocks::COAL_ORE());
        $this->checks["generator: void outside"] = $opened->world->getBlockAt(20, $surface, 20)->hasSameTypeId(VanillaBlocks::AIR());

        $island = $opened->island;
        $this->checks["tutorial: a new island starts it"] = $island->getTutorial() === 0;
        $this->checks["tutorial: island made"] = $minecoon->getTutorial()->reach($island, TutorialStep::CREATED, null);
        $this->checks["production: starting lumber yard"] = $island->getFacility("oak_lumber")->count === 1;
        yield from $this->sleep(50); // 2.5 s: two or three production ticks
        $logs = $island->get(Currencies::resource("oak_log"));
        $this->checks["production: logs were made"] = $logs->greaterThan(0);
        $earned = $minecoon->getProduction()->sellAll($island);
        $this->checks["production: sold for coins"] = !$earned->isZero() && $island->get(Currencies::COIN)->equals($earned);
        $island->spend(Currencies::COIN, $island->get(Currencies::COIN)); // back to 0 for the save check below

        $this->checks["nodes: starts with the root"] = $island->getNodeLevel("clearing") === 1;
        $island->add(Currencies::COIN, $minecoon->getNodeTree()->getNextCost($island, $minecoon->getNodeTree()->get("mining") ?? throw new \RuntimeException("no mining node")));
        $this->checks["nodes: mining bought"] = $minecoon->getNodeTree()->buy($island, "mining")->name === "BOUGHT";
        $this->checks["nodes: coins spent"] = $island->get(Currencies::COIN)->isZero();

        $island->add(Currencies::COIN, 42);
        $id = $opened->island->getId();
        yield from $islands->close(self::OWNER);
        $this->checks["close: forgotten"] = $islands->get(self::OWNER) === null;
        $this->checks["close: world closed"] = !$opened->world->isLoaded();

        $again = yield from $islands->open(self::OWNER);
        $this->checks["reopen: same island id"] = $again->island->getId() === $id;
        $this->checks["reopen: coins were saved"] = $again->island->get(Currencies::COIN)->equals(42);
        $this->checks["reopen: nodes were saved"] = $again->island->getNodeLevel("mining") === 1;
        $this->checks["reopen: facilities were saved"] = $again->island->getFacility("oak_lumber")->count === 1;
        $this->checks["reopen: new world"] = $again->world !== $opened->world;
        $this->checks["reopen: tutorial was saved"] = $again->island->getTutorial() === TutorialStep::CREATED->value;

        $again->island->setPublic(true);
        $again->island->setMember(new IslandMember(self::MEMBER, "Member", IslandRole::MANAGER, 1));

        $prestige = $minecoon->getPrestige();
        $again->island->add(Currencies::EARNED, $prestige->getConfig()->requirement * 4);
        $seeds = $prestige->rebirth($again->island);
        $this->checks["rebirth: seeds given"] = $seeds !== null && $seeds->equals(2);
        $this->checks["rebirth: run started over"] = $again->island->getNodeLevel("mining") === 0
            && $again->island->get(Currencies::COIN)->isZero();
        yield from $islands->save($again);
        yield from $islands->close(self::OWNER);
        $third = yield from $islands->open(self::OWNER);
        $this->checks["rebirth: saved"] = $third->island->getPrestige() === 1
            && $third->island->get(Currencies::SEED)->equals(2)
            && $third->island->getNodeLevel("mining") === 0;
        $this->checks["members: saved"] = $third->island->isPublic()
            && $third->island->getRole(self::MEMBER) === IslandRole::MANAGER;
        yield from $islands->close(self::OWNER);

        $top = yield from $minecoon->getIslandRepository()->top(RankingKind::PRESTIGE, 5);
        $this->checks["ranking: island listed"] = count($top) === 1 && $top[0]->owner === self::OWNER && $top[0]->prestige === 1;
    }

    /**
     * A packet sent to one player: DataPacketSendEvent keeps the key of the session list, which is rarely 0. libcommand
     * 3.2.0 read the target at 0 and crashed every join on the AvailableCommandsPacket. Minecoon's listeners must handle
     * a target at any key, and so must PhaseWorld's (3.0.2 bundles libcommand 3.2.1).
     */
    private function checkJoinPacket() : void{
        $session = (new ReflectionClass(NetworkSession::class))->newInstanceWithoutConstructor();
        $event = new DataPacketSendEvent([7 => $session], [SetTimePacket::create(0)]);
        $called = 0;
        $failure = null;
        foreach(HandlerListManager::global()->getListFor(DataPacketSendEvent::class)->getListenerList() as $listener){
            if(!in_array($listener->getPlugin()->getName(), ["Minecoon", "PhaseWorld"], true)){
                continue; // the plugins of the server pack, each with its own copy of libcommand
            }
            try{
                $listener->callEvent($event);
                ++$called;
            }catch(Throwable $e){
                $failure = $e::class . ": " . $e->getMessage();
            }
        }
        $this->checks["join: packet to a player at key 7"] = $failure ?? ($called >= 2);
    }

    /** The Lobby plugin made the default world with its generator (level-type=lobby) and moved its spawn to the platform */
    private function checkLobby() : void{
        $server = $this->getServer();
        $lobby = $server->getPluginManager()->getPlugin("Lobby");
        $this->checks["lobby: enabled"] = $lobby !== null && $lobby->isEnabled();
        $world = $server->getWorldManager()->getDefaultWorld();
        if($world === null){
            $this->checks["lobby: default world"] = false;
            return;
        }
        $this->checks["lobby: generator"] = $world->getProvider()->getWorldData()->getGenerator() === "lobby";
        $spawn = $world->getSpawnLocation();
        $this->checks["lobby: spawn on the platform"] = abs($spawn->x) < 2 && abs($spawn->z) < 2 && (int) $spawn->y === 65;
        $world->loadChunk(0, 0);
        $menu = $lobby instanceof \kim\present\lobby\Main ? $lobby->getMenuItem() : null;
        $this->checks["lobby: menu item"] = $menu !== null
            && \kim\present\lobby\menu\MenuItem::isMenuItem(\kim\present\lobby\menu\MenuItem::makeItem("compass", "Menu"))
            && !\kim\present\lobby\menu\MenuItem::isMenuItem(VanillaBlocks::GOLD()->asItem());
        $identifiers = \pocketmine\network\mcpe\cache\StaticPacketCache::getInstance()->getAvailableActorIdentifiers()->identifiers->getRoot();
        $menuActor = false;
        if($identifiers instanceof \pocketmine\nbt\tag\CompoundTag){
            foreach($identifiers->getListTag("idlist")?->getValue() ?? [] as $tag){
                if($tag instanceof \pocketmine\nbt\tag\CompoundTag && $tag->getString("id", "") === \kim\present\lobby\menu\ChestMenu::ACTOR_ID){
                    $menuActor = true;
                }
            }
        }
        $this->checks["lobby: menu window entity is known to clients"] = $menuActor;
        $this->checks["lobby: platform"] = $world->getBlockAt(0, 64, 0)->hasSameTypeId(VanillaBlocks::GOLD())
            && $world->getBlockAt(5, 64, 0)->hasSameTypeId(VanillaBlocks::QUARTZ());
    }

    /**
     * The overload of /island that runs for some arguments: the first one that fits, like BaseCommand::execute(). The
     * constraint of the command (players only) is not tested, so the console can check them. libcommand is shaded in
     * Minecoon's phar, so its classes are not named here.
     */
    private function checkCommands() : void{
        $server = $this->getServer();
        $command = $server->getCommandMap()->getCommand("island");
        if($command === null || !method_exists($command, "getOverloads")){
            $this->checks["command: /island registered"] = false;
            return;
        }
        $console = new ConsoleCommandSender($server, $server->getLanguage());
        $matching = static function(array $args) use ($command, $console) : ?string{
            foreach($command->getOverloads() as $overload){
                if(is_array($overload->parse($console, $args, true))){
                    return method_exists($overload, "testName") ? $overload->getName() : "";
                }
            }
            return null;
        };
        $this->checks["command: /island goes to the island"] = $matching([]) === "";
        // the last four are the commands of the lobby menu
        $korean = ["노드" => "nodes", "순위" => "ranking", "목록" => "list", "도움말" => "help"];
        foreach([["nodes"], ["sell"], ["go"], ["help"], ["노드"], ["invite", "Steve"], ["순위"], ["목록"], ["도움말"]] as $args){
            $expected = $korean[$args[0]] ?? $args[0];
            $this->checks["command: /island " . implode(" ", $args)] = $matching($args) === $expected;
        }
    }

    /** @return Generator<mixed, mixed, mixed, void> */
    private function sleep(int $ticks) : Generator{
        yield from Await::promise(function(Closure $resolve) use ($ticks) : void{
            $this->getScheduler()->scheduleDelayedTask(new ClosureTask(static fn() => $resolve()), $ticks);
        });
    }

    /** @return Generator<mixed, mixed, mixed, void> */
    private function populate(World $world, int $chunkX, int $chunkZ) : Generator{
        yield from Await::promise(static function(Closure $resolve, Closure $reject) use ($world, $chunkX, $chunkZ) : void{
            $world->requestChunkPopulation($chunkX, $chunkZ, null)->onCompletion(
                static fn() => $resolve(),
                static fn() => $reject(new \RuntimeException("Chunk $chunkX $chunkZ was not populated"))
            );
        });
    }

    /** @param array<string, bool|string> $checks */
    private function finish(array $checks) : void{
        @mkdir($this->getDataFolder());
        file_put_contents($this->getDataFolder() . "result.json", json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->getServer()->shutdown();
    }
}
