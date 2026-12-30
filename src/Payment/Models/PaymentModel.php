<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Payment\Models;

use ConfigboxCurrencyHelper;
use ConfigboxModelOrderrecord;
use ConfigboxModelPaymentMethods;
use ConfigboxOrderData;
use ConfigboxPaymentmethodData;
use ConfigboxPaymentRegistry;
use ConfigboxPaymentSecrets;
use ConfigboxProviderSettings;
use ConfigboxUserData;
use ConfigboxUserHelper;
use Exception;
use KLog;
use KStorage;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Pricing\PriceThenOrdering;
use stdClass;

/**
 * The payment methods of the classic checkout: those for the address's country and customer group, with their price.
 *
 * What it gives has the fields of ConfigboxPaymentmethodData.
 */
#[LegacyName('ConfigboxModelPayment')]
class PaymentModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'payment';

    /**
     * @param ConfigboxUserData|null $orderAddress null for the one of the current order
     * @param float|null $baseDeliveryAndOrder What a percentage is taken of: the order with its delivery, in the base
     *                                         currency. null for the current order's
     * @return list<stdClass> Cheapest first. None when there is no current order to ask
     * @see ConfigboxPaymentmethodData
     */
    public function getPaymentOptions($orderAddress = null, $baseDeliveryAndOrder = null)
    {
        $orders = KenedoModel::getModel(ConfigboxModelOrderrecord::class);
        $orderAddress = $orderAddress ?: $orders->getOrderRecord($orders->getId())?->orderAddress;
        $order = $baseDeliveryAndOrder === null ? $orders->getOrderRecord($orders->getSessionOrderId()) : null;

        if (!$orderAddress || ($baseDeliveryAndOrder === null && $order === null)) {
            return [];
        }

        $baseDeliveryAndOrder ??= $order ? $this->getOrderTotal($order) : 0;

        $records = KenedoModel::getModel(ConfigboxModelPaymentMethods::class)->getRecords([
            'country_ids' => $orderAddress->billing_country_id,
            'customer_group_ids' => $orderAddress->group_id,
            'published' => '1',
        ]);
        $methods = [];

        foreach ($records as $record) {
            if ($this->canTakePayments($record)) {
                $methods[] = $this->getAugmentedPaymentMethod($record, $baseDeliveryAndOrder, $orderAddress);
            }
        }

        return Cbx::get(PriceThenOrdering::class)->sort($methods);
    }

    /**
     * @param int $paymentId payment method id
     * @param float $baseDeliveryAndOrder As in getPaymentOptions()
     * @param ConfigboxUserData $orderAddress
     * @return stdClass
     * @throws Exception when there is no such method
     * @see ConfigboxPaymentmethodData
     */
    public function getPaymentOption($paymentId, $baseDeliveryAndOrder, $orderAddress)
    {
        $record = KenedoModel::getModel(ConfigboxModelPaymentMethods::class)->getRecord($paymentId);

        if ($record === null) {
            throw new Exception('There is no payment method with the ID ' . $paymentId . '.');
        }

        return $this->getAugmentedPaymentMethod($record, $baseDeliveryAndOrder, $orderAddress);
    }

    /**
     * @return float|int The order with its delivery: net where it is free of VAT, else gross
     */
    protected function getOrderTotal(ConfigboxOrderData $order)
    {
        return $order->isVatFree
            ? $order->baseTotalNet + ($order->delivery->basePriceNet ?? 0)
            : $order->baseTotalGross + ($order->delivery->basePriceGross ?? 0);
    }

    /**
     * Whether the method's provider is there and set up. The store can save a method that is not (its form shows a
     * warning), but a customer must never get to a provider that cannot take the payment.
     */
    protected function canTakePayments(stdClass $record): bool
    {
        if (empty($record->provider)) {
            return true;
        }

        try {
            return (bool) ConfigboxPaymentRegistry::getProvider($record->provider)->isConfigured(ConfigboxProviderSettings::readBlob((string) $record->params));
        } catch (Exception $e) {
            // The provider's folder has gone since the method was saved: hidden, rather than a checkout that fails
            KLog::log('Payment method ' . $record->id . ' names unavailable provider "' . $record->provider . '": ' . $e->getMessage(), 'warning');

            return false;
        }
    }

    /**
     * @param stdClass $baseData The method's record
     * @param float $baseDeliveryAndOrder
     * @param ConfigboxUserData $orderAddress
     * @return stdClass
     */
    protected function getAugmentedPaymentMethod($baseData, $baseDeliveryAndOrder, $orderAddress)
    {
        $method = clone $baseData;
        // A payment option travels to templates, the cart and JSON responses: it carries the method's settings
        // without credentials (connectors read those from the live method at payment time)
        $method->params = ConfigboxPaymentSecrets::stripForOrder((string) $method->connector_name, (string) ($method->provider ?? ''), (string) $method->params);
        $method->settings = new KStorage(ConfigboxProviderSettings::parseBlob($method->params));

        $price = $method->price;
        unset($method->price);

        $method->basePriceNet = \round($price + $baseDeliveryAndOrder * $method->percentage / 100, 4);

        if ($method->price_min != 0 && $price < $method->price_min) {
            $method->basePriceNet = $method->price_min;
        }

        if ($method->price_max != 0 && $price > $method->price_max) {
            $method->basePriceNet = $method->price_max;
        }

        $method->taxRate = ConfigboxUserHelper::getTaxRate($method->taxclass_id, $orderAddress);
        $method->basePriceTax = $method->basePriceNet * $method->taxRate / 100;
        $method->basePriceGross = $method->basePriceNet + $method->basePriceTax;

        $priced = $method;
        ConfigboxCurrencyHelper::appendCurrencyPrices($priced);

        return $method;
    }
}
