<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console\WpCli;

use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Console\Description;

/**
 * How CBX's commands are called with WP-CLI, whose groups are separated by spaces:
 *
 *     configbox:cache:clear   wp configbox cache-clear
 *     cbx:key:create          wp cbx key create
 *     configbox:custom:stock  wp configbox custom stock
 *     configbox:custom        wp configbox custom status   (`custom` is the group of the store's commands here)
 */
class WpCliCommandLine extends CommandLine
{
    /** What WP-CLI calls the listing of the store's own commands */
    protected const CUSTOM_LISTING = 'status';

    /** Options WP-CLI takes for itself, whatever the command. A command's own of that name gets `cb-` in front. */
    protected const TAKEN_OPTIONS = ['path', 'url', 'ssh', 'http', 'user', 'skip-plugins', 'skip-themes', 'skip-packages', 'require', 'exec', 'context', 'color', 'debug', 'prompt', 'quiet', 'help', 'allow-root'];

    /**
     * @param list<string> $program
     */
    public function __construct(string $call = 'wp', array $program = [], string $folder = '')
    {
        parent::__construct($call, $program, $folder);
    }

    public function getNameOf(string $command): string
    {
        if ($command === 'configbox:custom') {
            return 'configbox custom ' . self::CUSTOM_LISTING;
        }

        if (\str_starts_with($command, 'configbox:custom:')) {
            return \str_replace(':', ' ', $command);
        }

        if (\str_starts_with($command, 'configbox:')) {
            return 'configbox ' . \str_replace(':', '-', \substr($command, 10));
        }

        return \str_replace(':', ' ', $command);
    }

    public function writeCustom(string $name, string $usage = ''): string
    {
        return \trim($this->write('configbox:custom:' . $name) . ' ' . $usage);
    }

    public function getReservedCustomNames(): array
    {
        return [self::CUSTOM_LISTING];
    }

    public function getOptionName(string $option): string
    {
        return \in_array($option, self::TAKEN_OPTIONS, true) ? 'cb-' . $option : $option;
    }

    public function getVerboseOption(): string
    {
        return '--debug';
    }

    /**
     * WP-CLI knows no marks and no shortcuts, and the names in the text are its own. It breaks the lines itself.
     */
    public function writeHelp(Description $command): string
    {
        return $this->useOwnNames($this->withoutMarks($this->useLongOptions($this->fillIn($command), $command)));
    }

    /**
     * Writes the names of commands in a text as WP-CLI has them: `cbx:key:create` becomes `wp cbx key create`.
     */
    public function useOwnNames(string $text): string
    {
        return (string) \preg_replace_callback(
            '~(?<![\w/:-])(?:configbox|cbx)(?::[a-z][a-z0-9-]*)+~',
            fn (array $found): string => $this->write($found[0]),
            $text
        );
    }

    public function getProgram(string $command, array $arguments = []): array
    {
        return [...$this->program, ...\explode(' ', $this->getNameOf($command)), ...$arguments];
    }

    protected function useLongOptions(string $text, Description $command): string
    {
        foreach ($command->getOptions() as $option) {
            $name = $this->getOptionName($option->name);

            if ($option->shortcut !== '') {
                $text = (string) \preg_replace('~(?<=\s)-' . \preg_quote($option->shortcut, '~') . '\s+(?=[^\s-])~', '--' . $name . '=', $text);
            }

            if ($name !== $option->name) {
                $text = (string) \preg_replace('~--' . \preg_quote($option->name, '~') . '(?![\w-])~', '--' . $name, $text);
            }
        }

        return $text;
    }
}
