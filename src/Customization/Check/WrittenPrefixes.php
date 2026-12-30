<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

use PhpToken;

/**
 * Finds the statements of a source that name a table of the component with its prefix written out:
 * `jos_configbox_products` where `#__configbox_products` belongs.
 *
 * The database class puts the installation's prefix in for `#__`, and it is the place where a table gets
 * another name when the tables are renamed. A name with the prefix written out is none of its business:
 * it works on the one database it was written for, and not after a rename.
 *
 * Only texts that read as a statement count (a text with FROM, JOIN, INTO, UPDATE, TABLE or REFERENCES in
 * it), so a file name or a key that happens to look alike is left alone. Comments are not read.
 *
 * Read from the tokens alone: nothing is loaded or run.
 */
class WrittenPrefixes
{
    /** A table of the component after a prefix that is written out. Not `#__configbox_x`, not `com_configbox_x`. */
    protected const TABLE = '/(?<![#\w])(?!(?:com|mod|plg|pkg|lib|tpl)_)([A-Za-z0-9]+_(?:configbox|cbcheckout)_[a-z0-9_]+)/';

    /** What makes a text a statement */
    protected const STATEMENT = '/\b(FROM|JOIN|INTO|UPDATE|TABLE|REFERENCES)\b/i';

    /**
     * @return list<array{line: int, tables: list<string>}> Per text that names such tables: the line of the first
     *         one, and the names as written, each once
     */
    public function find(string $source): array
    {
        $found = [];

        foreach (PhpToken::tokenize($source) as $token) {
            if ($token->id !== T_CONSTANT_ENCAPSED_STRING && $token->id !== T_ENCAPSED_AND_WHITESPACE) {
                continue;
            }

            if (\preg_match(self::STATEMENT, $token->text) !== 1
                || \preg_match_all(self::TABLE, $token->text, $matches, PREG_OFFSET_CAPTURE) < 1
            ) {
                continue;
            }

            $tables = [];

            foreach ($matches[1] as $match) {
                $tables[$match[0]] = true;
            }

            $found[] = [
                'line' => $token->line + \substr_count($token->text, "\n", 0, $matches[1][0][1]),
                'tables' => \array_keys($tables),
            ];
        }

        return $found;
    }
}
