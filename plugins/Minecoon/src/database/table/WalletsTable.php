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

/** Amounts of an island: currencies (coin, xp) and stored resources. Values are BigNumber strings. */
final class WalletsTable extends Table{
    /** @var Column<int> */
    public readonly Column $islandId;
    /** @var Column<string> */
    public readonly Column $currency;
    /** @var Column<string> */
    public readonly Column $value;

    public function __construct(IslandsTable $islands){
        parent::__construct("wallets");
        $this->islandId = $this->integer("island_id")->references($islands->id, ReferenceOption::CASCADE);
        $this->currency = $this->varchar("currency", 64);
        $this->value = $this->varchar("value", 64);
        $this->primaryKey($this->islandId, $this->currency);
    }
}
