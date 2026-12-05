<?php

declare(strict_types=1);

namespace kim\present\lobby\tests;

use kim\present\lobby\world\LobbyGenerator;
use PHPUnit\Framework\TestCase;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;

/**
 * The shape of the platform. Generating real chunks needs the extensions of the PocketMine PHP binary
 * (chunkutils2, encoding), so the generated world is checked by the server test (tests/server) instead.
 */
final class LobbyGeneratorTest extends TestCase{
    private static function assertBlock(Block $expected, ?Block $actual, string $message = "") : void{
        self::assertNotNull($actual, $message);
        self::assertTrue($actual->hasSameTypeId($expected), $message);
    }

    public function testPlatform() : void{
        $radius = LobbyGenerator::RADIUS;
        self::assertBlock(VanillaBlocks::GOLD(), LobbyGenerator::floorBlock(0, 0), "gold block in the middle");
        self::assertBlock(VanillaBlocks::QUARTZ(), LobbyGenerator::floorBlock(3, -4));
        self::assertBlock(VanillaBlocks::STONE_BRICKS(), LobbyGenerator::floorBlock($radius, 0), "ring at the edge");
        self::assertBlock(VanillaBlocks::STONE_BRICKS(), LobbyGenerator::floorBlock(0, -$radius));
        self::assertNull(LobbyGenerator::floorBlock($radius, $radius), "round, not square");
        self::assertNull(LobbyGenerator::floorBlock($radius + 1, 0));
    }

    public function testSpawnIsOnThePlatform() : void{
        $spawn = LobbyGenerator::spawn();
        self::assertNotNull(LobbyGenerator::floorBlock((int) $spawn->x, (int) $spawn->z));
        self::assertSame(LobbyGenerator::FLOOR_Y + 1.0, $spawn->y);
    }
}
