<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Whose the carts and classic orders are: a visitor who configured as a guest and then signed in takes their carts
 * and orders along into their account.
 */
class OrderOwnership
{
    /**
     * Hands the carts and classic orders of one customer to another.
     *
     * As it always was: the orders' own copies of the address (#__cbx_classic_order_users) keep the id of the customer
     * they were made for - the statement that would move them was written and never run.
     *
     * @return bool False when one of the two is no customer; true otherwise, also when both are the same
     */
    #[LegacyName('ConfigboxUserHelper::moveUserOrders')]
    public function move(int $fromCustomerId, int $toCustomerId): bool
    {
        if ($fromCustomerId === 0 || $toCustomerId === 0) {
            return false;
        }

        if ($fromCustomerId === $toCustomerId) {
            return true;
        }

        $db = KenedoPlatform::getDb();

        $db->setQuery('UPDATE `#__cbx_classic_order_records` SET `user_id` = ' . $toCustomerId . ' WHERE `user_id` = ' . $fromCustomerId);
        $db->query();

        $db->setQuery('UPDATE `#__cbx_carts` SET `user_id` = ' . $toCustomerId . ' WHERE `user_id` = ' . $fromCustomerId);
        $db->query();

        return true;
    }
}
