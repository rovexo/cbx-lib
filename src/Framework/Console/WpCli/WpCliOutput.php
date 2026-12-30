<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console\WpCli;

use Rovexo\CbxCore\Framework\Console\Output;
use WP_CLI;

/**
 * Prints with WP-CLI. No headings over the output, as for WP-CLI's own commands. error() does not end the command:
 * the exit code comes from the command.
 */
class WpCliOutput extends Output
{
    protected ?object $progress = null;

    /**
     * @param bool $isConfirmed Whether --yes was given
     */
    public function __construct(protected bool $isConfirmed = false)
    {
    }

    public function title(string $text): void
    {
    }

    public function section(string $text): void
    {
        WP_CLI::log($text);
    }

    public function text(string $text): void
    {
        WP_CLI::log($text);
    }

    public function success(string $text): void
    {
        WP_CLI::success($text);
    }

    public function note(string $text): void
    {
        WP_CLI::log($text);
    }

    public function warning(string $text): void
    {
        WP_CLI::warning($text);
    }

    public function error(string $text): void
    {
        WP_CLI::error($text, false);
    }

    public function newLine(): void
    {
        WP_CLI::log('');
    }

    public function data(string $text): void
    {
        WP_CLI::line($text);
    }

    public function errorLine(string $text): void
    {
        \fwrite(STDERR, $text . PHP_EOL);
    }

    /**
     * On a screen WP-CLI draws a table that fits it. For a program it prints a row per line with tabs between; a line
     * break in a value would cost the rest of that value there.
     */
    public function table(array $headings, array $rows, array $wrapAt = []): void
    {
        $names = [];

        foreach ($headings as $name => $heading) {
            $names[] = \is_string($name) ? $name : $heading;
        }

        if ($this->isReadByProgram()) {
            $rows = \array_map(static fn (array $row): array => (array) \preg_replace('/\s*[\r\n]+\s*/', '; ', $row), $rows);
        }

        \WP_CLI\Utils\format_items('table', \array_map(static fn (array $row): array => \array_combine($names, $row), $rows), $names);
    }

    /**
     * Asked the way WP-CLI asks for its tables: STDOUT is no terminal, or SHELL_PIPE says so.
     */
    public function isReadByProgram(): bool
    {
        return \cli\Shell::isPiped();
    }

    public function startProgress(int $steps): void
    {
        $this->progress = \WP_CLI\Utils\make_progress_bar('', $steps);
    }

    public function advanceProgress(): void
    {
        if ($this->progress !== null && \method_exists($this->progress, 'tick')) {
            $this->progress->tick();
        }
    }

    public function endProgress(): void
    {
        if ($this->progress !== null && \method_exists($this->progress, 'finish')) {
            $this->progress->finish();
        }

        $this->progress = null;
    }

    public function confirm(string $question, bool $default): bool
    {
        if ($this->isConfirmed) {
            return true;
        }

        if (!\function_exists('posix_isatty') || !@\posix_isatty(STDIN)) {
            return $default;
        }

        \fwrite(STDOUT, $question . ' [y/n] ');

        return \strtolower(\trim((string) \fgets(STDIN))) === 'y';
    }

    public function askHidden(string $question): string
    {
        \fwrite(STDERR, $question . ' (not shown): ');
        \cli\Shell::hide(true);

        try {
            return (string) \fgets(STDIN);
        } finally {
            \cli\Shell::hide(false);
            \fwrite(STDERR, "\n");
        }
    }

    public function isVerbose(): bool
    {
        return (bool) WP_CLI::get_config('debug');
    }
}
