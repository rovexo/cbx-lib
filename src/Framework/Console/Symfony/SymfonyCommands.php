<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console\Symfony;

use Closure;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Console\CommandList;
use Rovexo\CbxCore\Framework\Console\CustomCommands;
use Rovexo\CbxCore\Framework\Console\Entry;
use Rovexo\CbxCore\Framework\Console\Runner;
use Throwable;

/**
 * All commands for a console made of Symfony's classes. A host needs this and nothing else:
 *
 *     require_once $componentDir . '/src/autoload.php';
 *
 *     $commands = new SymfonyCommands(
 *         $customizationDir,
 *         static fn () => Cbx::boot(new MyHost()),
 *         new CommandLine('php artisan', [PHP_BINARY, base_path('artisan')], base_path())
 *     );
 *     $console->addCommands($commands->getAllFor($_SERVER['argv']));
 *
 * WHAT STARTS CBX. Consoles of this kind make every command on every call, also for `setup:upgrade` of Magento, when
 * nothing of CBX can run. Making the commands therefore asks nothing of CBX and never starts it: getAll() and
 * getEntries() read descriptions. The one exception is the store's `cli/commands.php`, which has always been read
 * with CBX running on these consoles. getAllFor() and getEntriesFor() read it, and start CBX for it, only when the
 * call can be about a command of that file: the console without a command, `list`, `configbox:custom:...`.
 *
 * SYMFONY'S VERSIONS. The classes here work with symfony/console 5.4 to 8.x and are checked with
 * tests/php/tools/symfony-versions.php. They use no `$defaultName` and no attributes, and leave adding the commands
 * to the host, because Application::add() became addCommand() (addCommands() is in all versions).
 */
class SymfonyCommands
{
    protected CommandList $list;

    protected CustomCommands $customCommands;

    protected Runner $runner;

    protected SymfonyConsole $console;

    /**
     * @param string $customizationDir The store's customization folder; it need not exist
     * @param Closure(): void $start Starts CBX with the host
     */
    public function __construct(string $customizationDir, Closure $start, CommandLine $commandLine)
    {
        $this->list = new CommandList($customizationDir);
        $this->customCommands = new CustomCommands($customizationDir);
        $this->runner = new Runner($start, $commandLine->withCustomizationDir($customizationDir), $this->customCommands);
        $this->console = new SymfonyConsole($this->runner);
    }

    public function getConsole(): SymfonyConsole
    {
        return $this->console;
    }

    /**
     * The component's commands and the store's command classes. Starts nothing.
     *
     * @return list<SymfonyCommand>
     */
    public function getAll(): array
    {
        return $this->wrap($this->getEntries());
    }

    /**
     * The same and what the store wrote in `cli/commands.php`, when the call can be about that.
     *
     * @param array<mixed> $argv PHP's `$_SERVER['argv']`
     * @return list<SymfonyCommand>
     */
    public function getAllFor(array $argv): array
    {
        return $this->wrap($this->getEntriesFor($argv));
    }

    /**
     * The same as getAll() before they are Symfony's, for a host whose console has a command class of its own.
     *
     * @return list<Entry>
     */
    public function getEntries(): array
    {
        return \array_values($this->list->getAll());
    }

    /**
     * @param array<mixed> $argv
     * @return list<Entry>
     */
    public function getEntriesFor(array $argv): array
    {
        return $this->isAboutCustomCommands($argv) ? [...$this->getEntries(), ...$this->getCustomEntries()] : $this->getEntries();
    }

    /**
     * Symfony takes shortened names (`conf:cus:order-export`), so the parts are compared from their beginning.
     *
     * @param array<mixed> $argv
     */
    protected function isAboutCustomCommands(array $argv): bool
    {
        $words = \array_filter(\array_slice($argv, 1), static fn (mixed $word): bool => \is_string($word) && !\str_starts_with($word, '-'));

        if ($words === [] || \array_intersect($words, ['list', '_complete']) !== []) {
            return true;
        }

        foreach ($words as $word) {
            $parts = \explode(':', $word);

            if (\count($parts) === 3 && $parts[0] !== '' && $parts[1] !== '' && \str_starts_with('configbox', $parts[0]) && \str_starts_with('custom', $parts[1])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<Entry> $entries
     * @return list<SymfonyCommand>
     */
    protected function wrap(array $entries): array
    {
        return \array_map(fn (Entry $entry): SymfonyCommand => new SymfonyCommand($entry, $this->console), $entries);
    }

    /**
     * What the store wrote in `cli/commands.php`.
     *
     * A mistake in that file costs the store its own commands and nothing else, and is not said here: the console is
     * still being put together, and a line now would spoil `list --format=json`. `configbox:custom` says it in full.
     *
     * @return list<Entry>
     */
    protected function getCustomEntries(): array
    {
        if (!$this->customCommands->hasFile()) {
            return [];
        }

        try {
            $this->runner->start(false);

            return \array_values($this->customCommands->getEntries());
        } catch (Throwable) {
            return [];
        }
    }
}
