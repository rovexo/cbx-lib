<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Payment\Commands;

use ConfigboxPaymentService;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Asks the providers about payments that are still open.
 */
class PaymentsPollCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:payments:poll', 'Ask the payment providers about pending payments whose return or webhook got lost')
            ->option('minutes', 'Ask only about payments unchanged for at least this many minutes - a younger one may still be on its way back.', '30')
            ->option('limit', 'Ask about at most this many payments in one run.', '50', placeholder: 'count')
            ->needs('payments:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command re-asks every poll-capable payment provider (Stripe, Mollie, PayPal) about its pending payments, settling or failing them from the provider's own answer. It is the no-customer backstop for payments whose browser return was lost or whose webhook never arrived — run it from cron:

  <info>%command.full_name% --minutes=30</info>

Providers without polling support are skipped (their webhook or the admin ledger remains the path). Every outcome is amount-verified and recorded on the payment's timeline like any other channel.

Exit codes:
  <info>0</info>  the payments were asked about, also when none was due
  <info>1</info>  the sweep failed, or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Payments Poll Sweep');

        $minutes = $input->getCount('minutes');
        $limit = $input->getCount('limit');

        try {
            $payments = ConfigboxPaymentService::pollPending($minutes, $limit);
        } catch (Throwable $e) {
            $output->error('The poll sweep failed: ' . $e->getMessage());

            return self::FAILED;
        }

        if ($payments === []) {
            $output->success('No pollable pending payments due.');

            return self::DONE;
        }

        $changed = 0;

        foreach ($payments as $payment) {
            $output->text(\sprintf('payment %d (order %d, %s): %s -> %s', $payment['id'], $payment['order_id'], $payment['provider'], $payment['from'], $payment['to']));
            $changed += ($payment['from'] !== $payment['to']) ? 1 : 0;
        }

        $output->success(\sprintf('%d payment(s) polled, %d changed state.', \count($payments), $changed));

        return self::DONE;
    }
}
