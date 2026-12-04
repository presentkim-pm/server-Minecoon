<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\database\table;

use kim\present\libdb\schema\Column;
use kim\present\libdb\schema\Table;

/** One row per island (save). */
final class IslandsTable extends Table{
    /** @var Column<int> */
    public readonly Column $id;
    /** @var Column<string> uuid of the owner; a player owns at most one island */
    public readonly Column $owner;
    /** @var Column<int> unix time */
    public readonly Column $createdAt;
    /** @var Column<int> unix time of the last save, the start of the offline production */
    public readonly Column $savedAt;
    /** @var Column<int> */
    public readonly Column $prestige;

    public function __construct(){
        parent::__construct("islands");
        $this->id = $this->integer("id")->autoIncrement()->primaryKey();
        $this->owner = $this->varchar("owner", 36)->unique();
        $this->createdAt = $this->long("created_at");
        $this->savedAt = $this->long("saved_at");
        $this->prestige = $this->integer("prestige")->default(0);
    }
}
