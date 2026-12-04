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

/** Bought levels of the upgrade nodes of an island. */
final class NodesTable extends Table{
    /** @var Column<int> */
    public readonly Column $islandId;
    /** @var Column<string> */
    public readonly Column $node;
    /** @var Column<int> */
    public readonly Column $level;

    public function __construct(IslandsTable $islands){
        parent::__construct("nodes");
        $this->islandId = $this->integer("island_id")->references($islands->id, ReferenceOption::CASCADE);
        $this->node = $this->varchar("node", 64);
        $this->level = $this->integer("level");
        $this->primaryKey($this->islandId, $this->node);
    }
}
