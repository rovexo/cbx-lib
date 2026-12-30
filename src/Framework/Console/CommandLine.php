<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

use Rovexo\CbxCore\Framework\ProcessScoped;

/**
 * How this host's console is called: in what is said to people (`php cli/joomla.php configbox:migrate`) and to start
 * it again as a program.
 *
 * A host brings its own under this class name (Platform\Host::getServices()); its console's adapter hands it over
 * when it runs a command. WP-CLI writes the names another way: WpCli\WpCliCommandLine.
 */
class CommandLine implements ProcessScoped
{
    /** Where a line of help is broken for a console that does not do it */
    protected const LINE_LENGTH = 110;

    /**
     * @param string $call What stands in front of a command's name
     * @param list<string> $program The program and its first arguments, for starting it again; empty when unknown
     * @param string $folder The folder to start it in
     * @param string $customizationDir The store's customization folder. The adapters say it: withCustomizationDir().
     */
    public function __construct(
        protected string $call = '',
        protected array $program = [],
        protected string $folder = '',
        protected string $customizationDir = 'data/customization',
    ) {
    }

    public function withCustomizationDir(string $customizationDir): static
    {
        $copy = clone $this;
        $copy->customizationDir = $customizationDir;

        return $copy;
    }

    /**
     * The store's customization folder as people read it: from the folder the console is called in, where it is in there.
     */
    public function getCustomizationFolder(): string
    {
        $folder = \rtrim($this->folder, '/') . '/';

        return ($folder !== '/' && \str_starts_with($this->customizationDir, $folder))
            ? \substr($this->customizationDir, \strlen($folder))
            : $this->customizationDir;
    }

    /**
     * @param string $command With colons; '' for the console alone
     */
    public function write(string $command = ''): string
    {
        return \trim($this->call . ' ' . $this->getNameOf($command));
    }

    /**
     * The line for a server's scheduler (cron), which starts in no folder of the website: `php /srv/shop/bin/console
     * cbx:job`, or `cd /srv/shop && wp configbox job` for a program that is not one of the website's files.
     *
     * @param string $root The website's folder, without a slash at the end
     */
    public function writeForScheduler(string $command, string $root): string
    {
        $line = $this->write($command);

        return (\preg_match('~^php (?=[^/\s])~', $line) === 1)
            ? 'php ' . $root . '/' . \substr($line, 4)
            : 'cd ' . $root . ' && ' . $line;
    }

    /**
     * What a command is called on this console.
     */
    public function getNameOf(string $command): string
    {
        return $command;
    }

    /**
     * How a store's own command is called by way of `configbox:custom`.
     */
    public function writeCustom(string $name, string $usage = ''): string
    {
        return \trim($this->write('configbox:custom') . ' ' . $name . ' ' . $usage);
    }

    /**
     * @return list<string> Names a store's own command cannot have on this console
     */
    public function getReservedCustomNames(): array
    {
        return [];
    }

    /**
     * An option's name on this console.
     */
    public function getOptionName(string $option): string
    {
        return $option;
    }

    /**
     * The option that makes a command say more: with it a failure comes with its trace.
     */
    public function getVerboseOption(): string
    {
        return '-v';
    }

    /**
     * A command's help as this console shows it: with its own calls, and broken into lines that can be read. Symfony's
     * consoles print a text as it is.
     */
    public function writeHelp(Description $command): string
    {
        return \implode("\n", \array_map($this->breakLine(...), \explode("\n", $this->fillIn($command))));
    }

    /**
     * Description::help() says which marks there are.
     */
    protected function fillIn(Description $command): string
    {
        $help = (string) \preg_replace_callback(
            '/%(call|custom) ([a-z0-9:-]+)%/',
            fn (array $found): string => ($found[1] === 'call') ? $this->write($found[2]) : $this->writeCustom($found[2]),
            $command->getHelp()
        );

        return \str_replace(
            ['php %command.full_name%', '%command.full_name%', '%command.name%', '%customization%'],
            [
                $this->write($command->getName()),
                $this->write($command->getName()),
                $this->getNameOf($command->getName()),
                $this->getCustomizationFolder(),
            ],
            $help
        );
    }

    /**
     * Breaks a paragraph, and the text beside a term or an exit code (`  0  the list is printed`), which goes on under
     * itself. Marks like `<info>` have no width. An example of a call stays in one line.
     */
    protected function breakLine(string $line): string
    {
        $isIndented = \str_starts_with($line, '  ');

        if (\mb_strlen($this->withoutMarks($line)) <= self::LINE_LENGTH || ($isIndented && \preg_match('/^( +(?:- |\S+(?: \S+)?  +))\S/', $line, $term) !== 1)) {
            return $line;
        }

        $indent = \str_repeat(' ', $isIndented ? \mb_strlen($this->withoutMarks($term[1] ?? '')) : 0);
        $lines = [];
        $current = $isIndented ? ($term[1] ?? '') : '';
        $isStart = true;

        foreach (\explode(' ', \substr($line, \strlen($current))) as $word) {
            if (!$isStart && \mb_strlen($this->withoutMarks($current . ' ' . $word)) > self::LINE_LENGTH) {
                $lines[] = $current;
                $current = $indent . $word;
            } else {
                $current .= ($isStart ? '' : ' ') . $word;
            }

            $isStart = false;
        }

        return \implode("\n", [...$lines, $current]);
    }

    protected function withoutMarks(string $text): string
    {
        return (string) \preg_replace('~</?(info|comment|error|question)>|</>~', '', $text);
    }

    /**
     * What starts a command of this console again, for proc_open().
     *
     * @param list<string> $arguments
     * @return list<string>
     */
    public function getProgram(string $command, array $arguments = []): array
    {
        return [...$this->program, $command, ...$arguments];
    }

    public function getFolder(): string
    {
        return $this->folder;
    }
}
