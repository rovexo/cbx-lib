<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

use Rovexo\CbxCore\Framework\Console\WpCli\WpCliCommandLine;
use Rovexo\CbxCore\Framework\Container;
use Rovexo\CbxCore\Framework\Platform\Host;

/**
 * How the host's console is called and where the store's own commands are, for whoever asks outside of a console: a
 * text in the back office that names a command to run.
 *
 * They are defaults (`Container::bindDefault()`). A host with another console brings its own CommandLine in
 * Host::getServices(); on a console the one that runs is set in their place (Runner::start()).
 */
class ConsoleDefaults
{
    public static function register(Container $container, Host $host): void
    {
        $container->factoryDefault(CommandLine::class, static fn (): CommandLine => match ($host->getName()) {
            // By name, until these two bring their own. A host that does not say it has its commands named alone
            'wordpress' => new WpCliCommandLine(),
            'magento2' => new CommandLine('php bin/magento'),
            default => new CommandLine(),
        });
        $container->factoryDefault(CustomCommands::class, static fn (): CustomCommands => new CustomCommands($host->getCustomizationDir()));
    }
}
