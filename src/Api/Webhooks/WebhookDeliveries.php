<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The deliveries (#__cbx_webhook_deliveries): one per subscription and event, the payload frozen, with what
 * became of it.
 *
 * A delivery is a KenedoObject with one property per column, every value as text (a number too) or null - as the
 * class from before the namespaces gave it.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookDeliveries`.
 */
class WebhookDeliveries
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_OK = 'ok';
    public const STATUS_FAILED = 'failed';
    public const STATUS_DEAD = 'dead';
    /** A customer webhook's delivery held longer than the customer webhooks' hold days - not sent */
    public const STATUS_EXPIRED = 'expired';

    /** What the list of a subscription's deliveries shows: everything but the payload */
    protected const LIST_COLUMNS = '`id`, `webhook_id`, `event`, `event_key`, `status`, `attempts`, `next_attempt_at`, `last_attempt_at`, `response_status`, `response_excerpt`, `created_at`, `delivered_at`';

    public function __construct(protected Database $database, protected WebhookClock $clock)
    {
    }

    /**
     * Stores a delivery that waits for its first attempt.
     *
     * @param object               $subscription A #__cbx_webhooks row
     * @param string               $key          The idempotency key; the first 190 characters are kept
     * @param array<string, mixed> $payload      The JSON a receiver gets
     * @return array<string, int|string|false|null> The row as it was stored, with its id. Its payload is FALSE for
     *                                              one that cannot be written as JSON (stored as an empty text)
     */
    public function create(object $subscription, string $event, string $key, array $payload): array
    {
        $now = $this->clock->now();

        $row = [
            'webhook_id' => (new Row(get_object_vars($subscription)))->int('id'),
            'event' => $event,
            'event_key' => mb_substr($key, 0, 190),
            'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'status' => static::STATUS_PENDING,
            'attempts' => 0,
            'next_attempt_at' => $now,
            'last_attempt_at' => null,
            'response_status' => null,
            'response_excerpt' => '',
            'created_at' => $now,
            'delivered_at' => null,
        ];

        $row['id'] = $this->database->insert(
            'INSERT INTO `#__cbx_webhook_deliveries` (`webhook_id`, `event`, `event_key`, `payload`, `status`, `attempts`, `next_attempt_at`, `last_attempt_at`, `response_status`, `response_excerpt`, `created_at`, `delivered_at`)
            VALUES (:webhook_id, :event, :event_key, :payload, :status, :attempts, :next_attempt_at, :last_attempt_at, :response_status, :response_excerpt, :created_at, :delivered_at)',
            ['payload' => \is_string($row['payload']) ? $row['payload'] : ''] + $row
        );

        return $row;
    }

    /**
     * @return KenedoObject|null The delivery with its payload; null when there is none with that id
     */
    public function find(int $id): ?KenedoObject
    {
        $row = $this->database->getRow('SELECT * FROM `#__cbx_webhook_deliveries` WHERE `id` = :id', ['id' => $id]);

        return ($row !== null) ? $this->toRecord($row) : null;
    }

    /**
     * @return string|null The status of a delivery; null when there is none with that id
     */
    public function getStatus(int $id): ?string
    {
        return $this->database->getValue('SELECT `status` FROM `#__cbx_webhook_deliveries` WHERE `id` = :id', ['id' => $id]);
    }

    /**
     * Deliveries still waiting to go out (pending or failed and retried) - what the delivery pass has to do after
     * `ai` ended.
     */
    #[LegacyName('ConfigboxWebhookHelper::countQueuedDeliveries')]
    public function countQueued(): int
    {
        return (int) $this->database->getValue(
            'SELECT COUNT(*) FROM `#__cbx_webhook_deliveries` WHERE `status` IN (:pending, :failed)',
            ['pending' => static::STATUS_PENDING, 'failed' => static::STATUS_FAILED]
        );
    }

    /**
     * The deliveries of a subscription, newest first, without their payloads.
     *
     * @param int $limit At most that many; at least one
     * @return list<KenedoObject>
     */
    #[LegacyName('ConfigboxWebhookHelper::getDeliveries')]
    public function getOf(int $webhookId, int $limit = 50): array
    {
        $deliveries = [];
        $rows = $this->database->getRows('SELECT ' . static::LIST_COLUMNS . ' FROM `#__cbx_webhook_deliveries` WHERE `webhook_id` = :id ORDER BY `id` DESC LIMIT ' . max(1, $limit), ['id' => $webhookId]);

        foreach ($rows as $row) {
            $deliveries[] = $this->toRecord($row);
        }

        return $deliveries;
    }

    /**
     * The deliveries that are due: pending ones and failed ones whose next attempt is now, of the subscriptions
     * that are switched on, oldest first.
     *
     * @param bool $all Every pending or failed delivery, due or not
     * @return list<int> Their ids
     */
    public function getDueIds(int $limit, bool $all = false): array
    {
        $values = ['pending' => static::STATUS_PENDING, 'failed' => static::STATUS_FAILED];

        if (!$all) {
            $values['now'] = $this->clock->now();
        }

        $ids = $this->database->getColumn(
            'SELECT `delivery`.`id` FROM `#__cbx_webhook_deliveries` AS `delivery`
            INNER JOIN `#__cbx_webhooks` AS `webhook` ON `webhook`.`id` = `delivery`.`webhook_id`
            WHERE `webhook`.`is_active` = 1 AND `delivery`.`status` IN (:pending, :failed)'
            . ($all ? '' : ' AND `delivery`.`next_attempt_at` <= :now')
            . ' ORDER BY `delivery`.`id` ASC LIMIT ' . max(1, $limit),
            $values
        );

        return array_map('intval', $ids);
    }

    /**
     * Deliveries older than this many days go, delivered, dead or expired alike - the log is for looking at last
     * week, not for keeping forever. The maintenance job's call.
     *
     * @param int $days At least one
     * @return int Rows removed
     */
    #[LegacyName('ConfigboxWebhookHelper::pruneDeliveries')]
    public function prune(int $days = 30): int
    {
        return $this->database->run(
            'DELETE FROM `#__cbx_webhook_deliveries` WHERE `status` IN (:ok, :dead, :expired) AND `created_at` < :before',
            ['ok' => static::STATUS_OK, 'dead' => static::STATUS_DEAD, 'expired' => static::STATUS_EXPIRED, 'before' => $this->clock->daysAgo(max(1, $days))]
        );
    }

    /**
     * @param array<string, string|null> $row
     */
    protected function toRecord(array $row): KenedoObject
    {
        $record = new KenedoObject();

        foreach ($row as $column => $value) {
            $record->{$column} = $value;
        }

        return $record;
    }
}
