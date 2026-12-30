<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Shared;

/**
 * Looks into the text of a statement past what is quoted or a comment.
 */
class Statement
{
    /** Quoted text, a quoted name, a comment: what is inside is no part of the statement */
    protected const CLOSED = <<<'REGEX'
        '(?:[^'\\]++|\\.|'')*+' | "(?:[^"\\]++|\\.|"")*+" | `(?:[^`]++|``)*+` | \#[^\n]*+ | --[^\n]*+ | /\*.*?\*/
        REGEX;

    /**
     * @return bool Whether something follows a semicolon
     */
    public static function isMoreThanOne(string $sql): bool
    {
        if (!\str_contains($sql, ';')) {
            return false;
        }

        $open = \preg_replace('~' . self::CLOSED . '~xs', ' ', $sql);

        // A text the pattern cannot get through is not known to be one statement
        return $open === null || \preg_match('~;\s*[^\s;]~', $open) === 1;
    }

    /**
     * Writes the places of the numbers with decimals so that the server takes them as such. PDO sends them as text, and
     * the server compares two texts as texts: '10.5' is less than '9.5'.
     *
     * @param string $kinds A letter for each ? of the statement, d for these numbers
     */
    public static function withDecimals(string $sql, string $kinds): string
    {
        if (!\str_contains($kinds, 'd')) {
            return $sql;
        }

        $place = -1;

        return (string) \preg_replace_callback(
            '~' . self::CLOSED . '|\?~xs',
            static function (array $found) use ($kinds, &$place): string {
                if ($found[0] !== '?') {
                    return $found[0];
                }

                $place++;

                return (($kinds[$place] ?? '') === 'd') ? '(? + 0e0)' : '?';
            },
            $sql
        );
    }
}
