<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\database\table;

use kim\present\libdb\schema\Column;
use kim\present\libdb\schema\ReferenceOption;
use kim\present\libdb\schema\Table;
use kim\present\minecoon\island\IslandRole;

/** The players let into an island: members and managers. */
final class MembersTable extends Table{
    /** @var Column<int> */
    public readonly Column $islandId;
    /** @var Column<string> uuid */
    public readonly Column $player;
    /** @var Column<string> */
    public readonly Column $name;
    /** @var Column<IslandRole> */
    public readonly Column $role;
    /** @var Column<int> unix time */
    public readonly Column $addedAt;

    public function __construct(IslandsTable $islands){
        parent::__construct("members");
        $this->islandId = $this->integer("island_id")->references($islands->id, ReferenceOption::CASCADE);
        $this->player = $this->varchar("player", 36);
        $this->name = $this->varchar("name", 32);
        $this->role = $this->enum("role", IslandRole::class);
        $this->addedAt = $this->long("added_at");
        $this->primaryKey($this->islandId, $this->player);
        $this->index($this->player);
    }
}
