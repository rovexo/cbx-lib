<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Payment\Commands;

use Commerce2PaymentService;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Gives back a payment an agent made, or cancels it.
 */
class AgentPaymentRefundCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:agentpay:refund', 'Refund a payment an AI agent made, or cancel one still waiting for the buyer')
            ->argument('payment_id', 'The id of the Commerce payment ledger row (#__cbx_payment).')
            ->flag('cancel', 'Cancel a payment still waiting for the buyer (3-D Secure) instead of refunding a paid one.')
            ->needs('payments:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command refunds a paid delegated payment (an AI agent paid through ACP or UCP) in full, through the payment provider that charged it:

  <info>%command.full_name% 123</info>

With <info>--cancel</info> it cancels a payment that still waits for the buyer's 3-D Secure confirmation. The ledger row changes state, the payment.status_changed webhook goes out, and the agent platform sees the refund on the order.

Exit codes:
  <info>0</info>  refunded / cancelled
  <info>1</info>  the provider refused, the payment is not a delegated one in the right state, or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Agent payment refund');

        $id = (int) $input->getArgument('payment_id');
        $isCancel = $input->isOn('cancel');

        try {
            $outcome = $isCancel ? Commerce2PaymentService::cancelDelegated($id) : Commerce2PaymentService::refundDelegated($id);
        } catch (Throwable $e) {
            $output->error('The ' . ($isCancel ? 'cancellation' : 'refund') . ' failed: ' . $e->getMessage());

            return self::FAILED;
        }

        $wanted = $isCancel ? 'cancelled' : 'refunded';

        if ($outcome->status !== $wanted) {
            $output->error(\sprintf('Payment %d was not %s: %s', $id, $wanted, $outcome->message));

            return self::FAILED;
        }

        $output->success(\sprintf('Payment %d %s.', $id, $wanted));

        return self::DONE;
    }
}
