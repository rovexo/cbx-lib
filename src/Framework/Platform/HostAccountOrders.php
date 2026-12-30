<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use Rovexo\CbxCore\Customer\AccountOrders\AccountOrder;
use Rovexo\CbxCore\Customer\AccountOrders\AccountOrderDetail;
use Rovexo\CbxCore\Customer\AccountOrders\AccountOrderFilter;

/**
 * The host's own orders of shop accounts, for the customer area's Orders tab, on a host that runs the shop itself
 * (the host has the checkout, HostCommerce::hostOwnsCheckout()). The host keeps these orders; ConfigBox only lists
 * them, for the accounts the customer area names (Customer\AccountOrders\AccountOrders decides who sees whose).
 *
 * Only on such a host: ask the container whether it has this interface.
 *
 * Every method that takes accounts reads only orders of those accounts: an order of another account is not found,
 * whatever its number. A guest's order (no account) is never found. An empty list of accounts finds nothing.
 */
interface HostAccountOrders
{
    /**
     * The newest first.
     *
     * @param list<int> $hostUserIds The accounts whose orders are listed (HostUsers' ids)
     * @return list<AccountOrder>
     */
    public function getAccountOrders(array $hostUserIds, AccountOrderFilter $filter, int $limit, int $offset): array;

    /**
     * @param list<int> $hostUserIds
     */
    public function countAccountOrders(array $hostUserIds, AccountOrderFilter $filter): int;

    /**
     * @param list<int> $hostUserIds
     * @return AccountOrder|null null when there is no such order, or it is no order of these accounts
     */
    public function getAccountOrder(string $hostOrderRef, array $hostUserIds): ?AccountOrder;

    /**
     * What CBX shows of an order where the host's own page does not show it (canShowHostOrderView() is false): the
     * parts of an order that other extensions of the host rarely change.
     *
     * @param list<int> $hostUserIds
     * @return AccountOrderDetail|null null as getAccountOrder()
     */
    public function getAccountOrderDetail(string $hostOrderRef, array $hostUserIds): ?AccountOrderDetail;

    /**
     * @return array<string, string> The statuses an order can have, code => label in the visitor's language
     */
    public function getAccountOrderStatuses(): array;

    /**
     * @return string The host's own page of the signed-in account's orders
     */
    public function getAccountOrdersPageUrl(): string;

    /**
     * Whether the host's own page of the order (AccountOrder::$viewUrl, shown in a frame) shows the order to this
     * account. False where the host shows it to nobody but the account that ordered and the viewer is a colleague
     * of it, or where the order's status is one the host does not show: CBX shows AccountOrderDetail then.
     */
    public function canShowHostOrderView(string $hostOrderRef, int $viewerHostUserId): bool;
}
