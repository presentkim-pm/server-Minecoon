<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\lobby\world;

use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;

/**
 * The parts of the lobby platform. Kept apart from the blocks so that the shape can be tested without the extensions of
 * the PocketMine PHP binary.
 */
enum FloorTile{
    /** The spawn, in the middle */
    case CENTER;
    case FLOOR;
    /** The edge of the platform */
    case RING;

    public function block() : Block{
        return match($this){
            self::CENTER => VanillaBlocks::GOLD(),
            self::FLOOR => VanillaBlocks::QUARTZ(),
            self::RING => VanillaBlocks::STONE_BRICKS()
        };
    }
}
