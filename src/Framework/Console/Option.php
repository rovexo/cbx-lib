<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

/**
 * An option of a command: a flag (`--dry-run`), one value (`--limit=50`) or a list of values.
 *
 * A list is given by repeating the option on Symfony's consoles (`--scope=a --scope=b`) and with commas on WP-CLI
 * (`--scope=a,b`), which keeps only the last of a repeated option.
 */
class Option
{
    public const FLAG = 'flag';
    public const VALUE = 'value';
    public const LIST = 'list';

    /**
     * @param self::FLAG|self::VALUE|self::LIST $kind
     * @param string $shortcut One letter for Symfony's consoles; WP-CLI has none
     * @param string $placeholder What stands for the value in a usage: `--language=<tag>`; '' for the option's name
     */
    public function __construct(
        public readonly string $name,
        public readonly string $text,
        public readonly string $kind = self::FLAG,
        public readonly ?string $default = null,
        public readonly string $shortcut = '',
        public readonly string $placeholder = '',
    ) {
    }

    public function getPlaceholder(): string
    {
        return ($this->placeholder !== '') ? $this->placeholder : $this->name;
    }
}
