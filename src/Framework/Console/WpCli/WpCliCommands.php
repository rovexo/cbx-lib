<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console\WpCli;

use Closure;
use Rovexo\CbxCore\Framework\Console\Argument;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Console\CommandList;
use Rovexo\CbxCore\Framework\Console\CustomCommands;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Entry;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Option;
use Rovexo\CbxCore\Framework\Console\Runner;
use Rovexo\CbxCore\Framework\Console\TypedWords;
use Throwable;
use WP_CLI;

/**
 * All commands for WP-CLI, which wants them when the plugin is loaded: before `init`, and so before CBX starts.
 *
 *     if (defined('WP_CLI') && WP_CLI) {
 *         require_once $componentDir . '/src/autoload.php';
 *         $commands = new WpCliCommands($customizationDir, static fn () => configbox_init_kenedo(), $commandLine);
 *         $commands->holdUpdatesBack(WP_CLI::get_runner()->arguments, $_SERVER['argv']);
 *         $commands->register();
 *     }
 *
 * The start is the plugin's own, which `init` calls too: it does nothing when CBX is there already.
 *
 * WHAT WP-CLI HAS OTHERWISE. The names (WpCliCommandLine). A list option is given with commas, because of a repeated
 * option only the last one arrives. `--json` is always read as `--format=json`: a command's flag --json is declared
 * and read that way. An option of WP-CLI's own name gets `cb-` in front (`--cb-user`). A command that asks for
 * confirmation takes `--yes`.
 */
class WpCliCommands
{
    protected CommandList $list;

    protected CustomCommands $customCommands;

    protected Runner $runner;

    protected CommandLine $commandLine;

    /**
     * @param string $customizationDir The store's customization folder; it need not exist
     * @param Closure(): void $start Starts CBX with the host. `init` has usually done it by then.
     */
    public function __construct(string $customizationDir, Closure $start, CommandLine $commandLine = new WpCliCommandLine())
    {
        $this->commandLine = $commandLine->withCustomizationDir($customizationDir);
        $this->list = new CommandList($customizationDir);
        $this->customCommands = new CustomCommands($customizationDir);
        $this->runner = new Runner($start, $this->commandLine, $this->customCommands);
    }

    public function register(): void
    {
        foreach ([...\array_values($this->list->getAll()), ...$this->getCustomEntries()] as $entry) {
            WP_CLI::add_command(
                $this->commandLine->getNameOf($entry->getName()),
                fn (array $arguments, array $options) => $this->run($entry, $arguments, $options),
                $this->describe($entry->description)
            );
        }
    }

    /**
     * Whether the updates of the database that wait may be applied when CBX starts for this call. `init` starts CBX
     * before the command runs, so the plugin has to know it when it is loaded.
     *
     * @param array<mixed> $words What WP-CLI read as the command and its arguments: `['configbox', 'migrate']`
     * @param array<mixed> $argv PHP's command line, for the options
     * @return bool True also for a call that is none of ours
     */
    public function mayRunUpdates(array $words, array $argv): bool
    {
        $words = \array_values(\array_filter($words, '\\is_string'));

        foreach ($this->list->getAll() as $entry) {
            $name = \explode(' ', $this->commandLine->getNameOf($entry->getName()));

            if (\array_slice($words, 0, \count($name)) === $name) {
                $options = new TypedWords(\array_values(\array_filter($argv, '\\is_string')));

                return $entry->description->runsUpdates(new Input($entry->description, [], $options->options));
            }
        }

        return true;
    }

    /**
     * Says before `init` that this call applies no updates, when it does not.
     *
     * @param array<mixed> $words
     * @param array<mixed> $argv
     */
    public function holdUpdatesBack(array $words, array $argv): void
    {
        if (!$this->mayRunUpdates($words, $argv) && !\defined('CB_SUPPRESS_AUTO_UPDATES')) {
            \define('CB_SUPPRESS_AUTO_UPDATES', true);
        }
    }

    /**
     * The third argument of WP_CLI::add_command().
     *
     * @return array{shortdesc: string, longdesc: string, synopsis: string|list<array<string, mixed>>}
     */
    public function describe(Description $command): array
    {
        return [
            'shortdesc' => $command->getSummary(),
            'longdesc' => $this->writeHelp($command),
            'synopsis' => $command->doesTakeAnything() ? $this->describeAnything($command) : $this->describeInput($command),
        ];
    }

    /**
     * @param array<mixed> $arguments
     * @param array<mixed> $options
     */
    protected function run(Entry $entry, array $arguments, array $options): void
    {
        $output = new WpCliOutput(isset($options['yes']));
        $problem = $this->findUnknown($entry->description, $arguments, $options);

        if ($problem !== '') {
            $output->error($problem);
            WP_CLI::halt(Command::FAILED);

            return;
        }

        $code = $this->runner->run($entry, $this->read($entry->description, $arguments, $options), $output);

        if ($code !== 0) {
            WP_CLI::halt($code);
        }
    }

