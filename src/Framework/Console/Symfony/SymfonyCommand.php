<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console\Symfony;

use Rovexo\CbxCore\Framework\Console\Entry;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A command of CBX as a console of Symfony's takes it (bin/magento, Laravel). SymfonyCommands makes them.
 */
class SymfonyCommand extends Command
{
    public function __construct(protected Entry $entry, protected SymfonyConsole $console)
    {
        parent::__construct($entry->getName());

        $description = $entry->description;
        $this->setDescription($description->getSummary());
        $this->setHelp($console->getCommandLine()->writeHelp($description));
        $this->setDefinition($console->getDefinition($description));
        $this->setHidden($description->isHidden());

        if ($description->doesTakeAnything()) {
            $this->ignoreValidationErrors();
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return $this->console->run($this->entry, $input, $output);
    }
}
