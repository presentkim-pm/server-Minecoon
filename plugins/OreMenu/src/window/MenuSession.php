<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\oremenu\window;

use kim\present\oremenu\page\Page;
use kim\present\oremenu\page\Tab;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;

use function ltrim;

/**
 * A menu window open for a player. Showing another tab or page writes the same window again: the client keeps it open
 * and redraws it, there is no reopening.
 */
final class MenuSession{
    /** Ticks between closing the window and running a command: a form sent while the window closes is not shown */
    private const int COMMAND_DELAY = 5;

    private bool $open = true;
    private ?string $tab = null;
    private Page $page;

    public function __construct(
        private readonly MenuWindow $window,
        private readonly Player $player,
        public readonly MenuInventory $inventory
    ){
        $this->page = new Page();
    }

    public function getPlayer() : Player{
        return $this->player;
    }

    public function isOpen() : bool{
        return $this->open && $this->player->isConnected();
    }

    /** Id of the tab shown, null for a page that belongs to no tab */
    public function getTab() : ?string{
        return $this->tab;
    }

    public function getPage() : Page{
        return $this->page;
    }

    /** Shows the page of the tab; a tab without a page runs its action instead */
    public function show(Tab $tab, string $banner = "") : void{
        if($tab->page === null){
            if($tab->action !== null){
                ($tab->action)($this);
            }
            return;
        }
        $this->tab = $tab->id;
        $page = ($tab->page)($this);
        if($this->tab === $tab->id){ // the page builder may have shown another page
            $this->showPage($banner === "" ? $page : $page->withBanner($banner), $tab->id);
        }
    }

    /** Shows the tab with the id, the first tab when there is none */
    public function showTab(string $id, string $banner = "") : void{
        $tab = $this->window->findTab($this->player, $id);
        if($tab !== null){
            $this->show($tab, $banner);
        }
    }

    /**
     * Shows a page. $tab is the tab drawn as chosen, the one of the page shown before when null (a page opened from a
     * button of that tab).
     */
    public function showPage(Page $page, ?string $tab = null) : void{
        if(!$this->isOpen()){
            return;
        }
        $this->tab = $tab ?? $this->tab;
        $this->page = $page;
        $this->window->draw($this);
    }

    /** Builds the page of the tab shown again, with the banner (the result of what the player did) */
    public function refresh(string $banner = "") : void{
        if($this->tab === null){
            $this->showPage($this->page->withBanner($banner));
        }else{
            $this->showTab($this->tab, $banner);
        }
    }

    public function close() : void{
        if($this->open){
            $this->open = false;
            if($this->player->getCurrentWindow() === $this->inventory){
                $this->player->removeCurrentWindow();
            }
        }
    }

    /** Closes the window and runs the command as the player, like typing it */
    public function runCommand(string $command) : void{
        $this->close();
        $player = $this->player;
        $this->window->getPlugin()->getScheduler()->scheduleDelayedTask(new ClosureTask(static function() use ($player, $command) : void{
            if($player->isConnected()){
                $player->getServer()->dispatchCommand($player, ltrim($command, "/"));
            }
        }), self::COMMAND_DELAY);
    }

    /**
     * Closes the window and runs the closure a moment later, when the client can show a form
     *
     * @param \Closure(Player) : void $then
     */
    public function closeThen(\Closure $then) : void{
        $this->close();
        $player = $this->player;
        $this->window->getPlugin()->getScheduler()->scheduleDelayedTask(new ClosureTask(static function() use ($player, $then) : void{
            if($player->isConnected()){
                $then($player);
            }
        }), self::COMMAND_DELAY);
    }

    /** @internal called by the window when the client closed it */
    public function markClosed() : void{
        $this->open = false;
    }
}
