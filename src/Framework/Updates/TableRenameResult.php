<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

/**
 * What TableRename::run() did.
 */
class TableRenameResult
{
    /**
     * @param array<string, string> $renamed The table as it was => the table as it is now, as the database has
     *                                       them; the tables moved out of the way among them
     * @param list<string> $movedAside Empty tables that stood under a new name beside the old table with the data,
     *                                 by the name they have now
     * @param list<string> $leftUnderOldName Empty tables under an old name whose pair has the new name too: left
     *                                 for a person to drop
     * @param bool $madeTableForOldReleases Whether the table for releases from before the rename was made
     * @param list<string> $viewsMadeAgain Views of the store that named a renamed table and were made again with
     *                                 the new names
     * @param array<string, array{message: string, statement: string}> $viewsNotMadeAgain Views that name a
     *                                 renamed table and could not be made again: what the server (or the
     *                                 component) said, and the statement to run by hand - an empty text where
     *                                 the database gave none to make it from
     * @param list<string> $viewsNotRead Views whose definition the database account may not read: whether they
     *                                 name a renamed table is not known
     * @param array<string, string> $triggers Triggers whose statements name a renamed table by its old name =>
     *                                 the table the trigger is on. They are left as they are
     */
    public function __construct(
        public readonly array $renamed,
        public readonly array $movedAside,
        public readonly array $leftUnderOldName,
        public readonly bool $madeTableForOldReleases,
        public readonly array $viewsMadeAgain = [],
        public readonly array $viewsNotMadeAgain = [],
        public readonly array $viewsNotRead = [],
        public readonly array $triggers = [],
    ) {
    }

    /**
     * @param int $renamedBefore How many tables had their new name before this run
     * @return string One line for the update log
     */
    public function toText(int $renamedBefore = 0): string
    {
        $count = \count($this->renamed) - \count($this->movedAside);

        $text = ($count === 0)
            ? 'Table names: nothing to rename, ' . $renamedBefore . ' tables have their cbx_ names.'
            : 'Table names: ' . $count . ' tables renamed from configbox_... and cbcheckout_... to cbx_... in one statement'
                . (($renamedBefore > 0) ? ' (' . $renamedBefore . ' had their new name before: a rename that broke off was finished)' : '') . '.';

        if ($this->movedAside !== []) {
            $text .= ' Empty tables that stood in the way under a new name were moved aside, not dropped: ' . \implode(', ', $this->movedAside) . '.';
        }

        if ($this->leftUnderOldName !== []) {
            $text .= ' Empty tables left under their old name beside the renamed ones (drop them): ' . \implode(', ', $this->leftUnderOldName) . '.';
        }

        if ($this->madeTableForOldReleases) {
            $text .= ' A small table was left under the old name of the system variables: it stops a release from before the rename from installing a new store beside the data.';
        }

        if ($this->viewsMadeAgain !== []) {
            $text .= ' ' . $this->getViewsMadeAgainText();
        }

        return $text;
    }

    /**
     * @return string One sentence that names the views that were made again; an empty text when there is none
     */
    public function getViewsMadeAgainText(): string
    {
        if ($this->viewsMadeAgain === []) {
            return '';
        }

        return \count($this->viewsMadeAgain) . ' views of this database named renamed tables and were made again with the cbx_ names (CREATE OR REPLACE '
            . 'with the statement the database holds, only the table names changed): ' . \implode(', ', $this->viewsMadeAgain) . '.';
    }

    /**
     * What is left for a person, one text each: a view that could not be made again, with the statement to run;
     * the views that could not be read; a trigger that names a renamed table by its old name.
     *
     * @return list<string>
     */
    public function getProblems(): array
    {
        $problems = [];

        foreach ($this->viewsNotMadeAgain as $view => $failure) {
            $problems[] = 'The view ' . $view . ' names renamed tables and could NOT be made again with the cbx_ names: ' . $failure['message']
                . ' Every read of it fails until it is made again.'
                . (($failure['statement'] !== '')
                    ? ' The statement to run, with a database account that may: ' . $failure['statement']
                    : ' Take its statement from SHOW CREATE VIEW and write the cbx_ names in it (the list: compat/table-names.php).');
        }

        if ($this->viewsNotRead !== []) {
            $problems[] = \count($this->viewsNotRead) . ' views of this database could not be read by the database account (it lacks SHOW VIEW for them), '
                . 'so whether they name a renamed table is not known. Look at them with an account that may: ' . \implode(', ', $this->viewsNotRead) . '.';
        }

        foreach ($this->triggers as $trigger => $table) {
            $problems[] = 'The trigger ' . $trigger . ' on the table ' . $table . ' names a renamed table by its old name. It was left as it is: it fails when it fires, '
                . 'and the statement that fired it fails with it, until the trigger is made again with the cbx_ names '
                . '(SHOW CREATE TRIGGER gives its statement; the list: compat/table-names.php).';
        }

        return $problems;
    }
}
