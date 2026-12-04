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

/** Facilities of an island: how many of each and their level. */
final class FacilitiesTable extends Table{
    /** @var Column<int> */
    public readonly Column $islandId;
    /** @var Column<string> */
    public readonly Column $facility;
    /** @var Column<int> */
    public readonly Column $count;
    /** @var Column<int> */
    public readonly Column $level;

    public function __construct(IslandsTable $islands){
        parent::__construct("facilities");
        $this->islandId = $this->integer("island_id")->references($islands->id, ReferenceOption::CASCADE);
        $this->facility = $this->varchar("facility", 64);
        $this->count = $this->integer("count")->default(0);
        $this->level = $this->integer("level")->default(1);
        $this->primaryKey($this->islandId, $this->facility);
    }
}
