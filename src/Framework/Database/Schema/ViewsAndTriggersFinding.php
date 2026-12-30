<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Schema;

/**
 * What ViewsAndTriggersCheck::look() found: the views and triggers of this database that name a table by its
 * old name (`configbox_...`, `cbcheckout_...`) although the table has its new one (`cbx_...`).
 */
class ViewsAndTriggersFinding
{
    /**
     * @param array<string, string> $views View => the statement that makes it again on the new names; an empty
     *                                     text where the database gave no `SHOW CREATE VIEW` to make it from
     * @param list<string> $viewsNotRead Views whose definition the database account may not read: whether they
     *                                     name an old table is not known
     * @param array<string, string> $triggers Trigger => the table it is on. Its statements name another table by
     *                                     the old name, so it fails when it fires
     */
    public function __construct(
        public readonly array $views,
        public readonly array $viewsNotRead,
        public readonly array $triggers,
    ) {
    }

    /**
     * @return bool Whether no view and no trigger is known to name an old table
     */
    public function isClean(): bool
    {
        return $this->views === [] && $this->triggers === [];
    }

    /**
     * @return array{views: list<string>, views_not_read: list<string>, triggers: list<string>, trigger_tables: array<string, string>}
     *         For the console and the health check
     */
    public function toRecord(): array
    {
        return [
            'views' => \array_keys($this->views),
            'views_not_read' => $this->viewsNotRead,
            'triggers' => \array_keys($this->triggers),
            'trigger_tables' => $this->triggers,
        ];
    }
}
