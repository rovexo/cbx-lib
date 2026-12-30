<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Schema;

/**
 * What TableNamesCheck::look() found: under which of its two names each table of the list is in the database.
 *
 * A pair is named by its old name without the installation's prefix (`configbox_products`), the key of the
 * list in `compat/table-names.php`.
 */
class TableNamesFinding
{
    /** No table of the list is there: a database without the component */
    public const NONE = 'none';

    /** Every table that is there has its old name (`configbox_...`, `cbcheckout_...`) */
    public const OLD = 'old';

    /** Every table that is there has its new name (`cbx_...`) */
    public const RENAMED = 'new';

    /** Some have the old name and some the new one: a rename that broke off, or tables that came in from elsewhere */
    public const MIXED = 'mixed';

    /**
     * @param string $prefix The installation's table prefix
     * @param array<string, string> $old Pairs that are there under the old name only: old name => the table as the
     *                                   database has it (with the prefix)
     * @param array<string, string> $new Pairs that are there under the new name only: old name => the table as the
     *                                   database has it
     * @param array<string, array{0: string, 1: string}> $both Pairs that are there under BOTH names: old name =>
     *                                   the two tables as the database has them, the old one first. Without the
     *                                   table left for old releases
     * @param bool $hasTableForOldReleases Whether the small table is there that the rename leaves under the old name
     *                                   of the system variables, for releases from before it
     * @param list<string> $unlisted Tables under `configbox_...` or `cbcheckout_...` that are not in the list
     *                                   (without the prefix): a store's own, or one a newer version made
     */
    public function __construct(
        public readonly string $prefix,
        public readonly array $old,
        public readonly array $new,
        public readonly array $both,
        public readonly bool $hasTableForOldReleases,
        public readonly array $unlisted,
    ) {
    }

    /**
     * @return string NONE, OLD, RENAMED or MIXED. A pair under both names counts as renamed: the new table is the
     *                one the store works with
     */
    public function getGeneration(): string
    {
        $renamed = \count($this->new) + \count($this->both);

        if ($this->old === []) {
            return ($renamed === 0) ? self::NONE : self::RENAMED;
        }

        return ($renamed === 0) ? self::OLD : self::MIXED;
    }

    /**
     * @return bool Whether nothing needs a person: one generation, and no pair under both names
     */
    public function isClean(): bool
    {
        return $this->both === [] && $this->getGeneration() !== self::MIXED;
    }

    /**
     * @return array{generation: string, prefix: string, old: list<string>, new: list<string>, both: list<string>, table_for_old_releases: bool, unlisted: list<string>}
     *         For the console and the health check: tables as the database has them, pairs under both names by
     *         their old table
     */
    public function toRecord(): array
    {
        $both = [];

        foreach ($this->both as $tables) {
            $both[] = $tables[0];
        }

        $unlisted = [];

        foreach ($this->unlisted as $name) {
            $unlisted[] = $this->prefix . $name;
        }

        return [
            'generation' => $this->getGeneration(),
            'prefix' => $this->prefix,
            'old' => \array_values($this->old),
            'new' => \array_values($this->new),
            'both' => $both,
            'table_for_old_releases' => $this->hasTableForOldReleases,
            'unlisted' => $unlisted,
        ];
    }
}
