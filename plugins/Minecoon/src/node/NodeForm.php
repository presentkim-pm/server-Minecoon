<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\node;

use Generator;
use kim\present\bignumber\BigNumber;
use kim\present\libasynform\ModalForm;
use kim\present\libasynform\SimpleForm;
use kim\present\minecoon\island\Currencies;
use kim\present\minecoon\island\OpenIsland;
use kim\present\minecoon\Main;
use pocketmine\form\FormValidationException;
use pocketmine\player\Player;

use function array_values;
use function is_bool;
use function is_int;

/**
 * The upgrade tree as basic forms: a list of the nodes, and a page per node to buy it. The resource pack screen of
 * the tree comes later and reads the same forms.
 */
final readonly class NodeForm{
    /** Title of the list, the id the resource pack will look for */
    public const string TREE_ID = "minecoon:tree";

    public function __construct(
        private Main $plugin,
        private NodeTree $tree
    ){}

    /** @return Generator<mixed, mixed, mixed, void> */
    public function open(Player $player, OpenIsland $opened) : Generator{
        $island = $opened->island;
        try{
            while($player->isConnected() && self::isOpen($opened)){
                $nodes = array_values($this->tree->getConfig()->nodes);
                $list = SimpleForm::create(
                    $this->plugin->translate("node.form.title", [self::TREE_ID], $player),
                    $this->plugin->translate("node.form.content", [$island->get(Currencies::COIN)->format()], $player)
                );
                foreach($nodes as $node){
                    $list->addButton($this->plugin->nodeName($node->id, $player) . "\n" . $this->status($opened, $node, $player));
                }
                $choice = yield from $list->send($player);
                $node = is_int($choice) ? ($nodes[$choice] ?? null) : null;
                if($node === null || !self::isOpen($opened)){
                    return;
                }

                $buy = yield from ModalForm::create(
                    $this->plugin->nodeName($node->id, $player),
                    $this->plugin->nodeDescription($node->id, $player) . "\n\n" . $this->status($opened, $node, $player),
                    $this->plugin->translate("node.form.buy", [], $player),
                    $this->plugin->translate("node.form.back", [], $player)
                )->send($player);
                if(!is_bool($buy)){
                    return; // closed
                }
                if($buy && self::isOpen($opened)){
                    $player->sendMessage($this->buy($opened, $node, $player));
                }
            }
        }catch(FormValidationException){
            // the player sent something that does not fit the form, or has another form open
        }
    }

    /**
     * Whether the island is still open: it can close while the player looks at a form.
     *
     * @phpstan-impure
     */
    private static function isOpen(OpenIsland $opened) : bool{
        return $opened->world->isLoaded();
    }

    public function buy(OpenIsland $opened, NodeDefinition $node, Player $player) : string{
        $island = $opened->island;
        $name = $this->plugin->nodeName($node->id, $player);
        $cost = $this->tree->getNextCost($island, $node)->format();
        return match($this->tree->buy($island, $node->id)){
            NodeBuyResult::BOUGHT => $this->plugin->translate("node.buy.done", [
                $name,
                (string) $island->getNodeLevel($node->id),
                $island->get(Currencies::COIN)->format()
            ], $player),
            NodeBuyResult::UNKNOWN => $this->plugin->translate("node.buy.unknown", [$node->id], $player),
            NodeBuyResult::MAXED => $this->plugin->translate("node.buy.maxed", [$name], $player),
            NodeBuyResult::NOT_CONNECTED => $this->plugin->translate("node.buy.notConnected", [$name], $player),
            NodeBuyResult::GATED => $this->plugin->translate("node.buy.gated", [
                $name,
                BigNumber::of($node->gate)->format(),
                $island->get(Currencies::EARNED)->format()
            ], $player),
            NodeBuyResult::NOT_ENOUGH => $this->plugin->translate("node.buy.notEnough", [$name, $cost], $player)
        };
    }

    private function status(OpenIsland $opened, NodeDefinition $node, Player $player) : string{
        $island = $opened->island;
        return match($this->tree->getState($island, $node)){
            NodeState::MAXED => $this->plugin->translate("node.state.maxed", [(string) $node->maxLevel], $player),
            NodeState::LOCKED => $this->plugin->translate("node.state.locked", [], $player),
            NodeState::GATED => $this->plugin->translate("node.state.gated", [
                $island->get(Currencies::EARNED)->format(),
                BigNumber::of($node->gate)->format()
            ], $player),
            NodeState::AVAILABLE => $this->plugin->translate("node.state.available", [
                (string) $island->getNodeLevel($node->id),
                (string) $node->maxLevel,
                $this->tree->getNextCost($island, $node)->format()
            ], $player)
        };
    }
}
