<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\hud;

use pocketmine\network\mcpe\protocol\RemoveObjectivePacket;
use pocketmine\network\mcpe\protocol\SetDisplayObjectivePacket;
use pocketmine\network\mcpe\protocol\SetScorePacket;
use pocketmine\network\mcpe\protocol\types\ScorePacketEntry;
use pocketmine\network\mcpe\protocol\types\ScorePacketEntryAction;
use pocketmine\player\Player;

use function count;

/**
 * The scoreboard on the right side of the screen, as a list of lines. Only the lines that changed are sent again. The
 * pack of the plugin hides the score numbers (resources/pack/ui/scoreboards.json).
 */
final class Sidebar{
    private const string OBJECTIVE = "minecoon_hud";

    private string $title = "";
    /** A line that starts with this is a chip at the top of the screen, not a line of the goal box (scoreboards.json) */
    public const string CHIP = "§d§1";

    /** @var list<string> lines as the client has them */
    private array $lines = [];
    private bool $shown = false;

    public function __construct(private readonly Player $player){}

    /**
     * Shows the title and the lines. Lines that are the same text are made different with color codes: the client
     * shows one line per text.
     *
     * @param list<string> $lines
     */
    public function show(string $title, array $lines) : void{
        $session = $this->player->getNetworkSession();
        if(!$this->shown || $title !== $this->title){
            if($this->shown){
                $session->sendDataPacket(RemoveObjectivePacket::create(self::OBJECTIVE));
            }
            $session->sendDataPacket(SetDisplayObjectivePacket::create(
                SetDisplayObjectivePacket::DISPLAY_SLOT_SIDEBAR,
                self::OBJECTIVE,
                $title,
                "dummy",
                SetDisplayObjectivePacket::SORT_ORDER_ASCENDING
            ));
            $this->title = $title;
            $this->lines = [];
            $this->shown = true;
        }
        $lines = self::unique($lines);
        $changed = [];
        $removed = [];
        foreach($lines as $i => $line){
            if(($this->lines[$i] ?? null) !== $line){
                if(isset($this->lines[$i])){
                    $removed[] = self::entry($i, $this->lines[$i], ScorePacketEntryAction::REMOVE);
                }
                $changed[] = self::entry($i, $line, ScorePacketEntryAction::CHANGE_FAKE_PLAYER);
            }
        }
        for($i = count($lines), $n = count($this->lines); $i < $n; ++$i){
            $removed[] = self::entry($i, $this->lines[$i], ScorePacketEntryAction::REMOVE);
        }
        if($removed !== []){
            $session->sendDataPacket(SetScorePacket::create($removed));
        }
        if($changed !== []){
            $session->sendDataPacket(SetScorePacket::create($changed));
        }
        $this->lines = $lines;
    }

    public function hide() : void{
        if($this->shown){
            $this->player->getNetworkSession()->sendDataPacket(RemoveObjectivePacket::create(self::OBJECTIVE));
            $this->shown = false;
            $this->lines = [];
        }
    }

    /**
     * @param list<string> $lines
     * @return list<string>
     */
    public static function unique(array $lines) : array{
        $seen = [];
        foreach($lines as $i => $line){
            while(isset($seen[$line])){
                $line .= "§r";
            }
            $seen[$line] = true;
            $lines[$i] = $line;
        }
        return $lines;
    }

    private static function entry(int $line, string $text, ScorePacketEntryAction $action) : ScorePacketEntry{
        $entry = new ScorePacketEntry();
        $entry->action = $action;
        $entry->scoreboardId = $line + 1;
        $entry->objectiveName = self::OBJECTIVE;
        $entry->score = $line;
        $entry->actorUniqueId = null;
        $entry->customName = $text === "" ? " " : $text;
        return $entry;
    }
}
