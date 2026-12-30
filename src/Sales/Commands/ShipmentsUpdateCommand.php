<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commands;

use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentUpdates;
use Throwable;

/**
 * Asks the carriers where the shipments are.
 */
class ShipmentsUpdateCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:shipments:update', 'Ask the carriers for the status of shipments')
            ->needs('orders:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command asks the carriers where the orders' parcels are and keeps what they say: customers, sales partners and the back office see it at the order. A parcel is asked about every two hours until it has arrived, for 60 days at most. The routine cleanup does the same while people visit the site. Run it from cron, hourly:

  <info>%command.full_name%</info>

Exit codes:
  <info>0</info>  done, also when a carrier gave no answer (the log says why)
  <info>1</info>  the run failed
HELP);
    }

    public function __construct(protected ShipmentUpdates $updates)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Status of shipments');

        try {
            $report = $this->updates->run();
        } catch (Throwable $e) {
            $output->error('Asking the carriers failed: ' . $e->getMessage());

            return self::FAILED;
        }

        $output->success(\sprintf('%d shipment(s) asked about, %d with a new status.', $report['asked'], $report['changed']));

        if ($report['problems'] > 0) {
            $output->warning(\sprintf('%d carrier account(s) gave no answer. The log says why.', $report['problems']));
        }

        return self::DONE;
    }
}
