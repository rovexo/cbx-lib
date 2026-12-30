<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Commands;

use ConfigboxWebhookHelper;
use Rovexo\CbxCore\Api\Webhooks\WebhookQueue;
use Rovexo\CbxCore\Api\Webhooks\WebhookTestEvents;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Errors\ValidationException;

/**
 * Sends the webhook deliveries that are due.
 */
class WebhooksDeliverCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:webhooks:deliver', 'Send the webhook deliveries that are due (queued, and failed ones up for a retry)')
            ->flag('now', 'Every pending or failed delivery of an active webhook, due or not - not only the ones whose retry time has come.')
            ->option('limit', 'At most this many attempts in one pass. Default: 200.', placeholder: 'count')
            ->option('test', 'Instead of the pass: send the test event to this webhook (by id) and report the answer.', placeholder: 'webhook-id')
            ->needs('connections:manage')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command sends what the webhook queue holds: deliveries of webhooks set to "queued", and failed deliveries whose next attempt is due on the backoff schedule (1 min, 5 min, 30 min, 2 h, 12 h, 24 h - then given up). The maintenance job runs the same pass on its own interval; a cron running this every minute makes queued webhooks near-immediate and retries prompt.

  <info>%command.full_name%</info>              what is due
  <info>%command.full_name% --now</info>        everything pending or failed, at once
  <info>%command.full_name% --test=3</info>     the test event to webhook 3

Exit codes:
  <info>0</info>  the pass ran - failed deliveries are retried on their schedule; with --test the receiver took it
  <info>1</info>  with --test the receiver refused or did not answer, an unknown webhook, --test or --limit is not a number, or a mistyped option or a missing argument
HELP);
    }

    public function __construct(protected WebhookQueue $queue, protected WebhookTestEvents $testEvents)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Webhooks');

        $test = $input->getWholeNumber('test', 'a webhook id');

        if ($test !== null) {
            return $this->sendTest($test, $output);
        }

        $report = $this->queue->deliverDue($input->getWholeNumber('limit') ?? 200, $input->isOn('now'));

        if (!empty($report['isBusy'])) {
            $output->note('Another pass is at work - nothing was done here.');

            return self::DONE;
        }

        $output->table(
            [
                'attempted' => 'Attempted',
                'delivered' => 'Delivered',
                'failed (retry scheduled)' => 'Failed (retry scheduled)',
                'given up' => 'Given up',
            ],
            [\array_map(static fn (string $key): string => self::toText($report[$key] ?? 0), ['attempted', 'delivered', 'failed', 'dead'])]
        );

        if (empty($report['attempted'])) {
            $output->text('Nothing was due.');
        }

        return self::DONE;
    }

    protected function sendTest(int $webhookId, Output $output): int
    {
        try {
            $delivery = $this->testEvents->send($webhookId);
        } catch (ValidationException $e) {
            $output->error($e->getMessage());

            return self::FAILED;
        }

        $answer = self::toText($delivery['response_status'] ?? '');

        if (($delivery['status'] ?? '') === ConfigboxWebhookHelper::STATUS_OK) {
            $output->success('Delivered - the receiver answered ' . $answer . '.');

            return self::DONE;
        }

        $output->error('The receiver did not take it - ' . ($answer ?: 'no answer') . ' ' . self::toText($delivery['response_excerpt'] ?? ''));

        return self::FAILED;
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
