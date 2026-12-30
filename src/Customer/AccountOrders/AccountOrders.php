<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountOrders;

use KenedoObserver;
use Rovexo\CbxCore\Customer\Area\CustomerArea;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\BuyingCompanies\SuspendedAccounts;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\HostAccountOrders;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * The host's orders in the customer area's Orders tab, on a host that runs the shop itself and lists its orders
 * (Framework\Platform\HostAccountOrders): every order of the person's shop account, and of the accounts of the
 * colleagues in their buying company - all their orders count as the company's.
 *
 * Who sees whose is decided here, from the person's party and the buying company they are a member of now
 * (Memberships, the rule the quotes and CBX's orders follow): a former member sees only their own, a guest none.
 * Every order is asked for with these accounts again when it is opened, so an order's number alone shows nothing.
 *
 * The setting customer_area_shop_orders switches it off for a store whose orders the list does not suit: the Orders
 * tab opens the host's own page of the account's orders then.
 *
 * Events (KenedoObserver):
 *   onCbxAccountOrdersListed (list<AccountOrder> &$orders, int $partyId)   after the rows of a page are read
 *   onCbxAccountOrderOpened  (AccountOrder &$order, int $partyId, bool &$framed) before an order's page shows
 *     - $framed false shows CBX's own detail (AccountOrderDetail) instead of the host's page in the frame
 */
class AccountOrders
{
    public const SETTING = 'customer_area_shop_orders';

    public const EVENT_LISTED = 'onCbxAccountOrdersListed';

    public const EVENT_OPENED = 'onCbxAccountOrderOpened';

    public function __construct(
        protected Database $database,
        protected CommerceSettings $settings,
        protected HostCommerce $hostCommerce,
        protected Memberships $memberships,
        protected CustomerArea $area,
        protected SuspendedAccounts $suspended,
        protected ?HostAccountOrders $host = null
    ) {
    }

    /**
     * Whether the host lists its orders here at all, whatever the setting says.
     */
    public function isAvailable(): bool
    {
        return $this->availableHost() !== null;
    }

    /**
     * The host's orders, where it lists them and runs the checkout.
     */
    protected function availableHost(): ?HostAccountOrders
    {
        return ($this->host !== null && $this->hostCommerce->hostOwnsCheckout()) ? $this->host : null;
    }

    /**
     * Whether the Orders tab lists the host's orders (instead of CBX's own).
     */
    public function isShownInArea(): bool
    {
        return $this->isAvailable() && $this->settings->get(self::SETTING, '1') !== '0';
    }

    /**
     * Whether the Orders tab leads to the host's own page of the account's orders (the setting is off).
     */
    public function opensHostPage(): bool
    {
        return $this->isAvailable() && $this->settings->get(self::SETTING, '1') === '0';
    }

    public function getHostPageUrl(): string
    {
        return $this->host?->getAccountOrdersPageUrl() ?? '';
    }

    /**
     * @return array<string, string> code => label
     */
    public function getStatuses(): array
    {
        return $this->availableHost()?->getAccountOrderStatuses() ?? [];
    }

    /**
     * The shop accounts whose orders a person sees: their own, and those of the other members of their buying
     * company. Accounts of former members and of people without an account are not among them. A suspended person
     * sees none: the customer area stops them at its door, but the host's own order page asks here without it.
     * Not remembered: Memberships remembers for the request and forgets after a change.
     *
     * @return list<int> Empty for a party without an account
     */
    public function getAccountsSeenBy(int $partyId): array
    {
        if ($partyId <= 0) {
            return [];
        }

        $own = $this->accountOfParty($partyId);
        if ($own <= 0 || $this->suspended->isAccountSuspended($own)) {
            return [];
        }

        $accounts = [$own];
        $colleagues = array_map('intval', $this->memberships->getColleagueIds($partyId));
        if ($colleagues) {
            $rows = $this->database->getColumn(
                'SELECT DISTINCT `platform_user_id` FROM `#__cbx_party` WHERE `id` IN (' . implode(',', $colleagues) . ') AND `platform_user_id` > 0'
            );
            foreach ($rows as $account) {
                $accounts[] = (int) $account;
            }
        }

        return array_values(array_unique($accounts));
    }

    /**
     * The same, asked by the shop account (for the host, which knows its signed-in account): the accounts of the
     * account's buying company, the account among them.
     *
     * @return list<int> Empty where CBX knows no person of that account
     */
    public function getAccountsSeenByAccount(int $hostUserId): array
    {
        if ($hostUserId <= 0) {
            return [];
        }

        $partyId = (int) $this->database->getValue(
            "SELECT `id` FROM `#__cbx_party` WHERE `platform_user_id` = :account AND `kind` = 'person' ORDER BY `id` LIMIT 1",
            ['account' => $hostUserId]
        );

        return ($partyId > 0) ? $this->getAccountsSeenBy($partyId) : [];
    }

    /**
     * Whether two shop accounts belong to one buying company now. False for the same account: a colleague is
     * somebody else.
     */
    public function areColleagues(int $hostUserId, int $otherHostUserId): bool
    {
        if ($hostUserId <= 0 || $otherHostUserId <= 0 || $hostUserId === $otherHostUserId) {
            return false;
        }

        return \in_array($otherHostUserId, $this->getAccountsSeenByAccount($hostUserId), true);
    }

    /**
     * @return list<AccountOrder> The newest first, with CBX's copy and quote where there are some
     */
    public function list(int $partyId, AccountOrderFilter $filter, int $limit, int $offset = 0): array
    {
        $accounts = $this->getAccountsSeenBy($partyId);

        $host = $this->availableHost();
        if (!$accounts || $host === null || $limit <= 0) {
            return [];
        }

        $orders = $this->withCbxLinks($host->getAccountOrders($accounts, $filter, $limit, $offset));

        KenedoObserver::triggerEvent(self::EVENT_LISTED, [&$orders, $partyId]);

        return array_values($orders);
    }

    public function count(int $partyId, AccountOrderFilter $filter): int
    {
        $accounts = $this->getAccountsSeenBy($partyId);

        $host = $this->availableHost();

        return ($accounts && $host !== null) ? $host->countAccountOrders($accounts, $filter) : 0;
    }

    /**
     * One order, if the person sees it: asked for with the person's accounts again.
     */
    public function find(int $partyId, string $hostOrderRef): ?AccountOrder
    {
        $accounts = $this->getAccountsSeenBy($partyId);

        $host = $this->availableHost();
        if (!$accounts || trim($hostOrderRef) === '' || $host === null) {
            return null;
        }

        $order = $host->getAccountOrder($hostOrderRef, $accounts);

        return ($order !== null) ? $this->withCbxLinks([$order])[0] : null;
    }

    /**
     * Whether the host's own page shows the order to the person, in the frame (else CBX's detail shows).
     */
    public function showsHostView(int $partyId, AccountOrder $order): bool
    {
        $viewer = $this->accountOfParty($partyId);

        return $viewer > 0 && $order->viewUrl !== '' && $this->host !== null && $this->host->canShowHostOrderView($order->hostOrderRef, $viewer);
    }

    public function detail(int $partyId, string $hostOrderRef): ?AccountOrderDetail
    {
        $accounts = $this->getAccountsSeenBy($partyId);

        $host = $this->availableHost();
        if (!$accounts || trim($hostOrderRef) === '' || $host === null) {
            return null;
        }

        $detail = $host->getAccountOrderDetail($hostOrderRef, $accounts);

        return ($detail !== null) ? $detail->withOrder($this->withCbxLinks([$detail->order])[0]) : null;
    }

    /**
     * Fires onCbxAccountOrderOpened: an observer may change what is shown of the order, and whether in the frame.
     *
     * @return array{0: AccountOrder, 1: bool} The order to show, and whether in the frame
     */
    public function open(int $partyId, AccountOrder $order, bool $framed): array
    {
        KenedoObserver::triggerEvent(self::EVENT_OPENED, [&$order, $partyId, &$framed]);

        return [$order, (bool) $framed];
    }

    /**
     * @return string The order's page in the customer area (before routing)
     */
    public function getOrderLink(string $hostOrderRef): string
    {
        return $this->area->getLink('orders', ['order_ref' => $hostOrderRef]);
    }

    /**
     * The host's order a quote became, for the quote's page: where the host lists its orders here.
     *
     * @param object $quote The quote's row (host_order_ref, converted_order_id)
     * @return string The order's number in the host; '' where there is none
     */
    public function getHostOrderRefOfQuote(object $quote): string
    {
        if (!$this->isShownInArea()) {
            return '';
        }

        $ref = trim((string) ($quote->host_order_ref ?? ''));
        if ($ref === '' && !empty($quote->converted_order_id)) {
            $ref = trim((string) $this->database->getValue(
                'SELECT `host_order_ref` FROM `#__cbx_order` WHERE `id` = :id',
                ['id' => (int) $quote->converted_order_id]
            ));
        }

        return $ref;
    }

    protected function accountOfParty(int $partyId): int
    {
        return (int) $this->database->getValue('SELECT `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id', ['id' => $partyId]);
    }

    /**
     * CBX's copy of each order, and the quote it came from: by the host's number, on CBX's order or on the quote.
     *
     * @param list<AccountOrder> $orders
     * @return list<AccountOrder>
     */
    protected function withCbxLinks(array $orders): array
    {
        $refs = [];
        foreach ($orders as $order) {
            if ($order->hostOrderRef !== '') {
                $refs[$order->hostOrderRef] = true;
            }
        }

        if (!$refs) {
            return $orders;
        }

        $values = [];
        $marks = [];
        foreach (array_keys($refs) as $i => $ref) {
            $values['r' . $i] = (string) $ref;
            $marks[] = ':r' . $i;
        }
        $in = implode(',', $marks);

        $copies = [];
        foreach ($this->database->getRows(
            'SELECT o.`id`, o.`host_order_ref`, o.`origin_quote_id` FROM `#__cbx_order` AS o WHERE o.`host_order_ref` IN (' . $in . ') ORDER BY o.`id`',
            $values
        ) as $row) {
            $copies[(string) $row['host_order_ref']] ??= $row;
        }

        $quotes = [];
        foreach ($this->database->getRows(
            'SELECT q.`id`, q.`quote_number`, q.`host_order_ref` FROM `#__cbx_quote` AS q WHERE q.`host_order_ref` IN (' . $in . ') ORDER BY q.`id`',
            $values
        ) as $row) {
            $quotes[(string) $row['host_order_ref']] ??= $row;
        }

        $quoteIds = [];
        foreach ($copies as $copy) {
            if (!empty($copy['origin_quote_id'])) {
                $quoteIds[] = (int) $copy['origin_quote_id'];
            }
        }
        $numbers = [];
        if ($quoteIds) {
            foreach ($this->database->getRows('SELECT `id`, `quote_number` FROM `#__cbx_quote` WHERE `id` IN (' . implode(',', array_unique($quoteIds)) . ')') as $row) {
                $numbers[(int) $row['id']] = (string) $row['quote_number'];
            }
        }

        $linked = [];
        foreach ($orders as $order) {
            $copy = $copies[$order->hostOrderRef] ?? null;
            $quote = $quotes[$order->hostOrderRef] ?? null;
            $quoteId = ($quote !== null) ? (int) $quote['id'] : (!empty($copy['origin_quote_id']) ? (int) $copy['origin_quote_id'] : null);
            $quoteNumber = ($quote !== null) ? (string) $quote['quote_number'] : (($quoteId !== null) ? ($numbers[$quoteId] ?? '') : '');
            $linked[] = $order->withCbxLinks(($copy !== null) ? (int) $copy['id'] : null, $quoteId, $quoteNumber);
        }

        return $linked;
    }
}
