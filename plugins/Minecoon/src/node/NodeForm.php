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
use kim\present\minecoon\tutorial\TutorialStep;
use pocketmine\form\FormValidationException;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

use function array_values;
use function is_bool;
use function is_int;

/**
 * The upgrade tree as forms: a list of the nodes, and a page per node to buy it. The resource pack of the plugin
 * (resources/pack) shows the list as a grid of nodes, found by the marker at the start of its title; without the pack
 * it is a plain list.
 */
final readonly class NodeForm{
    /**
     * Start of the title of the list, which the resource pack looks for (ui/server_form.json). Format codes only, so
     * it is not seen without the pack either.
     */
    public const string TREE_MARKER = "§m§c§t§r";

    public function __construct(
        private Main $plugin,
        private NodeTree $tree
    ){}

    /**
     * @param bool $permanent true for the seed tree, false for the tree of nodes.yml
     *
     * @return Generator<mixed, mixed, mixed, void>
     */
    public function open(Player $player, OpenIsland $opened, bool $permanent = false) : Generator{
        $island = $opened->island;
        $form = $permanent ? "seed.form" : "node.form";
        try{
            while($player->isConnected() && self::isOpen($opened)){
                $nodes = array_values($this->tree->getConfig()->filter($permanent));
                $list = SimpleForm::create(
                    self::TREE_MARKER . $this->plugin->translate("$form.title", [], $player),
                    $this->plugin->translate("$form.content", [
                        $island->get($permanent ? Currencies::SEED : Currencies::COIN)->floor()->format()
                    ], $player)
                );
                foreach($nodes as $node){
                    $list->addButton($this->plugin->nodeName($node->id, $player) . "\n" . self::color($this->tree->getState($island, $node)) . $this->status($opened, $node, $player));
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
        if(!$island->getRole($player->getUniqueId()->toString())->canManage()){
            return $this->plugin->translate("island.noPermission", [], $player);
        }
        $name = $this->plugin->nodeName($node->id, $player);
        $cost = $this->tree->getNextCost($island, $node)->format();
        $result = $this->tree->buy($island, $node->id);
        if($result === NodeBuyResult::BOUGHT){
            $this->plugin->getTutorial()->reach($island, TutorialStep::NODE, $player);
        }
        return match($result){
            NodeBuyResult::BOUGHT => $this->plugin->translate(self::key("node.buy.done", $node), [
                $name,
                (string) $island->getNodeLevel($node->id),
                $island->get($node->currency())->format()
            ], $player),
            NodeBuyResult::UNKNOWN => $this->plugin->translate("node.buy.unknown", [$node->id], $player),
            NodeBuyResult::MAXED => $this->plugin->translate("node.buy.maxed", [$name], $player),
            NodeBuyResult::NOT_CONNECTED => $this->plugin->translate("node.buy.notConnected", [$name], $player),
            NodeBuyResult::GATED => $this->plugin->translate("node.buy.gated", [
                $name,
                BigNumber::of($node->gate)->format(),
                $island->get(Currencies::EARNED)->format()
            ], $player),
            NodeBuyResult::NOT_ENOUGH => $this->plugin->translate(self::key("node.buy.notEnough", $node), [$name, $cost], $player)
        };
    }

    /** The key of a message that names the currency, with ".seed" for a node of the seed tree */
    private static function key(string $key, NodeDefinition $node) : string{
        return $node->permanent ? "$key.seed" : $key;
    }

    /** Format code of the status line of a node button */
    private static function color(NodeState $state) : string{
        return match($state){
            NodeState::MAXED => TextFormat::DARK_PURPLE, // green is lost on the green hover of the button
            NodeState::AVAILABLE => TextFormat::DARK_BLUE,
            NodeState::GATED => TextFormat::GOLD,
            NodeState::LOCKED => TextFormat::DARK_GRAY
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
            NodeState::AVAILABLE => $this->plugin->translate(self::key("node.state.available", $node), [
                (string) $island->getNodeLevel($node->id),
                (string) $node->maxLevel,
                $this->tree->getNextCost($island, $node)->format()
            ], $player)
        };
    }
}
