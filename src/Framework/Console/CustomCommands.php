<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

use Rovexo\CbxCore\Framework\ProcessScoped;
use RuntimeException;
use Throwable;

/**
 * The commands a store writes in `<customization>/cli/commands.php`: one file that returns an array of definitions,
 * the same on every host. The contract is in docs/customization/com_configbox_custom_cli_commands.md.
 *
 *     return [
 *         'order-export' => [
 *             'shortdesc' => 'Exports the orders of the last days',
 *             'synopsis' => '<days> [--format=<format>]',
 *             'longdesc' => 'What --help prints',
 *             'permission' => 'orders:view',
 *             'callback' => function (array $args, array $options) { ... return 0; },
 *         ],
 *     ];
 *
 * The file is read once per process, because it may declare functions: whoever lists the commands before the start
 * hands the same object on to the command that runs (Runner). What went wrong with the file is said again to
 * whoever asks next.
 *
 * @phpstan-type Definition array{name: string, shortdesc: string, synopsis: string, longdesc: string, permission: string, callback: callable}
 */
class CustomCommands implements ProcessScoped
{
    public const FILE = '/cli/commands.php';

    /** @var array<string, Definition>|null */
    protected ?array $commands = null;

    protected ?Throwable $failure = null;

    /**
     * @param string $customizationDir The store's customization folder, without a slash at its end
     */
    public function __construct(protected string $customizationDir)
    {
    }

    public function getFile(): string
    {
        return $this->customizationDir . self::FILE;
    }

    public function hasFile(): bool
    {
        return $this->customizationDir !== '' && \is_file($this->getFile());
    }

    /**
     * @return array<string, Definition> By name, in the file's order; empty without a file
     * @throws Throwable When the file breaks the contract, or what the file itself throws
     */
    public function getAll(): array
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        if ($this->commands === null) {
            try {
                $this->commands = $this->hasFile() ? $this->check($this->read()) : [];
            } catch (Throwable $failure) {
                $this->failure = $failure;

                throw $failure;
            }
        }

        return $this->commands;
    }

    /**
     * The same as entries for a console, each under its own name (`configbox:custom:order-export`).
     *
     * @return array<string, Entry>
     * @throws Throwable
     */
    public function getEntries(): array
    {
        $entries = [];

        foreach ($this->getAll() as $name => $definition) {
            $description = DeclaredCustomCommand::describeDefinition($definition);
            $entries[$description->getName()] = new Entry($description, DeclaredCustomCommand::class, ['name' => $name]);
        }

        return $entries;
    }

    protected function read(): mixed
    {
        return include $this->getFile();
    }

    /**
     * @return array<string, Definition>
     */
    protected function check(mixed $definitions): array
    {
        $file = $this->getFile();

        if (!\is_array($definitions)) {
            throw new RuntimeException('The custom CLI commands file "' . $file . '" must return an array of command definitions, got '
                . \gettype($definitions) . '. See docs/customization/com_configbox_custom_cli_commands.md for the contract.');
        }

        $commands = [];

        foreach ($definitions as $name => $definition) {
            if (!\is_string($name) || \preg_match('/^[a-z0-9][a-z0-9\-]*$/', $name) !== 1) {
                throw new RuntimeException('Invalid custom CLI command name ' . \var_export($name, true) . ' in "' . $file
                    . '". Names must be lowercase letters, digits and hyphens (e.g. "order-export").');
            }

            if (!\is_array($definition)) {
                throw new RuntimeException('The definition of custom CLI command "' . $name . '" in "' . $file
                    . '" must be an array, got ' . \gettype($definition) . '.');
            }

            $callback = $definition['callback'] ?? null;

            if (!\is_callable($callback)) {
                throw new RuntimeException('Custom CLI command "' . $name . '" in "' . $file . '" has no callable \'callback\'.');
            }

            $commands[$name] = [
                'name' => $name,
                'shortdesc' => $this->toText($definition['shortdesc'] ?? ''),
                'synopsis' => $this->toText($definition['synopsis'] ?? ''),
                'longdesc' => $this->toText($definition['longdesc'] ?? ''),
                'permission' => $this->toText($definition['permission'] ?? ''),
                'callback' => $callback,
            ];
        }

        return $commands;
    }

    protected function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
