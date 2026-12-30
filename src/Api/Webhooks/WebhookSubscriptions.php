<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Throwable;

/**
 * The subscriptions (#__cbx_webhooks): which of them want an event.
 *
 * A subscription is a KenedoObject with one property per column, every value as text (a number too) or null.
 * Its secret and its headers are as they are stored.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookSubscriptions`.
 */
class WebhookSubscriptions
{
    public const MODE_IMMEDIATE = 'immediate';
    public const MODE_QUEUED = 'queued';

    /** @var array<string, bool> Event => whether any webhook wants it, as asked in this request */
    protected array $listens = [];

    public function __construct(protected Database $database, protected WebhookLicence $licence)
    {
    }

    /**
     * Whether any active webhook wants the event - so a payload is not even built otherwise. Remembered for the
     * request; the table missing (an install mid-migration) reads as nobody.
     */
    #[LegacyName('ConfigboxWebhookHelper::anyoneListens')]
    public function anyoneListens(string $event): bool
    {
        if (!$this->licence->isEventLicensed($event)) {
            return false;
        }

        if (!isset($this->listens[$event])) {
            try {
                $count = $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_webhooks` WHERE ' . $this->getListensCondition() . ' AND FIND_IN_SET(:event, `events`)', ['event' => $event]);
                $this->listens[$event] = ((int) $count > 0);
            } catch (Throwable) {
                $this->listens[$event] = false;
            }
        }

        return $this->listens[$event];
    }

    /**
     * Forgets which events have listeners: a subscription was added, changed or removed in this request.
     */
    public function forget(): void
    {
        $this->listens = [];
    }

    /**
     * The subscriptions wanting an event (see getListensCondition()).
     *
     * @param int|null $onlyWebhookId That one subscription, whatever it subscribed to and whether it is switched on;
     *                                an id that is nobody's finds none
     * @return list<KenedoObject>
     */
    public function getFor(string $event, ?int $onlyWebhookId = null): array
    {
        $sql = 'SELECT * FROM `#__cbx_webhooks` WHERE ' . $this->getListensCondition() . ' AND FIND_IN_SET(:event, `events`)';
        $values = ['event' => $event];

        if ($onlyWebhookId !== null) {
            $sql = 'SELECT * FROM `#__cbx_webhooks` WHERE `id` = :id';
            $values = ['id' => $onlyWebhookId];
        }

        $subscriptions = [];

        foreach ($this->database->getRows($sql, $values) as $row) {
            $subscriptions[] = $this->toRecord($row);
        }

        return $subscriptions;
    }

    /**
     * @return KenedoObject|null The subscription; null when there is none with that id
     */
    public function find(int $id): ?KenedoObject
    {
        $row = $this->database->getRow('SELECT * FROM `#__cbx_webhooks` WHERE `id` = :id', ['id' => $id]);

        return ($row !== null) ? $this->toRecord($row) : null;
    }

    /**
     * Which webhooks get a delivery made for an event: the active ones, and every customer webhook - a paused
     * customer webhook keeps its events (held, not attempted) until it is switched on again or they are older
     * than the customer webhooks' hold days. A paused store webhook gets nothing.
     *
     * @return string SQL condition on #__cbx_webhooks
     */
    protected function getListensCondition(): string
    {
        return '(`is_active` = 1 OR `owner_cb_user_id` IS NOT NULL)';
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
