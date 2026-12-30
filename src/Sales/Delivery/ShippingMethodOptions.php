<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The store's shipping methods (Settings, Shipping) as delivery options of the Commerce checkout.
 */
class ShippingMethodOptions implements DeliveryOptionSource
{
    /** The method's own columns and what the classic rule adds to a row: everything else is a store's own field */
    protected const CORE_FIELDS = [
        'id', 'shipper_id', 'zone_id', 'minweight', 'maxweight', 'deliverytime', 'price', 'taxclass_id', 'published',
        'external_id', 'ordering', 'is_pickup', 'pickup_address', 'title', 'rateTitle', 'shipperTitle', 'taxRate',
        'basePriceNet', 'basePriceTax', 'basePriceGross', 'priceNet', 'priceTax', 'priceGross',
    ];
    public function __construct(protected ClassicDeliveryMethods $methods)
    {
    }

    public function getOptions(DeliveryContext $context): array
    {
        if (!$context->hasAddress()) {
            return [];
        }

        // The classic rules read the delivery country from a customer record
        $fields = ($context->customer !== null) ? get_object_vars($context->customer) : [];
        $fields['shipping_country_id'] = $context->countryId;
        $fields['shipping_state_id'] = $context->stateId;
        $address = (object) $fields;

        $options = [];

        foreach ($this->methods->getForAddress($context->cartId, $address, $context->weight) as $method) {
            $options[] = $this->toOption($method);
        }

        return $options;
    }

    /**
     * A shipping method as the classic rule gives it, as an option. The fields a store added to the method
     * (model_property_customization/shippingmethods.php) go along in ->extra, and with the option onto the order.
     */
    protected function toOption(Row $method): DeliveryOption
    {
        $option = new DeliveryOption();
        $option->kind = DeliveryOption::KIND_METHOD;
        $option->methodId = $method->int('id');
        $option->key = DeliveryOption::KIND_METHOD . '-' . $option->methodId;
        $option->title = $method->string('rateTitle', $method->string('title'));
        $option->carrier = $method->string('shipperTitle');
        $option->note = $this->methods->getNote($option->methodId);
        $days = $method->intOrNull('deliverytime');
        $option->deliveryDays = ($days !== null && $days > 0) ? $days : null;
        $option->isPickup = $method->int('is_pickup') === 1;
        $option->pickupAddress = $option->isPickup ? $method->string('pickup_address') : '';
        $option->pickupNote = $option->isPickup ? $this->methods->getPickupNote($option->methodId) : '';
        $option->taxClassId = $method->int('taxclass_id');
        $option->ordering = $method->int('ordering');
        // As the classic checkout priced it; the service taxes it for the order's delivery country
        $option->setPrice($method->float('basePriceNet'), $method->float('taxRate'));

        foreach ($method->all() as $name => $value) {
            if (\is_string($name) && !\in_array($name, self::CORE_FIELDS, true) && (\is_scalar($value) || $value === null)) {
                $option->extra[$name] = $value;
            }
        }

        return $option;
    }
}
