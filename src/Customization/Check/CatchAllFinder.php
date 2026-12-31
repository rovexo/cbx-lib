<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

use PhpToken;

/**
 * Finds the `try` blocks of a source whose catch-all would swallow the end of a task.
 *
 * Where tasks end by exception (the switch `tasks_end_by_exception`; always on a host that answers many
 * requests in one process), `$this->redirect()`, `$this->finishResponse()`, the platform's `redirect()` and `endRequest()` and the
 * kernel's `endTask()` end the task by throwing `Rovexo\CbxCore\Framework\Http\TaskEnded`, which extends
 * `Error`. A `catch (Exception)` lets it pass. A `catch (Throwable)` or `catch (Error)` around such a call
 * catches it, unless the end of the task is handed on:
 *
 *     } catch (\Rovexo\CbxCore\Framework\Http\TaskEnded $ended) {
 *         throw $ended;
 *     } catch (\Throwable $e) {
 *
 * Read from the tokens of the source alone: a call that ends the task inside a method the block calls is
 * not seen.
 *
 * @see \Rovexo\CbxCore\Framework\Http\TaskEnded
 */
class CatchAllFinder
{
    /** Methods that end the task whatever they are called on (lower case) */
    protected const ENDING_CALLS = ['endrequest', 'endtask', 'finishresponse'];

    /** The method that ends the task when a controller or the platform is asked (lower case) */
    protected const REDIRECT = 'redirect';

    /** Classes a `catch` of which takes the end of a task too (lower case, without namespace) */
    protected const CATCH_ALLS = ['throwable', 'error'];

    /** The class that says "the task has ended" (lower case, without namespace) */
    protected const TASK_ENDED = 'taskended';

    /**
     * @return list<array{line: int, type: string, call: string, callLine: int}> Per `try` block that swallows
     *         the end of a task: the line and the class of its catch-all, and the first call in the block
     *         that ends the task with its line
     */
    public function find(string $source): array
    {
        $tokens = $this->getTokens($source);
        $found = [];

        foreach ($tokens as $i => $token) {
            if ($token->id !== T_TRY || !isset($tokens[$i + 1]) || $tokens[$i + 1]->text !== '{') {
                continue;
            }

            $close = $this->findClosing($tokens, $i + 1);

            if ($close === null) {
                continue;
            }

            $call = $this->findEndingCall($tokens, $i + 1, $close);

            if ($call === null) {
                continue;
            }

            $catchAll = $this->findSwallowingCatch($tokens, $close + 1);

            if ($catchAll !== null) {
                $found[] = ['line' => $catchAll['line'], 'type' => $catchAll['type'], 'call' => $call['name'], 'callLine' => $call['line']];
            }
        }

        return $found;
    }

