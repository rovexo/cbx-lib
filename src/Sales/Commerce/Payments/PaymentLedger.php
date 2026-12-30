<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use Commerce2PaymentOutcome;
use Commerce2PaymentResult;
use KenedoTimeHelper;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\ChildRecordChangeTimes;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\DocumentChangeTimes;

/**
 * The payment ledger (`#__cbx_payment`): one row per attempt, append-only. Every write of a row goes through
 * here, and with it the change time of the order and `payment.status_changed`.
 *
 * The payments of an order that waits for its online payment are nobody's business yet: the store hears of the
 * one that settles it, once the order exists (ConfigboxCommerce2Provisional).
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\PaymentLedger`.
 */
class PaymentLedger
{
    public const TABLE = '#__cbx_payment';

    public function __construct(
        protected Database $database,
        protected DocumentChangeTimes $changeTimes,
        protected ChildRecordChangeTimes $childChangeTimes,
        protected WebhookEmitter $webhooks,
        protected CurrencyRepository $currencies
    ) {
    }

    /**
     * @return string UTC, Y-m-d H:i:s - the time a ledger row and a paid order get
     */
    public function now(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }

    /**
     * A row for an attempt that begins. The amount and the currency are the FROZEN order's.
     *
     * @param Row    $order       The row of `#__cbx_order`
     * @param Row    $providerRow The row of `#__cbx_payment_provider` the attempt goes through
     * @param string $status      initiated, as a rule
     * @return int The row's id
     */
    public function create(Row $order, Row $providerRow, string $status): int
    {
        $currencyId = $order->raw('currency_id');

        $id = $this->insertRow([
            'order_id' => $order->int('id'),
            'provider_key' => $providerRow->string('provider_key'),
            'provider_id' => $providerRow->int('id'),
            'status' => $status,
            'amount' => (string) \round($order->float('total_gross'), 4),
            'currency' => $order->string('currency'),
            'currency_id' => \is_scalar($currencyId) ? (string) $currencyId : null,
            'transaction_id' => null,
            'raw_response' => null,
        ]);

        // A payment of the order started: the order changed
        $this->changeTimes->touchOrders([$order->int('id')]);
        $this->changed($id, null, $status);

        return $id;
    }

    /**
     * A row that is settled when it is written: a webhook that had no attempt's row before it.
     */
    public function insertSettled(int $orderId, string $providerKey, Commerce2PaymentOutcome $outcome): int
    {
        $currency = \is_scalar($outcome->currency) ? (string) $outcome->currency : '';
        // The currency's id where the store has the currency the provider reported
        $reported = ($currency !== '') ? $this->currencies->find($currency) : null;

        $id = $this->insertRow([
            'order_id' => $orderId,
            'provider_key' => $providerKey,
            'provider_id' => null,
            'status' => 'paid',
            'amount' => \is_scalar($outcome->amount) ? (string) \round((float) $outcome->amount, 4) : '0',
            'currency' => $currency,
            'currency_id' => ($reported !== null) ? $reported->id : null,
            'transaction_id' => self::textOrNull($outcome->transactionId),
            'raw_response' => ($outcome->raw !== null) ? self::json($outcome->raw) : null,
        ]);

        $this->changeTimes->touchOrders([$orderId]);
        $this->changed($id, null, 'paid');

        return $id;
    }

    /**
     * A row's status, with the outcome's transaction and what the provider said (both kept as they are when the
     * outcome has none).
     *
     * @param string|null $status Null leaves the status as it is; `payment.status_changed` is told all the same,
     *                            as it always was for an outcome without a status
     */
    public function update(int $paymentId, Commerce2PaymentOutcome $outcome, ?string $status): void
    {
        $from = $this->getStatus($paymentId);
        $columns = [];

        if ($status !== null) {
            $columns['status'] = $status;
        }

        $transactionId = self::textOrNull($outcome->transactionId);

        if ($transactionId !== null) {
            $columns['transaction_id'] = $transactionId;
        }

        if ($outcome->raw !== null) {
            $columns['raw_response'] = self::json($outcome->raw);
        }

        $this->updateRow($paymentId, $columns);
        $this->childChangeTimes->touchOwnersOf(self::TABLE, [$paymentId]);
        $this->changed($paymentId, $from, $status);
    }

    /**
     * A row's status alone.
     */
    public function setStatus(int $paymentId, string $status): void
    {
        $from = $this->getStatus($paymentId);

        $this->updateRow($paymentId, ['status' => $status]);
        $this->childChangeTimes->touchOwnersOf(self::TABLE, [$paymentId]);
        $this->changed($paymentId, $from, $status);
    }

    /**
     * Keeps what a started payment hands the customer's page (instructions of an offline method, the payload of
     * card fields or of a further step) on the attempt's row, so that the confirmation page and the payment page
     * read it back without asking the provider again. No status changes, nobody is told.
     */
    public function storeResultPayload(int $paymentId, Commerce2PaymentResult $result): void
    {
        $payload = ['action' => $result->action];

        if ($result->instructionsHtml !== null) {
            $payload['instructionsHtml'] = $result->instructionsHtml;
        }

        if ($result->clientPayload !== null) {
            $payload['clientPayload'] = $result->clientPayload;
        }

        if ($result->message !== null) {
            $payload['message'] = $result->message;
        }

        $this->updateRow($paymentId, ['raw_response' => self::json($payload)]);
    }

