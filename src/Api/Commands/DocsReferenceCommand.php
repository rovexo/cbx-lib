<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Commands;

use ConfigboxDocsReferenceHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Console\CommandList;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Writes the reference pages of docs/technical/reference/ from the code, or checks them.
 */
class DocsReferenceCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:docs:reference', 'Write the reference pages for the MCP tools, webhook events and CLI commands (--check to verify)')
            ->flag('check', 'Compare the committed pages with the code and exit 1 when one is missing, out of date or no longer generated. Writes nothing.')
            ->flag('lint', 'Also list the tools, parameters, events, commands and options whose description is missing or very short.')
            ->needs('system:view')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command writes the reference pages of the four machine surfaces into the component's <comment>docs/technical/reference/</comment>: one page per tool of the back-office and the storefront MCP server, one page per group of webhook events plus one per payload, and one page per CBX console command - each with its inputs, outputs, permissions and examples.

The pages are built from the definitions in code (the tool listings, the webhook event table, these commands' own options and help), in English, without anything a site's customization adds and without anything of the store it runs on - so every install builds the same pages. To change a page, change the description in the code and run the command again.

  <info>%command.full_name%</info>             write the pages
  <info>%command.full_name% --check</info>     verify the committed pages (CI)
  <info>%command.full_name% --lint</info>      write, and list the thin descriptions

Exit codes:
  <info>0</info>  written; with --check every page matches the code
  <info>1</info>  --check found a missing, stale or orphaned page, a page could not be written, or a mistyped option or a missing argument
HELP);
    }

    public function __construct(protected CommandList $commands, protected CommandLine $commandLine)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $commands = $this->commands->getOwnDescriptions();

        return $input->isOn('check') ? $this->check($commands, $input->isOn('lint'), $output) : $this->write($commands, $input->isOn('lint'), $output);
    }

    /**
     * @param array<string, Description> $commands
     */
    protected function check(array $commands, bool $withLint, Output $output): int
    {
        $output->title('CBX — Reference Pages Check');

        $drift = ConfigboxDocsReferenceHelper::check($commands);
        $this->writeLint($withLint, $output);

        if ($drift === []) {
            $output->success('The reference pages are up to date.');

            return self::DONE;
        }

        foreach ($drift as $page) {
            $output->text('  ' . $page['reason'] . ': docs/technical/reference/' . $page['path']);
        }

        $output->error(\count($drift) . ' reference page(s) do not match the code. Run "' . $this->commandLine->write('configbox:docs:reference') . '" and commit the result.');

        return self::FAILED;
    }

    /**
     * @param array<string, Description> $commands
     */
    protected function write(array $commands, bool $withLint, Output $output): int
    {
        $output->title('CBX — Reference Pages');

        $result = ConfigboxDocsReferenceHelper::write($commands);

        foreach ($result['written'] as $path) {
            $output->text('  written: docs/technical/reference/' . $path);
        }

        foreach ($result['removed'] as $path) {
            $output->text('  removed: docs/technical/reference/' . $path);
        }

        $this->writeLint($withLint, $output);
        $output->success(\count($result['written']) . ' page(s) written, ' . \count($result['removed']) . ' removed, ' . $result['unchanged'] . ' unchanged.');

        return self::DONE;
    }

    protected function writeLint(bool $isWanted, Output $output): void
    {
        if (!$isWanted) {
            return;
        }

        $lint = ConfigboxDocsReferenceHelper::getLint();

        if ($lint === []) {
            $output->text('No thin descriptions.');

            return;
        }

        $output->section(\count($lint) . ' thin description(s)');

        foreach ($lint as $line) {
            $output->text('  ' . $line);
        }
    }
}
