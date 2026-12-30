<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

use Closure;
use ConfigboxCliHelper;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Runtime;
use Throwable;

/**
 * Runs a command, the same way on every host: starts CBX, asks whether the licence and the key allow it, makes the
 * command and gives back its exit code.
 *
 * The adapter of a console makes one and keeps it for all commands. It exists before CBX has started, so it takes
 * its parts from the adapter and not from the container.
 */
class Runner
{
    /**
     * @param Closure(): void $start Starts CBX (`Cbx::boot(new MyHost())`). Called for every command, also when CBX has
     *                               started already.
     * @param CustomCommands $customCommands The store's `cli/commands.php`: the object that listed them
     */
    public function __construct(
        protected Closure $start,
        protected CommandLine $commandLine,
        protected CustomCommands $customCommands,
    ) {
    }

    public function getCommandLine(): CommandLine
    {
        return $this->commandLine;
    }

    /**
     * @return int The exit code. Nothing a command throws gets out of here.
     */
    public function run(Entry $entry, Input $input, Output $output): int
    {
        try {
            $this->start($entry->description->runsUpdates($input));

            return $this->getRefusal($entry->description, $output) ?? $entry->make()->run($input, $output);
        } catch (WrongInput $mistake) {
            $output->error($mistake->getMessage());
        } catch (Throwable $failure) {
            $this->tell($failure, $output);
        }

        return Command::FAILED;
    }

    /**
     * Starts CBX for a console.
     *
     * @param bool $withUpdates Whether updates of the database that wait are applied. Only the first start in a
     *                          process decides.
     */
    public function start(bool $withUpdates): void
    {
        // Said before the start. The component does not read PHP's SAPI for it.
        Runtime::declare(console: true, trusted: true);

        if (!$withUpdates) {
            Runtime::applyUpdatesAtBoot(false);

            // Read by old start code of the hosts and by stores' observers
            if (!\defined('CB_SUPPRESS_AUTO_UPDATES')) {
                \define('CB_SUPPRESS_AUTO_UPDATES', true);
            }
        }

        ($this->start)();

        Cbx::container()->set(CommandLine::class, $this->commandLine);
        Cbx::container()->set(CustomCommands::class, $this->customCommands);
    }

    /**
     * @return int|null The exit code of a refusal; null when the command may run. From here on it acts as its key.
     */
    protected function getRefusal(Description $command, Output $output): ?int
    {
        $refusal = ConfigboxCliHelper::getAddonRefusal($command->getName());

        if ($refusal !== null) {
            $output->errorLine($refusal);

            return Command::ADDON_MISSING;
        }

        $refusal = ConfigboxCliHelper::getKeyRefusal($command->getName());

        if ($refusal !== null) {
            $output->errorLine($refusal);

            return Command::KEY_REFUSED;
        }

        return null;
    }

    protected function tell(Throwable $failure, Output $output): void
    {
        $output->error($failure->getMessage() !== '' ? $failure->getMessage() : $failure::class);

        if ($output->isVerbose()) {
            $output->text($failure::class . ' in ' . $failure->getFile() . ':' . $failure->getLine());
            $output->text($failure->getTraceAsString());
        }

        try {
            KLog::logException($failure);
        } catch (Throwable) {
            // CBX did not start: there is no log yet
        }
    }
}
