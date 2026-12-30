<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

use Closure;

/**
 * What a command is called, what it takes and what it needs. Every host's console builds its own form of it from
 * this, before CBX has started: nothing here may ask the database, the settings or the texts.
 *
 *     return Description::of('configbox:payments:poll', 'Ask the payment providers how open payments ended')
 *         ->option('limit', 'Ask about at most this many payments in one run.', '50')
 *         ->needs('payments:manage')
 *         ->help('...');
 *
 * NAMES are written with colons. WP-CLI makes its own form of them (`wp configbox payments-poll`), and so do the
 * names in a help text.
 *
 * THE HELP may carry Symfony's marks (<info>, <comment>) and these: %command.full_name% is the whole call on this
 * host (`php cli/joomla.php configbox:payments:poll`), %command.name% the command's name.
 */
class Description
{
    /** The forms a list can be printed in */
    public const FORMATS = ['table', 'csv', 'json', 'yaml', 'count'];

    protected string $help = '';

    protected string $usage = '';

    protected string $permission = '';

    protected string $addon = '';

    protected bool $isHidden = false;

    protected bool $takesAnything = false;

    protected bool $confirms = false;

    /** @var bool|Closure(Input): bool */
    protected bool|Closure $runsUpdates = true;

    /** @var array<string, Argument> */
    protected array $arguments = [];

    /** @var array<string, Option> */
    protected array $options = [];

    final public function __construct(protected string $name, protected string $summary)
    {
    }

    /**
     * @param string $name With colons, starting with `cbx:` for a new one: `cbx:stock:import`
     * @param string $summary One line for the list of commands
     */
    public static function of(string $name, string $summary): static
    {
        return new static($name, $summary);
    }

    public function argument(string $name, string $text): static
    {
        $this->arguments[$name] = new Argument($name, $text);

        return $this;
    }

    public function optionalArgument(string $name, string $text, ?string $default = null): static
    {
        $this->arguments[$name] = new Argument($name, $text, false, false, $default);

        return $this;
    }

    /**
     * The words that are left; the last argument.
     */
    public function moreArguments(string $name, string $text): static
    {
        $this->arguments[$name] = new Argument($name, $text, false, true);

        return $this;
    }

    public function flag(string $name, string $text, string $shortcut = ''): static
    {
        $this->options[$name] = new Option($name, $text, Option::FLAG, null, $shortcut);

        return $this;
    }

    /**
     * @param string $placeholder What stands for the value in a usage: `tag` for `--language=<tag>`; '' for the name
     */
    public function option(string $name, string $text, ?string $default = null, string $shortcut = '', string $placeholder = ''): static
    {
        $this->options[$name] = new Option($name, $text, Option::VALUE, $default, $shortcut, $placeholder);

        return $this;
    }

    public function listOption(string $name, string $text, string $shortcut = '', string $placeholder = ''): static
    {
        $this->options[$name] = new Option($name, $text, Option::LIST, null, $shortcut, $placeholder);

        return $this;
    }

    /**
     * The option --format for a command that prints a list (Output::rows()).
     */
    public function formats(): static
    {
        return $this->option('format', 'How to print the list: ' . \implode(', ', self::FORMATS) . '.', 'table');
    }

    /**
     * The text under a command's help. A paragraph is one line, however long: each console breaks it where its own
     * screen ends. Lines that start with two spaces stay as they are.
     *
     * What depends on the host is asked of it: `%command.full_name%` (the call), `%call configbox:migrate%` (the call of
     * another command), `%custom order-export%` (of one of the store's), `%customization%` (the store's folder).
     */
    public function help(string $help): static
    {
        $this->help = $help;

        return $this;
    }

    /**
     * How the command is called, for one that takes anything: `<days> [--format=<format>]`.
     */
    public function usage(string $usage): static
    {
        $this->usage = $usage;

        return $this;
    }

    /**
     * @param string $permission What the key has to hold that the command runs with (`orders:view`), or one of the
     *                           constants of Api\Keys\CommandPermissions. Without one only a key that holds every
     *                           permission runs the command.
     */
    public function needs(string $permission): static
    {
        $this->permission = $permission;

        return $this;
    }

    /**
     * @param string $addon The add-on the licence has to include (`ai`, `bom`, `portal`)
     */
    public function withAddon(string $addon): static
    {
        $this->addon = $addon;

        return $this;
    }

    /**
     * The updates of the database that wait are not applied when CBX starts for this command: it only looks, it is
     * for before an update, or a scheduled run is no place for one.
     *
     * @param (Closure(Input): bool)|null $when Only for calls it says yes to; null for every call
     */
    public function withoutUpdates(?Closure $when = null): static
    {
        $this->runsUpdates = ($when === null) ? false : static fn (Input $input): bool => !$when($input);

        return $this;
    }

    /**
     * Left out of the list of commands; it still runs.
     */
    public function hidden(): static
    {
        $this->isHidden = true;

        return $this;
    }

    /**
     * The command asks before it does something (Output::confirm()). WP-CLI then takes --yes, Symfony's consoles have
     * --no-interaction, which answers with the default.
     */
    public function confirms(): static
    {
        $this->confirms = true;

        return $this;
    }

    /**
     * Options nobody declared are no error: the command gets everything as it was typed (Input::getTyped...()).
     */
    public function takesAnything(): static
    {
        $this->takesAnything = true;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSummary(): string
    {
        return $this->summary;
    }

    public function getHelp(): string
    {
        return $this->help;
    }

    public function getUsage(): string
    {
        return $this->usage;
    }

    public function getPermission(): string
    {
        return $this->permission;
    }

    public function getAddon(): string
    {
        return $this->addon;
    }

    public function isHidden(): bool
    {
        return $this->isHidden;
    }

    public function doesConfirm(): bool
    {
        return $this->confirms;
    }

    public function doesTakeAnything(): bool
    {
        return $this->takesAnything;
    }

    /**
     * Whether updates that wait may be applied when CBX starts for this call.
     */
    public function runsUpdates(Input $input): bool
    {
        return \is_bool($this->runsUpdates) ? $this->runsUpdates : ($this->runsUpdates)($input);
    }

    /**
     * @return array<string, Argument>
     */
    public function getArguments(): array
    {
        return $this->arguments;
    }

    /**
     * @return array<string, Option>
     */
    public function getOptions(): array
    {
        return $this->options;
    }
}
