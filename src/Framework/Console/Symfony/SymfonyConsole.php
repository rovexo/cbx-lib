<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console\Symfony;

use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Entry;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Option;
use Rovexo\CbxCore\Framework\Console\Runner;
use Rovexo\CbxCore\Framework\Console\TypedWords;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Between CBX's commands and a console made of Symfony's classes (symfony/console 5.4 and later): the definition of
 * arguments and options, what was typed, and the output.
 *
 * bin/magento and Laravel take Symfony's own command class: SymfonyCommand uses this. Joomla has a command class of
 * its own; the one in its console plugin uses this too.
 */
class SymfonyConsole
{
    public function __construct(protected Runner $runner)
    {
    }

    public function getCommandLine(): CommandLine
    {
        return $this->runner->getCommandLine();
    }

    public function getDefinition(Description $command): InputDefinition
    {
        $definition = new InputDefinition();

        foreach ($command->getArguments() as $argument) {
            $mode = $argument->isRequired ? InputArgument::REQUIRED : InputArgument::OPTIONAL;
            $definition->addArgument(new InputArgument(
                $argument->name,
                $argument->isList ? ($mode | InputArgument::IS_ARRAY) : $mode,
                $argument->text,
                $argument->isList ? [] : $argument->default
            ));
        }

        foreach ($command->getOptions() as $option) {
            $definition->addOption(new InputOption(
                $option->name,
                ($option->shortcut !== '') ? $option->shortcut : null,
                match ($option->kind) {
                    Option::FLAG => InputOption::VALUE_NONE,
                    Option::VALUE => InputOption::VALUE_REQUIRED,
                    Option::LIST => InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                },
                $option->text,
                match ($option->kind) {
                    Option::FLAG => null,
                    Option::VALUE => $option->default,
                    Option::LIST => [],
                }
            ));
        }

        return $definition;
    }

    /**
     * @return int The exit code
     */
    public function run(Entry $entry, InputInterface $input, OutputInterface $output): int
    {
        return $this->runner->run($entry, $this->read($entry->description, $input), new SymfonyOutput($input, $output));
    }

    protected function read(Description $command, InputInterface $input): Input
    {
        if ($command->doesTakeAnything()) {
            // From PHP's command line: Symfony's input refuses to tell of an option it was not told about
            $argv = $_SERVER['argv'] ?? [];
            $typed = TypedWords::after($command->getName(), \is_array($argv) ? $argv : []);

            return new Input($command, [], [], $input->isInteractive(), $typed->arguments, $typed->options);
        }

        $arguments = [];
        $options = [];

        foreach (\array_keys($command->getArguments()) as $name) {
            $value = $input->getArgument($name);

            if ($value !== null) {
                $arguments[$name] = \is_array($value) ? $this->toTexts($value) : $this->toText($value);
            }
        }

        foreach (\array_keys($command->getOptions()) as $name) {
            $value = $input->getOption($name);

            if ($value !== null) {
                $options[$name] = \is_array($value) ? $this->toTexts($value) : (\is_bool($value) ? $value : $this->toText($value));
            }
        }

        return new Input($command, $arguments, $options, $input->isInteractive());
    }

    protected function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param array<mixed> $values
     * @return list<string>
     */
    protected function toTexts(array $values): array
    {
        return \array_map($this->toText(...), \array_values($values));
    }
}
