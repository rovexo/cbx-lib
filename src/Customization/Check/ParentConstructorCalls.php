<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

use PhpToken;

/**
 * Finds the `parent::__construct(...)` calls of a source, each with the class it stands in and the number
 * of arguments it passes.
 *
 * A service of the component gains a constructor argument when it starts to ask another service. A store
 * class that extends it and has a constructor of its own then passes too few, and PHP stops with "Too few
 * arguments" when the class is first made. The check compares what this finds with the constructor the
 * component has now.
 *
 * Read from the tokens alone: nothing is loaded or run.
 */
class ParentConstructorCalls
{
    /**
     * @return list<array{class: string|null, line: int, arguments: int, unpacks: bool}> Per call: the name of
     *         the class it stands in as it is written (null inside a class without a name), its line, how
     *         many arguments it passes, and whether one of them is unpacked (`...$arguments`), in which
     *         case the number says nothing
     */
    public function find(string $source): array
    {
        $tokens = \array_values(\array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->isIgnorable()));
        $count = \count($tokens);
        $found = [];

        /** @var list<array{name: string|null, depth: int}> $classes The classes the walk is inside of, the innermost last */
        $classes = [];
        $depth = 0;
        $opens = false;
        $name = null;

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if ($this->declaresClass($tokens, $i)) {
                $name = ($tokens[$i + 1]->id === T_STRING) ? $tokens[$i + 1]->text : null;
                $opens = true;

                continue;
            }

            // "{$name}" and "${name}" inside a string open with a token of their own and close with "}"
            if ($token->text === '{' || $token->id === T_CURLY_OPEN || $token->id === T_DOLLAR_OPEN_CURLY_BRACES) {
                if ($opens && $token->text === '{') {
                    $classes[] = ['name' => $name, 'depth' => $depth];
                    $opens = false;
                }

                $depth++;

                continue;
            }

            if ($token->text === '}') {
                $depth--;

                if ($classes !== [] && $classes[\count($classes) - 1]['depth'] === $depth) {
                    \array_pop($classes);
                }

                continue;
            }

            if ($classes === [] || !$this->callsTheParentConstructor($tokens, $i)) {
                continue;
            }

            $arguments = $this->countArguments($tokens, $i + 3);

            if ($arguments !== null) {
                $found[] = ['class' => $classes[\count($classes) - 1]['name'], 'line' => $token->line] + $arguments;
            }
        }

        return $found;
    }

    /**
     * Whether the token at $i is the `class` (or `trait`, `enum`) of a declaration: not `Name::class`.
     *
     * @param list<PhpToken> $tokens
     */
    protected function declaresClass(array $tokens, int $i): bool
    {
        if (!\in_array($tokens[$i]->id, [T_CLASS, T_TRAIT, T_ENUM], true) || !isset($tokens[$i + 1])) {
            return false;
        }

        return !isset($tokens[$i - 1]) || $tokens[$i - 1]->id !== T_DOUBLE_COLON;
    }

    /**
     * Whether `parent :: __construct (` starts at $i.
     *
     * @param list<PhpToken> $tokens
     */
    protected function callsTheParentConstructor(array $tokens, int $i): bool
    {
        return isset($tokens[$i + 3])
            && \strtolower($tokens[$i]->text) === 'parent'
            && $tokens[$i + 1]->id === T_DOUBLE_COLON
            && \strtolower($tokens[$i + 2]->text) === '__construct'
            && $tokens[$i + 3]->text === '(';
    }

    /**
     * Counts the arguments between the bracket at $open and the one that closes it.
     *
     * @param list<PhpToken> $tokens
     *
     * @return array{arguments: int, unpacks: bool}|null Null when the source ends before the bracket closes
     */
    protected function countArguments(array $tokens, int $open): ?array
    {
        $depth = 0;
        $commas = 0;
        $unpacks = false;
        $count = \count($tokens);

        for ($i = $open; $i < $count; $i++) {
            $text = $tokens[$i]->text;

            if ($text === '(' || $text === '[' || $text === '{' || $tokens[$i]->id === T_CURLY_OPEN || $tokens[$i]->id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $depth++;
            } elseif ($text === ')' || $text === ']' || $text === '}') {
                $depth--;

                if ($depth === 0) {
                    $empty = ($i === $open + 1);
                    $trailing = ($tokens[$i - 1]->text === ',');

                    return ['arguments' => $empty ? 0 : $commas + ($trailing ? 0 : 1), 'unpacks' => $unpacks];
                }
            } elseif ($depth === 1 && $text === ',') {
                $commas++;
            } elseif ($depth === 1 && $tokens[$i]->id === T_ELLIPSIS) {
                $unpacks = true;
            }
        }

        return null;
    }
}
