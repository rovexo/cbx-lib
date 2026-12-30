<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Ties entries of the agents' activity to the quotes and orders they led to.
 */
class AgentLogLinkCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:agentlog:link', 'Link earlier agent activity to the quotes and orders it led to')
            ->needs('system:manage')
            ->withAddon('ai')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command links the agent activity log's entries to the quote or order they led to: the configuration's start, each selection, the cart changes and the product look-ups of the same agent before it requested the quote or placed the order. The back office's quote and order screens and the customer's quote and order pages open the list narrowed to those entries.

New quotes and orders are linked when they are made, and the 3.8.96 update linked the history once. Run this after restoring an older log, or when the update reported that linking failed. It changes nothing that is linked already.

  <info>%command.full_name%</info>

Exit codes:
  <info>0</info>  done, also when there was nothing to link
  <info>1</info>  the entries could not be linked
  <info>2</info>  AI agents, procurement and API is not part of the CBX licence (one stderr line addon_required: ai)
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Agent Activity');

        try {
            $report = ConfigboxCliHelper::linkAgentLog();
        } catch (Throwable $e) {
            $output->error('The agent activity could not be linked: ' . $e->getMessage());

            return self::FAILED;
        }

        $output->success($report['entries'] . ' quotes and orders looked at, ' . $report['links'] . ' links written.');

        return self::DONE;
    }
}
