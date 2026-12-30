<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

/**
 * What a command was called with, whichever console it came from. What was not given has the default of the
 * command's description.
 */
class Input
{
    /**
     * @param array<string, string|list<string>> $arguments By name; only those that were given
     * @param array<string, string|bool|list<string>> $options By name without dashes; only those that were given
     * @param bool $isInteractive Whether somebody is there to answer a question
     * @param list<string> $typedArguments For a command that takes anything: the words as they were typed
     * @param array<string, string|true> $typedOptions For a command that takes anything: `--all` is true
     */
    public function __construct(
        protected Description $command,
        protected array $arguments = [],
        protected array $options = [],
        protected bool $isInteractive = false,
        protected array $typedArguments = [],
        protected array $typedOptions = [],
    ) {
    }

    /**
     * @return string '' when it was not given and has no default
     */
    public function getArgument(string $name): string
    {
        $value = $this->arguments[$name] ?? $this->command->getArguments()[$name]->default ?? '';

        return \is_array($value) ? \implode(' ', $value) : $value;
    }

    /**
     * @return list<string> The words of the last argument (Description::moreArguments())
     */
    public function getArguments(string $name): array
    {
        $value = $this->arguments[$name] ?? [];

        return \is_array($value) ? $value : [$value];
    }

    /**
     * Whether a flag was given.
     */
    public function isOn(string $name): bool
    {
        $value = $this->options[$name] ?? false;

        return $value !== false && $value !== [];
    }

    /**
     * @return string|null null when it was not given and has no default
     */
    public function getOption(string $name): ?string
    {
        $value = $this->options[$name] ?? $this->command->getOptions()[$name]->default ?? null;

        if (\is_array($value)) {
            return \implode(',', $value);
        }

        return \is_bool($value) ? null : $value;
    }

    /**
     * @return string '' when it was not given and has no default
     */
    public function getText(string $name): string
    {
        return $this->getOption($name) ?? '';
    }

    /**
     * @return list<string> The values of a list option, as they were given
     */
    public function getList(string $name): array
    {
        $value = $this->options[$name] ?? [];

        if (!\is_array($value)) {
            $value = \is_string($value) ? [$value] : [];
        }

        return \array_values(\array_filter($value, static fn (string $one): bool => $one !== ''));
    }

    /**
     * @return list<string> The values of a list option whose values have no commas: repeated and separated by commas
     */
    public function getWords(string $name): array
    {
        $words = \array_map('trim', \explode(',', \implode(',', $this->getList($name))));

        return \array_values(\array_filter($words, static fn (string $word): bool => $word !== ''));
    }

    /**
     * @param string $what What the option takes, for the message: `--product takes a product id.`
     * @return int|null null when it was not given and has no default
     * @throws WrongInput When it is no whole number, 0 or more
     */
    public function getWholeNumber(string $name, string $what = 'a number'): ?int
    {
        $value = $this->getOption($name);

        if ($value === null) {
            return null;
        }

        if (!\ctype_digit($value)) {
            throw new WrongInput('--' . $name . ' takes ' . $what . '.');
        }

        return (int) $value;
    }

    /**
     * The same for an option with a default.
     *
     * @throws WrongInput
     */
    public function getCount(string $name, int $atLeast = 0): int
    {
        return \max($atLeast, $this->getWholeNumber($name) ?? $atLeast);
    }

    /**
     * How a list is to be printed (Description::formats()).
     *
     * @throws WrongInput
     */
    public function getFormat(): string
    {
        $format = $this->getOption('format') ?? 'table';

        if (!\in_array($format, Description::FORMATS, true)) {
            throw new WrongInput('--format takes ' . \implode(', ', Description::FORMATS) . '.');
        }

        return $format;
    }

    public function isInteractive(): bool
    {
        return $this->isInteractive;
    }

    /**
     * @return list<string>
     */
    public function getTypedArguments(): array
    {
        return $this->typedArguments;
    }

    /**
     * @return array<string, string|true>
     */
    public function getTypedOptions(): array
    {
        return $this->typedOptions;
    }
}