    /**
     * WP-CLI checks what was typed only for a command that takes something. Its own options (`--debug`, `--path`) are
     * not among these: it takes them away before.
     *
     * @param array<mixed> $arguments
     * @param array<mixed> $options
     * @return string What is wrong, in WP-CLI's words; '' when nothing is
     */
    protected function findUnknown(Description $command, array $arguments, array $options): string
    {
        if ($command->doesTakeAnything()) {
            return '';
        }

        $isEndless = \array_filter($command->getArguments(), static fn (Argument $argument): bool => $argument->isList) !== [];
        $tooMany = $isEndless ? [] : \array_slice($arguments, \count($command->getArguments()));

        if ($tooMany !== []) {
            return 'Too many positional arguments: ' . \implode(' ', \array_map($this->toText(...), $tooMany));
        }

        $known = \array_map(static fn (array $part): mixed => $part['name'] ?? '', $this->describeInput($command));
        $unknown = \array_filter(\array_map('strval', \array_keys($options)), static fn (string $name): bool => !\in_array($name, $known, true));

        return ($unknown === []) ? '' : "Parameter errors:\n " . \implode("\n ", \array_map(static fn (string $name): string => 'unknown --' . $name . ' parameter', $unknown));
    }

    /**
     * @param array<mixed> $arguments
     * @param array<mixed> $options
     */
    protected function read(Description $command, array $arguments, array $options): Input
    {
        $words = \array_values(\array_map($this->toText(...), $arguments));

        if ($command->doesTakeAnything()) {
            $typed = [];

            foreach ($options as $name => $value) {
                $typed[(string) $name] = ($value === true) ? true : $this->toText($value);
            }

            return new Input($command, [], [], $this->isInteractive(), $words, $typed);
        }

        $byName = [];

        foreach ($command->getArguments() as $name => $argument) {
            if ($argument->isList) {
                $byName[$name] = $words;
            } elseif ($words !== []) {
                $byName[$name] = \array_shift($words);
            }
        }

        return new Input($command, $byName, $this->readOptions($command, $options), $this->isInteractive());
    }

    /**
     * @param array<mixed> $options
     * @return array<string, string|bool|list<string>>
     */
    protected function readOptions(Description $command, array $options): array
    {
        $read = [];

        foreach ($command->getOptions() as $name => $option) {
            if ($this->isJsonFlag($option)) {
                $read[$name] = ($options['format'] ?? '') === 'json';

                continue;
            }

            $value = $options[$this->commandLine->getOptionName($name)] ?? null;

            if ($value === null) {
                continue;
            }

            $read[$name] = match ($option->kind) {
                // --no-dry-run arrives as false
                Option::FLAG => $value !== false,
                Option::VALUE => $this->toText($value),
                Option::LIST => \array_values(\array_filter(\array_map('trim', \explode(',', $this->toText($value))), static fn (string $one): bool => $one !== '')),
            };
        }

        return $read;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function describeInput(Description $command): array
    {
        $parts = [];

        foreach ($command->getArguments() as $argument) {
            $parts[] = $this->describeArgument($argument);
        }

        foreach ($command->getOptions() as $option) {
            $parts[] = $this->describeOption($option);
        }

        // Every command takes it: scripts give it to be sure, also where nothing is asked
        $parts[] = [
            'type' => 'flag',
            'name' => 'yes',
            'description' => $command->doesConfirm() ? 'Answer yes to the confirmation prompt.' : 'Accepted for scripts; this command asks nothing.',
            'optional' => true,
        ];

        return $parts;
    }

    /**
     * @return array<string, mixed>
     */
    protected function describeArgument(Argument $argument): array
    {
        $part = [
            'type' => 'positional',
            'name' => $argument->name,
            'description' => $this->writeText($argument->text),
            'optional' => !$argument->isRequired,
            'repeating' => $argument->isList,
        ];

        return ($argument->default !== null) ? $part + ['default' => $argument->default] : $part;
    }

    /**
     * @return array<string, mixed>
     */
    protected function describeOption(Option $option): array
    {
        if ($this->isJsonFlag($option)) {
            return ['type' => 'assoc', 'name' => 'format', 'description' => $this->writeText('json: ' . $option->text), 'optional' => true];
        }

        $part = [
            'type' => ($option->kind === Option::FLAG) ? 'flag' : 'assoc',
            'name' => $this->commandLine->getOptionName($option->name),
            'description' => $this->writeText($option->text) . (($option->kind === Option::LIST) ? ' Several are separated by commas.' : ''),
            'optional' => true,
        ];

        if ($option->kind !== Option::FLAG) {
            $part['value'] = ['optional' => false, 'name' => $option->getPlaceholder()];
        }

        return ($option->default !== null) ? $part + ['default' => $option->default] : $part;
    }

    protected function describeAnything(Description $command): string
    {
        return $command->getUsage();
    }

    protected function isJsonFlag(Option $option): bool
    {
        return $option->name === 'json' && $option->kind === Option::FLAG;
    }

    /**
     * In a WP-CLI help a line that starts with `## ` is a heading.
     */
    protected function writeHelp(Description $command): string
    {
        return (string) \preg_replace('/^Exit codes:$/m', "## EXIT CODES\n", $this->commandLine->writeHelp($command));
    }

    protected function writeText(string $text): string
    {
        return ($this->commandLine instanceof WpCliCommandLine) ? $this->commandLine->useOwnNames($text) : $text;
    }

    protected function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    protected function isInteractive(): bool
    {
        return \function_exists('posix_isatty') && @\posix_isatty(STDIN);
    }

    /**
     * What the store wrote in `cli/commands.php`, read before CBX has started as it always was on WordPress. A mistake
     * in it is said by `wp configbox custom status`.
     *
     * @return list<Entry>
     */
    protected function getCustomEntries(): array
    {
        try {
            $entries = $this->customCommands->getEntries();
        } catch (Throwable) {
            return [];
        }

        foreach ($this->commandLine->getReservedCustomNames() as $name) {
            unset($entries['configbox:custom:' . $name]);
        }

        return \array_values($entries);
    }
}
