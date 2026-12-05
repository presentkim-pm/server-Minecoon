<?php

/**
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/presentkim-pm/server-Minecoon
 * @license https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

namespace kim\present\oremenu\page;

use function array_slice;
use function array_values;

/** What the content side of the window shows: empty texts are hidden */
final readonly class Page{
    /** Rows shown by the window */
    public const int MAX_ROWS = 6;

    /** @var list<Button> */
    public array $rows;

    /**
     * @param string       $heading the bold line on top
     * @param string       $body    lines of text under the heading
     * @param list<Button> $rows    a list of buttons under the body, MAX_ROWS at most
     * @param Button|null  $primary the green button at the bottom
     * @param string       $banner  a notice above the heading, such as the result of the last button
     */
    public function __construct(
        public string $heading = "",
        public string $body = "",
        array $rows = [],
        public ?Button $primary = null,
        public string $banner = ""
    ){
        $this->rows = array_values(array_slice($rows, 0, self::MAX_ROWS));
    }

    public function withBanner(string $banner) : self{
        return new self($this->heading, $this->body, $this->rows, $this->primary, $banner);
    }
}
