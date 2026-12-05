<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\menu;

use Closure;
use Generator;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\IslandMember;
use kim\present\minecoon\island\IslandRole;
use kim\present\minecoon\island\OpenIsland;
use kim\present\minecoon\island\RankEntry;
use kim\present\minecoon\Main;
use kim\present\oremenu\Main as OreMenu;
use kim\present\oremenu\page\Button;
use kim\present\oremenu\page\Page;
use kim\present\oremenu\page\Tab;
use kim\present\oremenu\window\MenuSession;
use pocketmine\player\Player;
use pocketmine\plugin\Plugin;
use SOFe\AwaitGenerator\Await;
use Throwable;

use function array_slice;
use function count;
use function implode;
use function str_replace;

/**
 * The tabs of Minecoon in the menu of the OreMenu plugin (a soft dependency): everything the command does, in the
 * window. Buttons that change the island show their result in the banner of the page, in the same window.
 */
final class GameMenu{
    /** Name of the menu plugin */
    public const string PLUGIN = "OreMenu";
    public const string TAB_ISLAND = "minecoon:island";
    public const string TAB_FACILITIES = "minecoon:facilities";
    public const string TAB_MEMBERS = "minecoon:members";
    public const string TAB_RANKING = "minecoon:ranking";
    public const string TAB_VISIT = "minecoon:visit";
    public const string TAB_HELP = "minecoon:help";
    /** Rows of a page with a "next page" row */
    private const int PAGE_ROWS = Page::MAX_ROWS - 1;

    private function __construct(
        private readonly Main $plugin,
        private readonly OreMenu $menu
    ){}

    /** Adds the tabs to the menu plugin, when it is OreMenu */
    public static function register(Main $plugin, Plugin $menu) : ?self{
        if(!$menu instanceof OreMenu){
            return null;
        }
        $game = new self($plugin, $menu);
        foreach($game->tabs() as $tab){
            $menu->addTab($tab);
        }
        return $game;
    }

    /** Opens the menu on the page of the facility (the facilities tab), or shows it when the menu is open */
    public function openFacility(Player $player, string $id) : void{
        $this->menu->open($player, self::TAB_FACILITIES);
        $session = $this->menu->getWindow()?->getSession($player);
        $session?->showPage($this->facilityPage($session, $id), self::TAB_FACILITIES);
    }

    /** One facility: what it makes, what the next one costs, and a button to buy it */
    private function facilityPage(MenuSession $session, string $id, string $banner = "") : Page{
        $player = $session->getPlayer();
        $opened = $this->island($player);
        $production = $this->plugin->getProduction();
        $facility = $production->getConfig()->facilities[$id] ?? null;
        if($opened === null || $facility === null){
            return $this->noIsland($player, $this->t("menu.facilities.heading", [], $player));
        }
        $island = $opened->island;
        $cost = $production->getNextCost($island, $facility)->format();
        return new Page(
            $this->t("menu.facility.heading", [$this->plugin->facilityName($id, $player)], $player),
            $this->t("menu.facility.body", [
                (string) $island->getFacility($id)->count,
                $production->getRate($island, $facility)->format(),
                $this->plugin->resourceName($facility->resource, $player),
                $island->get(Currencies::COIN)->floor()->format()
            ], $player),
            // rows, not the green button: the banner of the result is drawn where the green button is
            [
                new Button($this->t("menu.facility.buy", [$cost], $player), self::resourceIcon($facility->resource), function(MenuSession $s) use ($id) : void{
                    $result = $this->plugin->getIslandCommand()->buy($s->getPlayer(), $id);
                    $s->showPage($this->facilityPage($s, $id, $result), self::TAB_FACILITIES);
                }),
                new Button($this->t("menu.facility.all", [], $player), "arrow", fn(MenuSession $s) => $s->showPage($this->facilitiesPage($s, 0), self::TAB_FACILITIES))
            ],
            null,
            $banner
        );
    }

    /** @return list<Tab> */
    private function tabs() : array{
        $island = $this->text("menu.section.island");
        $others = $this->text("menu.section.others");
        return [
            new Tab(self::TAB_ISLAND, $this->text("menu.island"), "grass", $island, 10, page: $this->islandPage(...)),
            new Tab(self::TAB_FACILITIES, $this->text("menu.facilities"), "oak_log", $island, 20, page: fn(MenuSession $s) : Page => $this->facilitiesPage($s, 0)),
            new Tab(self::TAB_MEMBERS, $this->text("menu.members"), "name_tag", $island, 30, page: fn(MenuSession $s) : Page => $this->membersPage($s)),
            new Tab(self::TAB_RANKING, $this->text("menu.ranking"), "gold_ingot", $others, 40, page: $this->rankingPage(...)),
            new Tab(self::TAB_VISIT, $this->text("menu.visit"), "map", $others, 50, page: $this->visitPage(...)),
            new Tab(self::TAB_HELP, $this->text("menu.help"), "book", $this->text("menu.section.help"), 60, page: fn(MenuSession $s) : Page => new Page(
                $this->t("menu.help.heading", [], $s->getPlayer()),
                $this->t("menu.help.body", [], $s->getPlayer())
            ))
        ];
    }

