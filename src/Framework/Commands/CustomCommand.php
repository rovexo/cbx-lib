<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use Rovexo\CbxCore\Api\Keys\CommandPermissions;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Console\CustomCommandRunner;
use Rovexo\CbxCore\Framework\Console\CustomCommands;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Throwable;

/**
 * Runs a command the store wrote in `cli/commands.php`, or lists them.
 */
class CustomCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:custom', 'Run, or list, the site\'s own commands from the customization layer')
            ->optionalArgument('command_name', 'The custom command to run. Omit to list what this site has installed.')
            ->moreArguments('args', 'Positional arguments passed through to the custom command.')
            ->takesAnything()
            ->usage('[<command_name>] [<args>...] [--<field>=<value>]')
            ->needs(CommandPermissions::ASKS_ITSELF)
            ->help(<<<'HELP'
The <info>%command.name%</info> command runs commands this SITE defines, not ones CBX ships. They live in one file in the upgrade-safe customization layer:

  <comment>%customization%/cli/commands.php</comment>

which returns an array of definitions (name => callback/shortdesc/synopsis). See <comment>docs/customization/com_configbox_custom_cli_commands.md</comment> of the component for the contract.

  <info>%command.full_name%</info>   list what is installed
  <info>%custom order-export% 30 --format=csv</info>   run one

Options are passed through to the callback untouched, so a custom command may define any it likes; they are not declared here and the console does not validate them.

A broken commands file breaks ONLY this command — the stock suite, including <comment>configbox:migrate</comment>, keeps working. Exit codes are passed through for cron and deploy scripts.

Exit codes:
  <info>0</info>  the custom command succeeded, or the list is printed
  <info>1</info>  the commands file could not be loaded, there is no such custom command, or it stopped with an error
  <info>other</info>  any other code is the custom command's own
HELP);
    }

    public function __construct(
        protected CustomCommands $commands,
        protected CustomCommandRunner $runner,
        protected CommandLine $commandLine,
        protected Paths $paths,
    ) {
    }

    public function run(Input $input, Output $output): int
    {
        // A mistake in the store's file breaks the store's commands and nothing else
        try {
            $commands = $this->commands->getAll();
        } catch (Throwable $e) {
            $output->error('The custom CLI commands file could not be loaded (' . $this->commands->getFile() . '): ' . $e->getMessage());

            return self::FAILED;
        }

        $arguments = $input->getTypedArguments();
        $name = \array_shift($arguments);

        if ($name === null) {
            $this->list($commands, $output);

            return self::DONE;
        }

        if (!isset($commands[$name])) {
            $output->error('No custom command "' . $name . '". Available: ' . (\implode(', ', \array_keys($commands)) ?: '(none installed)') . '.');

            return self::FAILED;
        }

        try {
            return $this->runner->run($commands[$name], $arguments, $input->getTypedOptions());
        } catch (Throwable $e) {
            $output->error('Custom command "' . $name . '" failed: ' . $e->getMessage());

            return self::FAILED;
        }
    }

    /**
     * @param array<string, array{shortdesc: string, synopsis: string}> $commands
     */
    protected function list(array $commands, Output $output): void
    {
        if ($commands === []) {
            $output->note('No custom CLI commands are installed - there is no ' . $this->commands->getFile() . '.');
            $output->text('A developer can add site-specific commands there; see ' . $this->paths->getComponentDir() . '/docs/customization/com_configbox_custom_cli_commands.md.');

            return;
        }

        $rows = [];

        foreach ($commands as $name => $command) {
            $rows[] = [$this->commandLine->writeCustom($name, $command['synopsis']), $command['shortdesc']];
        }

        $output->table(['command' => 'Command', 'description' => 'Description'], $rows);
    }
}
