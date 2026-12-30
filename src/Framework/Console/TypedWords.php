<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

/**
 * Splits what was typed after a command's name into words and options, for a command that takes anything: `--all`,
 * `--format=csv`; after a `--` everything is a word.
 */
class TypedWords
{
    /** @var list<string> */
    public readonly array $arguments;

    /** @var array<string, string|true> */
    public readonly array $options;

    /**
     * @param list<string> $words
     */
    public function __construct(array $words)
    {
        $arguments = [];
        $options = [];
        $isOver = false;

        foreach ($words as $word) {
            if (!$isOver && $word === '--') {
                $isOver = true;
            } elseif (!$isOver && \str_starts_with($word, '--')) {
                $parts = \explode('=', \substr($word, 2), 2);
                $options[$parts[0]] = $parts[1] ?? true;
            } else {
                $arguments[] = $word;
            }
        }

        $this->arguments = $arguments;
        $this->options = $options;
    }

    /**
     * What stands behind the command's name on PHP's own command line.
     *
     * @param array<mixed> $argv `$_SERVER['argv']`
     */
    public static function after(string $command, array $argv): self
    {
        $words = \array_values(\array_filter($argv, '\\is_string'));
        $position = \array_search($command, $words, true);

        return new self(($position === false) ? [] : \array_slice($words, $position + 1));
    }
}