    /** @return Closure(Player) : string */
    private function text(string $key) : Closure{
        return fn(Player $player) : string => $this->t($key, [], $player);
    }

    /**
     * A message of the locale; "\n" in it is a line break
     *
     * @param list<string> $params
     */
    private function t(string $key, array $params, Player $player) : string{
        return str_replace("\\n", "\n", $this->plugin->translate($key, $params, $player));
    }

    /** The island the player is on, or their own open island */
    private function island(Player $player) : ?OpenIsland{
        return $this->plugin->getIslandCommand()->getIsland($player);
    }

    private function goButton(Player $player) : Button{
        $command = $this->plugin->getIslandCommand();
        return new Button($this->t("menu.island.go", [], $player), "grass", static fn(MenuSession $s) => $s->closeThen($command->go(...)));
    }

    /** A page that asks the player to go to their island first */
    private function noIsland(Player $player, string $heading) : Page{
        return new Page($heading, $this->t("menu.noIsland", [], $player), [], $this->goButton($player));
    }

    private function islandPage(MenuSession $session) : Page{
        $player = $session->getPlayer();
        $command = $this->plugin->getIslandCommand();
        $opened = $this->island($player);
        if($opened === null){
            return new Page(
                $this->t("menu.island.none", [$player->getName()], $player),
                $this->t("menu.island.none.body", [], $player),
                [],
                $this->goButton($player)
            );
        }
        $island = $opened->island;
        $me = $player->getUniqueId()->toString();
        $role = $island->getRole($me);
        $goal = $this->plugin->getGoal($island);
        $body = [
            $this->t("menu.island.status", [$island->get(Currencies::COIN)->floor()->format(), (string) $island->getPrestige(), $island->get(Currencies::SEED)->format()], $player),
            $this->t("menu.island.goal", [$this->plugin->goalText($goal, $player)], $player)
        ];
        $progress = $this->plugin->goalProgress($goal, $player);
        if($progress !== ""){
            $body[] = $progress;
        }

        $rows = [];
        if($role->canPlay()){
            $rows[] = new Button($this->t("menu.island.sell", [], $player), "emerald", static fn(MenuSession $s) => $s->refresh($command->sell($s->getPlayer())));
        }
        $rows[] = new Button($this->t("menu.island.nodes", [], $player), "oak_sapling", static fn(MenuSession $s) => $s->closeThen(static fn(Player $p) => $command->openTree($p, false)));
        if($island->getPrestige() > 0 || !$island->get(Currencies::SEED)->isZero()){
            $rows[] = new Button($this->t("menu.island.seeds", [], $player), "wheat_seeds", static fn(MenuSession $s) => $s->closeThen(static fn(Player $p) => $command->openTree($p, true)));
        }
        if($island->getOwner() === $me && $this->plugin->getPrestige()->canRebirth($island)){
            $rows[] = new Button($this->t("menu.island.rebirth", [], $player), "nether_star", static fn(MenuSession $s) => $s->closeThen($command->rebirth(...)));
        }
        if($player->getWorld() !== $opened->world){
            $rows[] = $this->goButton($player);
        }else{
            $rows[] = new Button($this->t("menu.island.leave", [], $player), "oak_door", static fn(MenuSession $s) => $s->closeThen($command->leave(...)));
        }
        return new Page(
            $island->getOwner() === $me
                ? $this->t("menu.island.heading.own", [], $player)
                : $this->t("menu.island.heading.other", [$command->ownerName($island)], $player),
            implode("\n", $body),
            $rows
        );
    }

