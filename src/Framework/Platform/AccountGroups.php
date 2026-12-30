<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The groups of the host a customer group of CBX can stand for: a customer's account is put into it. Only where an
 * account is to follow the customer group (Joomla's user groups, Magento's customer groups with their tax classes).
 */
interface AccountGroups
{
    /**
     * @return list<object> Each with id and title
     */
    public function getAccountGroups(): array;
}
