<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use ConfigboxCustomerWebhooks;
use KenedoModel;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * One attempt at one delivery: signs, sends, records the answer, schedules the next attempt or marks it delivered
 * or dead, and keeps the subscription's failure count. A subscription that fails ten times in a row is paused
 * until someone looks.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookAttempts`.
 */
class WebhookAttempts
{
    /** Consecutive failures after which a subscription pauses itself */
    public const PAUSE_AFTER_FAILURES = 10;

    /** Seconds until the next attempt, by the number of attempts made; past the end a delivery is dead */
    public const RETRY_SCHEDULE = [60, 300, 1800, 7200, 43200, 86400];

    public function __construct(
        protected Database $database,
        protected WebhookDeliveries $deliveries,
        protected WebhookSubscriptions $subscriptions,
        protected WebhookRequests $requests,
        protected WebhookDeliverySwitch $switch,
        protected WebhookClock $clock
    ) {
    }

    /**
     * @param bool $byHand A retry someone asked for: counts, but never pauses the subscription
     * @return array<string, mixed> The delivery row after the attempt
     * @throws KenedoValidationException When the delivery or its webhook is not there
     */
    #[LegacyName('ConfigboxWebhookHelper::attempt')]
    public function attempt(int $deliveryId, bool $byHand = false): array
    {
        $delivery = $this->deliveries->find($deliveryId);

        if ($delivery === null) {
            throw new KenedoValidationException(KText::sprintf('There is no webhook delivery with ID %s.', $deliveryId));
        }

        $row = new Row(get_object_vars($delivery));
        $subscription = $this->subscriptions->find($row->int('webhook_id'));

        if ($subscription === null) {
            throw new KenedoValidationException(KText::sprintf('The webhook of delivery %s is gone.', $deliveryId));
        }

        $webhook = new Row(get_object_vars($subscription));
        $now = $this->clock->now();
        $attempts = $row->int('attempts') + 1;

        if ($this->switch->isOff()) {
            $response = ['status' => 0, 'body' => 'delivery disabled', 'error' => 'delivery disabled'];
        } else {
            $response = $this->requests->send($subscription, $delivery);
        }

        $excerpt = mb_substr(trim(($response['error'] !== '') ? $response['error'] : $this->excerpt($response['body'])), 0, 500);
        $ok = ($response['status'] >= 200 && $response['status'] < 300);

        $values = [
            'id' => $row->int('id'),
            'attempts' => $attempts,
            'last' => $now,
            'excerpt' => $excerpt,
        ];

        // No answer at all leaves the status of the answer before as it is
        $set = '`attempts` = :attempts, `last_attempt_at` = :last, `response_excerpt` = :excerpt';

        if ($response['status'] !== 0) {
            $set .= ', `response_status` = :response';
            $values['response'] = $response['status'];
        }

        if ($ok) {
            $set .= ', `status` = :status, `delivered_at` = :delivered, `next_attempt_at` = NULL';
            $values['status'] = WebhookDeliveries::STATUS_OK;
            $values['delivered'] = $now;
        } elseif ($attempts <= \count(static::RETRY_SCHEDULE)) {
            $set .= ', `status` = :status, `next_attempt_at` = :next';
            $values['status'] = WebhookDeliveries::STATUS_FAILED;
            $values['next'] = $this->clock->inSeconds(static::RETRY_SCHEDULE[$attempts - 1]);
        } else {
            $set .= ', `status` = :status, `next_attempt_at` = NULL';
            $values['status'] = WebhookDeliveries::STATUS_DEAD;
        }

        $this->database->run('UPDATE `#__cbx_webhook_deliveries` SET ' . $set . ' WHERE `id` = :id', $values);

        $this->noteOnSubscription($subscription, $ok, $now, $byHand);

        if (!$ok) {
            KLog::log('Webhooks: delivery ' . $row->int('id') . ' of ' . $row->string('event') . ' to webhook ' . $webhook->int('id') . ' failed (attempt ' . $attempts . '): ' . $excerpt, WebhookEvents::LOG_CHANNEL);
        }

        $after = $this->deliveries->find($deliveryId);

        return ($after !== null) ? get_object_vars($after) : [];
    }

    /**
     * Retries one delivery by hand, whatever its schedule says.
     *
     * @return array<string, mixed> The delivery row after the attempt
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxWebhookHelper::retry')]
    public function retry(int $deliveryId): array
    {
        if ($this->deliveries->getStatus($deliveryId) === null) {
            throw new KenedoValidationException(KText::sprintf('There is no webhook delivery with ID %s.', $deliveryId));
        }

        return $this->attempt($deliveryId, true);
    }

    /**
     * The subscription's own bookkeeping after an attempt: the last result, and the run of failures that pauses
     * it.
     *
     * @param object $subscription The #__cbx_webhooks row as it was before the attempt
     */
    protected function noteOnSubscription(object $subscription, bool $ok, string $now, bool $byHand): void
    {
        $webhook = new Row(get_object_vars($subscription));
        $id = $webhook->int('id');
        $failures = $ok ? 0 : $webhook->int('consecutive_failures') + 1;
        $pauses = (!$ok && !$byHand && $failures >= static::PAUSE_AFTER_FAILURES && $webhook->int('is_active') === 1);

        $set = '`last_delivery_at` = :now, `last_delivery_status` = :status, `consecutive_failures` = :failures';
        $values = ['id' => $id, 'now' => $now, 'status' => $ok ? WebhookDeliveries::STATUS_OK : WebhookDeliveries::STATUS_FAILED, 'failures' => $failures];

        if ($pauses) {
            $set .= ', `is_active` = 0, `paused_at` = :paused';
            $values['paused'] = $now;
            KLog::log('Webhooks: webhook ' . $id . ' paused after ' . $failures . ' failures in a row.', WebhookEvents::LOG_CHANNEL);
        }

        $this->database->run('UPDATE `#__cbx_webhooks` SET ' . $set . ' WHERE `id` = :id', $values);
        $this->forgetRecord($id);

        // A customer's webhook: noted as paused by the system, and its owner gets an e-mail
        if ($pauses && $this->isCustomersOwn($subscription)) {
            $this->tellOwnerOfPause($subscription);
        }
    }

    /**
     * The receiver's answer as words: an HTML error page loses its style and script blocks and its tags, JSON
     * stays as it is.
     */
    protected function excerpt(string $body): string
    {
        $text = (string) preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', $body);

        return (string) preg_replace('/\s+/', ' ', strip_tags($text));
    }

    /**
     * The model of the subscriptions lets go of the record it may have read before the attempt.
     */
    protected function forgetRecord(int $webhookId): void
    {
        KenedoModel::getModel('ConfigboxModelWebhooks')->forgetRecord($webhookId);
    }

    /**
     * @return bool Whether the webhook is a customer's or a sales partner's own, not the store's
     */
    protected function isCustomersOwn(object $subscription): bool
    {
        return (bool) ConfigboxCustomerWebhooks::isOwned($subscription);
    }

    /**
     * A customer's own webhook paused itself: noted as paused by the system, and its owner is told.
     */
    protected function tellOwnerOfPause(object $subscription): void
    {
        ConfigboxCustomerWebhooks::onAutoPaused($subscription);
    }
}