    private function facilitiesPage(MenuSession $session, int $offset, string $banner = "") : Page{
        $player = $session->getPlayer();
        $opened = $this->island($player);
        if($opened === null){
            return $this->noIsland($player, $this->t("menu.facilities.heading", [], $player));
        }
        $island = $opened->island;
        $production = $this->plugin->getProduction();
        $command = $this->plugin->getIslandCommand();
        $unlocked = [];
        $locked = 0;
        foreach($production->getConfig()->facilities as $facility){
            if($production->isUnlocked($island, $facility)){
                $unlocked[] = $facility;
            }else{
                ++$locked;
            }
        }
        $paged = count($unlocked) > Page::MAX_ROWS;
        $shown = $paged ? array_slice($unlocked, $offset, self::PAGE_ROWS) : $unlocked;
        $rows = [];
        foreach($shown as $facility){
            $id = $facility->id;
            $rows[] = new Button($this->t("menu.facilities.entry", [
                $this->plugin->facilityName($id, $player),
                (string) $island->getFacility($id)->count,
                $production->getRate($island, $facility)->format(),
                $production->getNextCost($island, $facility)->format()
            ], $player), self::resourceIcon($facility->resource), function(MenuSession $s) use ($id, $offset, $command) : void{
                $s->showPage($this->facilitiesPage($s, $offset, $command->buy($s->getPlayer(), $id)), self::TAB_FACILITIES);
            });
        }
        if($paged){
            $next = $offset + self::PAGE_ROWS < count($unlocked) ? $offset + self::PAGE_ROWS : 0;
            $rows[] = new Button($this->t("menu.facilities.next", [], $player), "arrow", fn(MenuSession $s) => $s->showPage($this->facilitiesPage($s, $next), self::TAB_FACILITIES));
        }
        return new Page(
            $this->t("menu.facilities.heading", [], $player),
            $this->t("menu.facilities.body", [$island->get(Currencies::COIN)->floor()->format(), (string) $locked], $player),
            $rows,
            null,
            $banner
        );
    }

    /** The item that shows the resource of a facility */
    private static function resourceIcon(string $resource) : string{
        return match($resource){
            "copper" => "copper_ingot",
            "iron" => "iron_ingot",
            "gold" => "gold_ingot",
            default => $resource
        };
    }

    private function membersPage(MenuSession $session, string $banner = "") : Page{
        $player = $session->getPlayer();
        $opened = $this->island($player);
        if($opened === null){
            return $this->noIsland($player, $this->t("menu.members.heading", [], $player));
        }
        $island = $opened->island;
        $command = $this->plugin->getIslandCommand();
        $role = $island->getRole($player->getUniqueId()->toString());
        $body = [$this->t("menu.members.body", [
            $command->ownerName($island),
            $this->t($island->isPublic() ? "island.public.on" : "island.public.off", [], $player)
        ], $player)];
        $members = $island->getMembers();
        if($members === []){
            $body[] = $this->t("menu.members.empty", [], $player);
        }

        $rows = [];
        if($role === IslandRole::OWNER){
            $rows[] = new Button(
                $this->t($island->isPublic() ? "menu.members.public.on" : "menu.members.public.off", [], $player),
                "ender_eye",
                fn(MenuSession $s) => $s->showPage($this->membersPage($s, $command->togglePublic($s->getPlayer())), self::TAB_MEMBERS)
            );
        }
        if($role->canManage()){
            $rows[] = new Button($this->t("menu.members.invite", [], $player), "name_tag", fn(MenuSession $s) => $s->showPage($this->invitePage($s), self::TAB_MEMBERS));
        }
        foreach($members as $member){
            $text = $this->t("menu.members.entry", [$member->name, $command->roleName($member->role, $player)], $player);
            if($role->canManage() && count($rows) < Page::MAX_ROWS){
                $rows[] = new Button($text, "player_head", fn(MenuSession $s) => $s->showPage($this->memberPage($s, $member), self::TAB_MEMBERS));
            }elseif(!$role->canManage()){
                $body[] = $text;
            }
        }
        return new Page($this->t("menu.members.heading", [], $player), implode("\n", $body), $rows, null, $banner);
    }

    private function invitePage(MenuSession $session) : Page{
        $player = $session->getPlayer();
        $opened = $this->island($player);
        if($opened === null){
            return $this->membersPage($session);
        }
        $command = $this->plugin->getIslandCommand();
        $rows = [];
        foreach($this->plugin->getServer()->getOnlinePlayers() as $online){
            if(count($rows) >= self::PAGE_ROWS){
                break;
            }
            if($online === $player || $opened->island->getRole($online->getUniqueId()->toString()) !== IslandRole::VISITOR){
                continue;
            }
            $name = $online->getName();
            $rows[] = new Button($name, "player_head", fn(MenuSession $s) => $s->showPage($this->membersPage($s, $command->invite($s->getPlayer(), $name)), self::TAB_MEMBERS));
        }
        $body = $this->t($rows === [] ? "menu.members.invite.none" : "menu.members.invite.body", [], $player);
        $rows[] = $this->backButton($player);
        return new Page($this->t("menu.members.invite.heading", [], $player), $body, $rows);
    }

