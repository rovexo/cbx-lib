<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

use Rovexo\CbxCore\Cbx;

/**
 * A command in the list: what it is called and takes, and how to make it when it is run.
 */
class Entry
{
    /**
     * @param class-string<Command> $class
     * @param array<string, mixed> $arguments For the constructor: what the container cannot know
     */
    public function __construct(
        public readonly Description $description,
        protected string $class,
        protected array $arguments = [],
    ) {
    }

    public function getName(): string
    {
        return $this->description->getName();
    }

    /**
     * Once CBX has started.
     */
    public function make(): Command
    {
        return Cbx::make($this->class, $this->arguments);
    }
}
