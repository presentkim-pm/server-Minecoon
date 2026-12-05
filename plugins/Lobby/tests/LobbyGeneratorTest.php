<?php

declare(strict_types=1);

namespace kim\present\lobby\tests;

use kim\present\lobby\world\FloorTile;
use kim\present\lobby\world\LobbyGenerator;
use PHPUnit\Framework\TestCase;

use function floor;

/**
 * The shape of the platform. Blocks and chunks need the extensions of the PocketMine PHP binary (encoding,
 * chunkutils2), so the generated world is checked by the server test (tests/server) instead.
 */
final class LobbyGeneratorTest extends TestCase{
    public function testPlatform() : void{
        $radius = LobbyGenerator::RADIUS;
        self::assertSame(FloorTile::CENTER, LobbyGenerator::floor(0, 0));
        self::assertSame(FloorTile::FLOOR, LobbyGenerator::floor(3, -4));
        self::assertSame(FloorTile::RING, LobbyGenerator::floor($radius, 0), "ring at the edge");
        self::assertSame(FloorTile::RING, LobbyGenerator::floor(0, -$radius));
        self::assertNull(LobbyGenerator::floor($radius, $radius), "round, not square");
        self::assertNull(LobbyGenerator::floor($radius + 1, 0));
    }

    public function testSpawnIsOnTheCenter() : void{
        $spawn = LobbyGenerator::spawn();
        self::assertSame(FloorTile::CENTER, LobbyGenerator::floor((int) floor($spawn->x), (int) floor($spawn->z)));
        self::assertSame(LobbyGenerator::FLOOR_Y + 1.0, $spawn->y);
    }
}
