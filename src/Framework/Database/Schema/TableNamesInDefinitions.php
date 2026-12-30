<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Schema;

/**
 * Writes the new names of renamed tables into a text the database keeps: what a view is defined as, the
 * statements of a trigger, the statement `SHOW CREATE VIEW` gives.
 *
 * The update script that renames the tables makes a store's views again with it, and the look at the views and
 * triggers (`ViewsAndTriggersCheck`) asks it whether a text still names a table by its old name.
 *
 * It is not the translation of statements (`Framework\Database\TableNames`), which goes by the installation's
 * prefix and translates nothing where the prefix is empty. A view has to be right on such an installation too,
 * and a text of the server names tables in full. So this class is handed the tables themselves - the old name
 * as the database had it => the table as it is now - and changes a name only where it stands for one of them:
 *
 * - a whole name, bare or in backticks, in any case: `cbx_configbox_products`, never the longer
 *   `cbx_configbox_products_backup`
 * - without a database in front, or with the database the view or trigger belongs to. The table of the same
 *   name in another database (`` `other`.`cbx_configbox_products` ``) is another table
 * - not behind another name and a dot (`` `p`.`cbx_configbox_products` `` is a column), not behind `AS`
 *   (a column's name; the server names a text column after its text: `'x' AS `x``), not a user variable
 * - never in a quoted text ('...' and "..."), and never in a comment. Unlike a statement, where a quoted text
 *   that is exactly one table's name is translated: here the text is a value the view gives out
 */
class TableNamesInDefinitions
{
    /** What a name consists of, as a character class */
    protected const NAME = 'A-Za-z0-9_$';

    /**
     * @param string $definition What the view or trigger is defined as
     * @param array<string, string> $renamed The old name of a table in lower case, as the database had it (with
     *                                       the prefix) => the table as the database has it now
     * @param string $schemaName The database the view or trigger belongs to
     * @return string The text with the new names; the text itself when it names none of the tables
     */
    public function toNewNames(string $definition, array $renamed, string $schemaName): string
    {
        if ($renamed === [] || $definition === '') {
            return $definition;
        }

        $tokens = $this->getTokens($definition);
        $schemaName = \strtolower($schemaName);
        $result = '';
        $copiedTo = 0;

        foreach ($tokens as $index => $token) {
            if ($token['name'] === null) {
                continue;
            }

            $new = $renamed[\strtolower($token['name'])] ?? null;

            if ($new === null || !$this->standsForATable($definition, $tokens, $index, $schemaName)) {
                continue;
            }

            $result .= \substr($definition, $copiedTo, $token['start'] - $copiedTo) . ($token['inBackticks'] ? '`' . $new . '`' : $new);
            $copiedTo = $token['end'];
        }

        return $result . \substr($definition, $copiedTo);
    }

    /**
     * @param array<string, string> $renamed As for toNewNames()
     * @return bool Whether the text names one of the tables by its old name
     */
    public function namesAnOldTable(string $definition, array $renamed, string $schemaName): bool
    {
        return $this->toNewNames($definition, $renamed, $schemaName) !== $definition;
    }

    /**
     * The statement that makes a view again on the new names, from what `SHOW CREATE VIEW` gave for it.
     *
     * Everything in front of the view's SELECT stays as the server wrote it: the algorithm, the definer,
     * `SQL SECURITY`, the view's own name and its list of columns. Only `CREATE` becomes `CREATE OR REPLACE`.
     * The names are changed in the SELECT, and in what follows it (`WITH CHECK OPTION`).
     *
     * @param string $createView The column `Create View` of `SHOW CREATE VIEW`
     * @param array<string, string> $renamed As for toNewNames()
     * @return string|null Null when the text is not a CREATE VIEW statement this class can read
     */
    public function toStatementForView(string $createView, array $renamed, string $schemaName): ?string
    {
        if (\preg_match('~^\s*CREATE\s+(?:OR\s+REPLACE\s+)?~i', $createView, $start) !== 1) {
            return null;
        }

        $selectAt = $this->findSelectOfView($createView);

        if ($selectAt === null) {
            return null;
        }

        return 'CREATE OR REPLACE ' . \substr($createView, \strlen($start[0]), $selectAt - \strlen($start[0]))
            . $this->toNewNames(\substr($createView, $selectAt), $renamed, $schemaName);
    }

    /**
     * @return int|null Where the text behind `VIEW <name> [(<columns>)] AS` begins
     */
    protected function findSelectOfView(string $createView): ?int
    {
        $tokens = $this->getTokens($createView);
        $afterView = false;
        $depth = 0;
        $end = 0;

        foreach ($tokens as $token) {
            if ($afterView) {
                $gap = \substr($createView, $end, $token['start'] - $end);
                $depth += \substr_count($gap, '(') - \substr_count($gap, ')');

                // The AS that is no part of the list of columns
                if ($depth === 0 && !$token['inBackticks'] && \strcasecmp((string) $token['name'], 'AS') === 0) {
                    return $token['end'];
                }
            } elseif (!$token['inBackticks'] && \strcasecmp((string) $token['name'], 'VIEW') === 0) {
                $afterView = true;
            }

            $end = $token['end'];
        }

        return null;
    }

    /**
     * @param list<array{name: string|null, inBackticks: bool, start: int, end: int}> $tokens
     */
    protected function standsForATable(string $definition, array $tokens, int $index, string $schemaName): bool
    {
        $token = $tokens[$index];

        // A user variable: @cbx_configbox_products
        if ($token['start'] > 0 && $definition[$token['start'] - 1] === '@') {
            return false;
        }

        $before = $tokens[$index - 1] ?? null;

        if ($before === null || $before['name'] === null) {
            return true;
        }

        $between = \trim(\substr($definition, $before['end'], $token['start'] - $before['end']));

        if ($between === '.') {
            // Behind the database's name it is a table, behind a table or an alias a column
            return \strtolower($before['name']) === $schemaName;
        }

        // The name a column is given: ... AS `cbx_configbox_products`
        return !($between === '' && !$before['inBackticks'] && \strcasecmp($before['name'], 'AS') === 0);
    }

    /**
     * The names, quoted texts and comments of a text, in order. What stands between two of them is punctuation
     * and white space.
     *
     * @return list<array{name: string|null, inBackticks: bool, start: int, end: int}> `name` is null for a
     *         quoted text and for a comment
     */
    protected function getTokens(string $text): array
    {
        $pattern = '~\'(?:[^\'\\\\]++|\\\\.|\'\')*+\''
            . '|"(?:[^"\\\\]++|\\\\.|"")*+"'
            . '|--[ \t][^\n]*+'
            . '|\#[^\n]*+'
            . '|/\*(?:[^*]++|\*(?!/))*+\*/'
            . '|`((?:[^`]++|``)*+)`'
            . '|([' . self::NAME . ']++)'
            . '~s';

        if (\preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
            return [];
        }

        $tokens = [];

        foreach ($matches as $match) {
            $start = $match[0][1];
            $name = null;
            $inBackticks = false;

            if (isset($match[2]) && $match[2][1] >= 0) {
                $name = $match[2][0];
            } elseif (isset($match[1]) && $match[1][1] >= 0) {
                $name = \str_replace('``', '`', $match[1][0]);
                $inBackticks = true;
            }

            $tokens[] = ['name' => $name, 'inBackticks' => $inBackticks, 'start' => $start, 'end' => $start + \strlen($match[0][0])];
        }

        return $tokens;
    }
}
