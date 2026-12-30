<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

use Rovexo\CbxCore\Api\Keys\CommandPermissions;
use Throwable;

/**
 * A command of the store's `cli/commands.php` under a name of its own: `configbox:custom:<name>`, in the list of
 * commands and with a help.
 *
 * @phpstan-import-type Definition from CustomCommands
 */
class DeclaredCustomCommand extends Command
{
    public const PREFIX = 'configbox:custom:';

    public function __construct(
        protected CustomCommands $commands,
        protected CustomCommandRunner $runner,
        protected string $name = '',
    ) {
    }

    public static function describe(): Description
    {
        return Description::of(self::PREFIX, 'A custom command from this site\'s customization layer')->takesAnything();
    }

    /**
     * @param Definition $definition
     */
    public static function describeDefinition(array $definition): Description
    {
        $help = ($definition['synopsis'] !== '') ? '%command.full_name% ' . $definition['synopsis'] . "\n\n" : '';
        $help .= ($definition['longdesc'] !== '') ? $definition['longdesc'] . "\n\n" : '';

        return Description::of(
            self::PREFIX . $definition['name'],
            ($definition['shortdesc'] !== '') ? $definition['shortdesc'] : 'A custom command from this site\'s customization layer'
        )
            ->moreArguments('args', 'Arguments passed through to the custom command.')
            ->takesAnything()
            ->usage($definition['synopsis'])
            // The command asks for its permission itself: with the definition at hand
            ->needs(CommandPermissions::ASKS_ITSELF)
            ->help($help . <<<'HELP'
Exit codes:
  <info>0</info>  the command succeeded
  <info>1</info>  it stopped with an error, or a missing argument
  <info>other</info>  any other code is the command's own
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        try {
            $definition = $this->commands->getAll()[$this->name] ?? null;

            if ($definition === null) {
                throw new WrongInput('it is not in ' . $this->commands->getFile() . ' any more');
            }

            return $this->runner->run($definition, $input->getTypedArguments(), $input->getTypedOptions());
        } catch (Throwable $failure) {
            $output->error('Custom command "' . $this->name . '" failed: ' . $failure->getMessage());

            return self::FAILED;
        }
    }
}
