<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\minecoon\database;

use kim\present\minecoon\database\table\FacilitiesTable;
use kim\present\minecoon\database\table\IslandsTable;
use kim\present\minecoon\database\table\MembersTable;
use kim\present\minecoon\database\table\NodesTable;
use kim\present\minecoon\database\table\WalletsTable;

/** The table objects, created once and shared. */
final readonly class Tables{
    public IslandsTable $islands;
    public WalletsTable $wallets;
    public NodesTable $nodes;
    public FacilitiesTable $facilities;
    public MembersTable $members;

    public function __construct(){
        $this->islands = new IslandsTable();
        $this->wallets = new WalletsTable($this->islands);
        $this->nodes = new NodesTable($this->islands);
        $this->facilities = new FacilitiesTable($this->islands);
        $this->members = new MembersTable($this->islands);
    }
}
