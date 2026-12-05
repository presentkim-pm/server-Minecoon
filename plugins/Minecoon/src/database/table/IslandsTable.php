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
    /** @var Column<float> log10(1 + coins earned by selling in every run), for the ranking */
    public readonly Column $score;
    /** @var Column<string> name of the owner when the island was last saved, for the ranking */
    public readonly Column $ownerName;
    /** @var Column<bool> anyone may visit the island while it is open */
    public readonly Column $public;
    /** @var Column<int> the last tutorial step the owner reached, see TutorialStep */
    public readonly Column $tutorial;

    public function __construct(){
        parent::__construct("islands");
        $this->id = $this->integer("id")->autoIncrement()->primaryKey();
        $this->owner = $this->varchar("owner", 36)->unique();
        $this->createdAt = $this->long("created_at");
        $this->savedAt = $this->long("saved_at");
        $this->prestige = $this->integer("prestige")->default(0);
        $this->score = $this->double("score")->default(0.0);
        $this->ownerName = $this->varchar("owner_name", 32)->default("");
        $this->public = $this->bool("is_public")->default(false);
        $this->tutorial = $this->integer("tutorial")->default(0);
    }
}