    /**
     * @return string|null The row's status now; null for a row that is not there
     */
    public function getStatus(int $paymentId): ?string
    {
        return $this->database->getValue('SELECT `status` FROM `' . self::TABLE . '` WHERE `id` = :id', ['id' => $paymentId]);
    }

    /**
     * The order's open attempt: the latest row that is initiated or pending.
     */
    public function getOpenAttempt(int $orderId): ?Row
    {
        return Row::of($this->database->getRow(
            'SELECT * FROM `' . self::TABLE . "` WHERE `order_id` = :order AND `status` IN ('initiated', 'pending') ORDER BY `id` DESC LIMIT 1",
            ['order' => $orderId]
        ));
    }

    /**
     * @return int How many attempts of the order are open (initiated or pending)
     */
    public function countOpenAttempts(int $orderId): int
    {
        return (int) $this->database->getValue(
            'SELECT COUNT(*) FROM `' . self::TABLE . "` WHERE `order_id` = :order AND `status` IN ('initiated', 'pending')",
            ['order' => $orderId]
        );
    }

    /**
     * @return int The id of the order's latest attempt; 0 for an order without one
     */
    public function getLatestId(int $orderId): int
    {
        return (int) $this->database->getValue('SELECT `id` FROM `' . self::TABLE . '` WHERE `order_id` = :order ORDER BY `id` DESC LIMIT 1', ['order' => $orderId]);
    }

    /**
     * The row an outcome belongs to: the one of the id, else the one of the provider's transaction (a webhook; the
     * table lets a provider's transaction be there once), else the order's open attempt.
     *
     * @param int|null $paymentId     The attempt's row when the caller knows it
     * @param mixed    $transactionId The provider's transaction as the outcome has it
     */
    public function resolve(?int $paymentId, string $providerKey, mixed $transactionId, int $orderId): ?Row
    {
        if ($paymentId) {
            $row = Row::of($this->database->getRow('SELECT * FROM `' . self::TABLE . '` WHERE `id` = :id', ['id' => $paymentId]));

            if ($row !== null) {
                return $row;
            }
        }

        $transactionId = self::textOrNull($transactionId);

        if ($transactionId !== null && $transactionId !== '') {
            $row = Row::of($this->database->getRow(
                'SELECT * FROM `' . self::TABLE . '` WHERE `provider_key` = :key AND `transaction_id` = :transaction LIMIT 1',
                ['key' => $providerKey, 'transaction' => $transactionId]
            ));

            if ($row !== null) {
                return $row;
            }
        }

        // The latest still-open attempt of the order (a webhook with no transaction echoed on our side)
        return $this->getOpenAttempt($orderId);
    }

    /**
     * Records the chosen provider on the order (the transaction is stamped only when it settles).
     */
    public function stampOrderProvider(int $orderId, string $providerKey): void
    {
        $this->database->run('UPDATE `#__cbx_order` SET `payment_provider_key` = :key WHERE `id` = :id', ['key' => $providerKey, 'id' => $orderId]);
        $this->changeTimes->touchOrders([$orderId]);
    }

    /**
     * payment.status_changed, when the status did change (a new row changes from null).
     */
    protected function changed(int $paymentId, ?string $from, ?string $to): void
    {
        if ($from === $to) {
            return;
        }

        $awaiting = (int) $this->database->getValue(
            'SELECT o.`awaiting_payment` FROM `' . self::TABLE . '` AS p JOIN `#__cbx_order` AS o ON o.`id` = p.`order_id` WHERE p.`id` = :id',
            ['id' => $paymentId]
        );

        if ($awaiting === 1) {
            return;
        }

        $this->webhooks->emit(WebhookEvents::PAYMENT_STATUS_CHANGED, $paymentId, ['status' => [$from, (string) $to]], [], (string) $to);
    }

    /**
     * @param array<string, int|string|null> $columns Without the times and the request's key, which every new row
     *                                                gets here
     * @return int The new row's id
     */
    protected function insertRow(array $columns): int
    {
        $columns['created_at'] = $this->now();
        $columns['updated_at'] = $this->now();
        $columns['request_key'] = \bin2hex(\random_bytes(8));

        $names = [];
        $places = [];

        foreach (\array_keys($columns) as $column) {
            $names[] = $this->database->quoteName($column);
            $places[] = ':' . $column;
        }

        return $this->database->insert(
            'INSERT INTO `' . self::TABLE . '` (' . \implode(', ', $names) . ') VALUES (' . \implode(', ', $places) . ')',
            $columns
        );
    }

    /**
     * @param array<string, string> $columns What changes; the row's change time is added
     */
    protected function updateRow(int $paymentId, array $columns): void
    {
        $columns['updated_at'] = $this->now();
        $set = [];

        foreach (\array_keys($columns) as $column) {
            $set[] = $this->database->quoteName($column) . ' = :' . $column;
        }

        $this->database->run('UPDATE `' . self::TABLE . '` SET ' . \implode(', ', $set) . ' WHERE `id` = :id', $columns + ['id' => $paymentId]);
    }

    /**
     * @return string|null A transaction id, a status: the text of a plain value; null for none and for what is no
     *                     plain value
     */
    protected static function textOrNull(mixed $value): ?string
    {
        return \is_scalar($value) ? (string) $value : null;
    }

    /**
     * What the provider said, as the ledger keeps it.
     */
    protected static function json(mixed $value): string
    {
        return (string) \json_encode($value, JSON_UNESCAPED_SLASHES);
    }
}