    private function memberPage(MenuSession $session, IslandMember $member) : Page{
        $player = $session->getPlayer();
        $command = $this->plugin->getIslandCommand();
        $opened = $this->island($player);
        $role = $opened?->island->getRole($player->getUniqueId()->toString()) ?? IslandRole::VISITOR;
        $name = $member->name;
        $rows = [];
        $result = fn(string $banner) : Closure => fn(MenuSession $s) => $s->showPage($this->membersPage($s, $banner), self::TAB_MEMBERS);
        if($role === IslandRole::OWNER){
            $rows[] = $member->role === IslandRole::MANAGER
                ? new Button($this->t("menu.members.demote", [], $player), "iron_ingot", fn(MenuSession $s) => $result($command->setRole($s->getPlayer(), $name, IslandRole::MEMBER))($s))
                : new Button($this->t("menu.members.promote", [], $player), "gold_ingot", fn(MenuSession $s) => $result($command->setRole($s->getPlayer(), $name, IslandRole::MANAGER))($s));
        }
        if($role === IslandRole::OWNER || ($role->canManage() && $member->role === IslandRole::MEMBER)){
            $rows[] = new Button($this->t("menu.members.kick", [], $player), "barrier", fn(MenuSession $s) => $result($command->kick($s->getPlayer(), $name))($s));
        }
        $rows[] = $this->backButton($player);
        return new Page(
            $this->t("menu.members.manage.heading", [$name], $player),
            $this->t("menu.members.manage.body", [$command->roleName($member->role, $player)], $player),
            $rows
        );
    }

    private function backButton(Player $player) : Button{
        return new Button($this->t("menu.back", [], $player), "arrow", fn(MenuSession $s) => $s->showPage($this->membersPage($s), self::TAB_MEMBERS));
    }

    /** Shows "loading" and loads the ranking; the page is shown when it is loaded, if the tab is still shown */
    private function rankingPage(MenuSession $session) : Page{
        $player = $session->getPlayer();
        $heading = $this->t("menu.ranking.heading", [], $player);
        $command = $this->plugin->getIslandCommand();
        Await::f2c(function() use ($session, $player, $heading, $command) : Generator{
            try{
                [$earned, $prestige] = yield from $command->ranking();
            }catch(Throwable $e){
                $this->plugin->getLogger()->logException($e);
                if($session->isOpen() && $session->getTab() === self::TAB_RANKING){
                    $session->showPage(new Page($heading, $this->t("ranking.failed", [], $player)));
                }
                return;
            }
            if(!$session->isOpen() || $session->getTab() !== self::TAB_RANKING){
                return;
            }
            $lines = [$this->t("menu.ranking.earned", [], $player)];
            foreach($earned as $rank => $entry){
                $lines[] = $this->entry($rank, $entry, $entry->getEarned()->floor()->format(), $player);
            }
            $lines[] = "";
            $lines[] = $this->t("menu.ranking.prestige", [], $player);
            foreach($prestige as $rank => $entry){
                $lines[] = $this->entry($rank, $entry, (string) $entry->prestige, $player);
            }
            $session->showPage(new Page($heading, implode("\n", $lines)));
        });
        return new Page($heading, $this->t("menu.ranking.loading", [], $player));
    }

    private function entry(int $rank, RankEntry $entry, string $score, Player $player) : string{
        return $this->t("ranking.entry", [(string) ($rank + 1), $this->plugin->getIslandCommand()->rankName($entry, $player), $score], $player);
    }

    private function visitPage(MenuSession $session) : Page{
        $player = $session->getPlayer();
        $me = $player->getUniqueId()->toString();
        $command = $this->plugin->getIslandCommand();
        $rows = [];
        foreach($this->plugin->getIslands()->getAll() as $opened){
            $island = $opened->island;
            if(count($rows) >= Page::MAX_ROWS || $island->getOwner() === $me){
                continue;
            }
            if(!$island->isPublic() && $island->getRole($me) === IslandRole::VISITOR){
                continue;
            }
            $owner = $command->ownerName($island);
            $rows[] = new Button(
                $this->t("menu.visit.entry", [$owner, (string) count($opened->world->getPlayers())], $player),
                "grass",
                static fn(MenuSession $s) => $s->closeThen(static fn(Player $p) => $command->visit($p, $owner))
            );
        }
        return new Page(
            $this->t("menu.visit.heading", [], $player),
            $this->t($rows === [] ? "menu.visit.none" : "menu.visit.body", [], $player),
            $rows
        );
    }
}
