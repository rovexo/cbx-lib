<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Commands;

use ConfigboxTracking;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Sends conversion events that wait.
 */
class TrackingSendCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:tracking:send', 'Send the conversion events that are waiting to Google Analytics or your server container')
            ->option('limit', 'Send at most this many events in one run.', '200', placeholder: 'count')
            ->needs('settings:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command sends the conversion events that wait for the store's server: purchases, refunds and, where the server reports everything, each step of a visitor. It does nothing while the browser reports to Google Analytics. Run it from cron, every five minutes:

  <info>%command.full_name%</info>

Exit codes:
  <info>0</info>  done, also when nothing was due
  <info>1</info>  the run failed
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Conversion events');

        $limit = $input->getCount('limit');

        try {
            $report = ConfigboxTracking::sendQueued($limit);
        } catch (Throwable $e) {
            $output->error('Sending failed: ' . $e->getMessage());

            return self::FAILED;
        }

        $output->success(\sprintf('%d event(s) sent, %d not accepted.', $report['sent'], $report['failed']));

        return self::DONE;
    }
}
