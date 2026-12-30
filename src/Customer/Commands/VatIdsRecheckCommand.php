<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Commands;

use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Pricing\Tax\VatIdRechecks;
use Throwable;

/**
 * Asks again about VAT IDs whose service gave no answer.
 */
class VatIdsRecheckCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:vatids:recheck', 'Check the VAT IDs of quotes and orders again whose VIES check got no answer')
            ->option('limit', 'Ask about at most this many VAT IDs in one run.', '50', placeholder: 'count')
            ->needs('customers:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command asks the EU's VIES service again about the VAT IDs of quotes and orders of the last 60 days whose check found VIES unavailable, and records the answer on them. Their tax stays as it was: an order charged VAT because the VAT ID could not be verified keeps its VAT. Run it from cron, hourly:

  <info>%command.full_name%</info>

Exit codes:
  <info>0</info>  done, also when nothing was due
  <info>1</info>  the run failed
HELP);
    }

    public function __construct(protected VatIdRechecks $rechecks)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — VAT ID re-check');

        $limit = $input->getCount('limit');

        try {
            $report = $this->rechecks->recheckPending($limit);
        } catch (Throwable $e) {
            $output->error('The re-check failed: ' . $e->getMessage());

            return self::FAILED;
        }

        $output->success(\sprintf(
            '%d VAT ID(s) asked about for %d document(s): %d valid, %d invalid, %d still without an answer.',
            $report['checked'],
            $report['documents'],
            $report['valid'],
            $report['invalid'],
            $report['unavailable']
        ));

        return self::DONE;
    }
}
