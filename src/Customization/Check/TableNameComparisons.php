<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

use PhpToken;

/**
 * Finds the places of a source that compare something with the old name of a table of the component:
 * `$model->getTableName() == '#__configbox_products'`.
 *
 * In a statement an old name is translated. In a comparison it is a text like any other, and the component's
 * models and properties answer the new name (`#__cbx_products`): the comparison is never true, and nobody says so.
 *
 * Seen are `==`, `===`, `!=` and `!==` with the name on either side, `case '...':`, and a name in the list of an
 * `in_array()`. Only a text that is exactly one listed table with `#__` in front counts: without it, the old name is
 * what an observer of `onConfigboxCacheChanges($tables)` goes on being told, and such a comparison is right. Not seen: the arms of a `match`, the keys of a list, and names put together from pieces.
 *
 * Read from the tokens alone: nothing is loaded or run.
 */
class TableNameComparisons
{
    protected const COMPARISONS = [T_IS_EQUAL, T_IS_NOT_EQUAL, T_IS_IDENTICAL, T_IS_NOT_IDENTICAL];

    /**
     * @param array<string, string> $tableNames The component's list (compat/table-names.php): old name => new name
     */
    public function __construct(protected array $tableNames)
    {
    }

    /**
     * @return list<array{line: int, old: string, new: string}> Per place the name as written and the one to write
     */
    public function find(string $source): array
    {
        $tokens = \array_values(\array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->isIgnorable()));
        $found = [];
        $depth = 0;

        /** @var list<int> $listsAt The depth of brackets each open in_array() began at */
        $listsAt = [];

        foreach ($tokens as $index => $token) {
            $before = $tokens[$index - 1] ?? null;

            if ($token->text === '(' || $token->text === '[') {
                $depth++;

                if ($token->text === '(' && $before !== null && \strcasecmp(\ltrim($before->text, '\\'), 'in_array') === 0) {
                    $listsAt[] = $depth;
                }
            } elseif ($token->text === ')' || $token->text === ']') {
                if ($listsAt !== [] && \end($listsAt) === $depth) {
                    \array_pop($listsAt);
                }

                $depth--;
            }

            if ($token->id !== T_CONSTANT_ENCAPSED_STRING) {
                continue;
            }

            $old = \substr($token->text, 1, -1);
            $new = \str_starts_with($old, '#__') ? ($this->tableNames[\substr($old, 3)] ?? null) : null;
            $after = $tokens[$index + 1] ?? null;

            if ($new === null) {
                continue;
            }

            if ($listsAt !== []
                || ($before !== null && $before->is([...self::COMPARISONS, T_CASE]))
                || ($after !== null && $after->is(self::COMPARISONS))
            ) {
                $found[] = ['line' => $token->line, 'old' => $old, 'new' => '#__' . $new];
            }
        }

        return $found;
    }
}
