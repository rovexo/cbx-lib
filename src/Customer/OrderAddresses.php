<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KenedoModel;
use KenedoPlatform;
use KenedoValidationException;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use stdClass;

/**
 * The address a classic order keeps (#__cbx_classic_order_users): the customer's record as it was when the order
 * got it, with the order's own copies of country, state and salutation behind its details.
 *
 * An address that was read is remembered for the request and handed out as the same object each time. Writing one
 * is OrderAddressWriter's; after changing the table another way: forget().
 */
class OrderAddresses
{
    /** @var array<int, object> The addresses this request has read or written, by order id */
    protected array $addresses = [];

    public function __construct(
        protected NewCustomerRecords $newRecords,
        protected AddressDetails $details
    ) {
    }

    /**
     * The address of a classic order.
     *
     * @param int $orderId #__cbx_classic_order_records id
     * @param bool $withDetails Whether the details are added (AddressDetails, from the order's copies): country and
     *                          state names, the salutation ...
     * @param bool $init Whether an order without an address gets an empty one with the store's presets; it is
     *                   remembered like a stored one
     * @return object|null Null for an order without an address when $init is off
     */
    #[LegacyName('ConfigboxUserHelper::getOrderAddress')]
    public function get(int $orderId, bool $withDetails = true, bool $init = true): ?object
    {
        if (!isset($this->addresses[$orderId])) {
            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT * FROM `#__cbx_classic_order_users` WHERE `order_id` = ' . $orderId . ' LIMIT 1');
            $address = $db->loadObject();

            if (!\is_object($address)) {
                if (!$init) {
                    return null;
                }

                $address = $this->newRecords->blank();
            }

            $this->addresses[$orderId] = $address;
        }

        if ($withDetails) {
            $this->details->add($this->addresses[$orderId], $orderId);
        }

        return $this->addresses[$orderId];
    }

    /**
     * Keeps an address as the one of an order, as if it had been read (OrderAddressWriter, once it stored one).
     */
    public function remember(int $orderId, object $address): void
    {
        $this->addresses[$orderId] = $address;
    }

    /**
     * Forgets the address of one order, or all of them: the next get() reads the table again.
     *
     * @param int|null $orderId Null or 0 for all
     */
    #[LegacyName('ConfigboxUserHelper::resetOrderAddressCache')]
    public function forget(?int $orderId = null): void
    {
        if ($orderId) {
            unset($this->addresses[$orderId]);
        } else {
            $this->addresses = [];
        }
    }

    /**
     * Whether an address has everything the store asks for. An incomplete address is the normal state of a fresh
     * checkout, not an error: the customers' model refuses it, and that is the "no".
     *
     * @param stdClass $address A customer's record or an order's address
     * @param string $context What the address is for; the model's validation may ask for other fields by it
     */
    #[LegacyName('ConfigboxUserHelper::orderAddressComplete')]
    public function isComplete(object $address, string $context = 'checkout'): bool
    {
        $model = KenedoModel::getModel('ConfigboxModelCustomers');

        try {
            if (\method_exists($model, 'addStorePropertyValues')) {
                $model->addStorePropertyValues($address);
            }
            $model->validateData($address, $context);
        } catch (KenedoValidationException $e) {
            return false;
        }

        return true;
    }
}