    /**
     * @return list<PhpToken> The tokens of the source without blanks and comments
     */
    protected function getTokens(string $source): array
    {
        return \array_values(\array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->isIgnorable()));
    }

    /**
     * @param list<PhpToken> $tokens
     *
     * @return int|null The index of the brace that closes the one at $open; null when the source ends before
     */
    protected function findClosing(array $tokens, int $open): ?int
    {
        $depth = 0;
        $count = \count($tokens);

        for ($i = $open; $i < $count; $i++) {
            $token = $tokens[$i];

            // "{$name}" and "${name}" inside a string open with a token of their own and close with "}"
            if ($token->text === '{' || $token->id === T_CURLY_OPEN || $token->id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $depth++;
            } elseif ($token->text === '}') {
                $depth--;

                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * The first call between two braces that ends the task: `->endRequest(`, `->endTask(` on anything, and
     * `->redirect(` on `$this`, on the answer of a call (`KenedoPlatform::p()->redirect(`) or on a variable
     * named after the platform or a controller. Another object's `redirect()` (the host's application) ends
     * the request in its own way and is left alone.
     *
     * @param list<PhpToken> $tokens
     *
     * @return array{name: string, line: int}|null
     */
    protected function findEndingCall(array $tokens, int $open, int $close): ?array
    {
        for ($i = $open + 2; $i < $close; $i++) {
            $token = $tokens[$i];

            if ($token->id !== T_STRING || $tokens[$i + 1]->text !== '(') {
                continue;
            }

            $operator = $tokens[$i - 1];

            if ($operator->id !== T_OBJECT_OPERATOR && $operator->id !== T_NULLSAFE_OBJECT_OPERATOR && $operator->id !== T_DOUBLE_COLON) {
                continue;
            }

            $name = \strtolower($token->text);

            if (\in_array($name, self::ENDING_CALLS, true) || ($name === self::REDIRECT && $this->isOursToAsk($tokens[$i - 2]))) {
                return ['name' => $token->text, 'line' => $token->line];
            }
        }

        return null;
    }

    /**
     * Whether a `redirect()` on this is the component's: `$this`, the answer of a call, `parent`/`self`/
     * `static`, or a variable named after the platform or a controller.
     */
    protected function isOursToAsk(PhpToken $receiver): bool
    {
        if ($receiver->text === ')' || $receiver->id === T_STATIC || \in_array(\strtolower($receiver->text), ['parent', 'self'], true)) {
            return true;
        }

        if ($receiver->id !== T_VARIABLE) {
            return false;
        }

        $name = \strtolower($receiver->text);

        return $name === '$this' || \str_contains($name, 'platform') || \str_contains($name, 'controller');
    }

    /**
     * Reads the `catch` clauses from $i on. The first that takes a Throwable or an Error decides: it swallows
     * the end of a task unless a clause before it took `TaskEnded`, or its own body hands it on (it asks
     * `instanceof TaskEnded` and throws, or it throws what it caught as its first or its last statement).
     *
     * @param list<PhpToken> $tokens
     *
     * @return array{line: int, type: string}|null
     */
    protected function findSwallowingCatch(array $tokens, int $i): ?array
    {
        while (isset($tokens[$i], $tokens[$i + 1]) && $tokens[$i]->id === T_CATCH && $tokens[$i + 1]->text === '(') {
            $line = $tokens[$i]->line;
            $types = [];
            $variable = '';

            for ($i += 2; isset($tokens[$i]) && $tokens[$i]->text !== ')'; $i++) {
                if ($tokens[$i]->id === T_VARIABLE) {
                    $variable = $tokens[$i]->text;
                } elseif ($tokens[$i]->text !== '|') {
                    $types[] = $tokens[$i]->text;
                }
            }

            $open = $i + 1;

            if (!isset($tokens[$open]) || $tokens[$open]->text !== '{') {
                return null;
            }

            $close = $this->findClosing($tokens, $open);

            if ($close === null) {
                return null;
            }

            foreach ($types as $type) {
                $short = $this->getShortName($type);

                if ($short === self::TASK_ENDED) {
                    return null;
                }

                if (\in_array($short, self::CATCH_ALLS, true)) {
                    return $this->handsOn($tokens, $open, $close, $variable) ? null : ['line' => $line, 'type' => \ltrim($type, '\\')];
                }
            }

            $i = $close + 1;
        }

        return null;
    }

    /**
     * Whether the body of a catch-all between two braces hands the end of a task on.
     *
     * @param list<PhpToken> $tokens
     */
    protected function handsOn(array $tokens, int $open, int $close, string $variable): bool
    {
        if ($variable !== '') {
            // Throws what it caught before anything else, or as the last thing it does
            foreach ([$open + 1, $close - 3] as $at) {
                if ($at > $open && $tokens[$at]->id === T_THROW && $tokens[$at + 1]->text === $variable && $tokens[$at + 2]->text === ';') {
                    return true;
                }
            }
        }

        $asks = false;
        $throws = false;

        for ($i = $open + 1; $i < $close; $i++) {
            if ($tokens[$i]->id === T_INSTANCEOF && $this->getShortName($tokens[$i + 1]->text) === self::TASK_ENDED) {
                $asks = true;
            } elseif ($tokens[$i]->id === T_THROW) {
                $throws = true;
            }
        }

        return $asks && $throws;
    }

    /**
     * @return string A class name without its namespace, in lower case
     */
    protected function getShortName(string $name): string
    {
        $at = \strrpos($name, '\\');

        return \strtolower($at === false ? $name : \substr($name, $at + 1));
    }
}
