<?php

declare(strict_types=1);

namespace kim\present\minecoon\tests\island;

use kim\present\minecoon\island\IslandRole;
use PHPUnit\Framework\TestCase;

final class IslandRoleTest extends TestCase{
    public function testPermissions() : void{
        self::assertFalse(IslandRole::VISITOR->canPlay());
        self::assertTrue(IslandRole::MEMBER->canPlay());
        self::assertFalse(IslandRole::MEMBER->canManage());
        self::assertTrue(IslandRole::MANAGER->canManage());
        self::assertTrue(IslandRole::OWNER->canManage());
        self::assertTrue(IslandRole::OWNER->isAtLeast(IslandRole::MANAGER));
        self::assertFalse(IslandRole::MANAGER->isAtLeast(IslandRole::OWNER));
    }
}
