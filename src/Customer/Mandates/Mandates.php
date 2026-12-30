<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Mandates;

use ConfigboxCommerce2Provisional;
use KenedoObserver;
use Rovexo\CbxCore\Agents\Connections\MonthlyOrderTotals;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\Currency\BaseCurrencyAmounts;

/**
 * What somebody may commit by themselves - their mandate.
 *
 * A binding act (accepting a quote, placing an order) is checked against the mandate of whoever does it. A
 * mandate has up to four ceilings, all net and in the store's currency:
 *
 *   the company's, per order     what a buying company allows this member per order
 *   the company's, per month     what the member may order per calendar month, orders already placed counted in
 *   the connection's, per order  what the customer allowed the AI agent that acts (ConnectionCeilings)
 *   the connection's, per month  the same per calendar month, the agent's own orders counted in
 *
 * Per order the lower of the two applies. The connection's ceilings count only where an agent acts. No
 * ceiling set anywhere means no limit: a store that uses none of this behaves as before.
 *
 * Orders placed outside ConfigBox's own checkout count in the company's month as well: whoever knows them adds them with
 * the event onCbxMonthlyOrderedNet($partyId, $since, &$net) - Magento's module does for the orders of its checkout.
 *
 * Above the mandate nothing is refused - it waits for an approval (MandateExcess says why,
 * Sales\Approvals\Company does the rest).
 */
class Mandates
{
    public function __construct(
        protected Database $database,
        protected Memberships $memberships,
        protected ConnectionCeilings $ceilings,
        protected MonthlyOrderTotals $agentTotals,
        protected BaseCurrencyAmounts $baseAmounts
    ) {
    }

    /**
     * What somebody may commit, right now.
     *
     * @param bool $viaConnection Whether an AI agent acts (its ceilings count) or the person in the shop
     * @return array{perOrder: float|null, perOrderSource: string|null, perMonth: float|null, orderedThisMonth: float, role: string|null, company: string|null, connectionPerMonth: float|null, connectionOrderedThisMonth: float}
     *               perOrderSource: connection | company; role and company: of the person's buying company,
     *               null without one; orderedThisMonth is counted only where the company set a limit per
     *               month, connectionOrderedThisMonth only where the connection has one
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getMandate')]
    public function getOf(int $partyId, bool $viaConnection = false): array
    {
        $membership = Row::of($this->memberships->getOf($partyId));

        $mandate = [
            'perOrder' => null,
            'perOrderSource' => null,
            'perMonth' => null,
            'orderedThisMonth' => 0.0,
            'role' => ($membership !== null) ? $membership->string('role') : null,
            'company' => ($membership !== null) ? $membership->string('company_name') : null,
            'connectionPerMonth' => null,
            'connectionOrderedThisMonth' => 0.0,
        ];

        $connectionPerOrder = $this->ceilings->getPerOrder();
        $connectionPerMonth = $this->ceilings->getPerMonth();

        // What the customer lets this agent order per calendar month
        if ($viaConnection && $connectionPerMonth !== null) {
            $mandate['connectionPerMonth'] = $connectionPerMonth;
            $mandate['connectionOrderedThisMonth'] = $this->agentTotals->getOrderedThisMonth($partyId);
        }

        if ($membership !== null && $membership->raw('order_limit_net') !== null) {
            $mandate['perOrder'] = $membership->float('order_limit_net');
            $mandate['perOrderSource'] = 'company';
        }

        if ($viaConnection && $connectionPerOrder !== null && ($mandate['perOrder'] === null || $connectionPerOrder < $mandate['perOrder'])) {
            $mandate['perOrder'] = $connectionPerOrder;
            $mandate['perOrderSource'] = 'connection';
        }

        if ($membership !== null && $membership->raw('order_limit_month_net') !== null) {
            $mandate['perMonth'] = $membership->float('order_limit_month_net');
            $mandate['orderedThisMonth'] = $this->withOrdersFromElsewhere($partyId, (float) $this->database->getValue(
                'SELECT COALESCE(SUM(' . $this->baseAmounts->sqlFor('`total_net`') . "), 0) FROM `#__cbx_order`
                WHERE `created_by_party_id` = :person AND `status` != 'cancelled' AND " . $this->getVisibleOrdersSql() . '
                AND `created_at` >= :since',
                ['person' => $partyId, 'since' => $this->getMonthStart()]
            ));
        }

        return $mandate;
    }

    /**
     * @param float $net What the person ordered in ConfigBox this month: net, in the store's currency
     * @return float The same with what the observers of onCbxMonthlyOrderedNet added
     */
    protected function withOrdersFromElsewhere(int $partyId, float $net): float
    {
        $total = $this->askObservers($partyId, $net);

        return \is_numeric($total) ? (float) $total : $net;
    }

    /**
     * @return mixed What the observers of onCbxMonthlyOrderedNet left in the sum's place
     */
    protected function askObservers(int $partyId, float $net): mixed
    {
        KenedoObserver::triggerEvent('onCbxMonthlyOrderedNet', [$partyId, $this->getMonthStart(), &$net]);

        return $net;
    }

    /**
     * @return string The first moment of the calendar month, UTC
     */
    protected function getMonthStart(): string
    {
        return \gmdate('Y-m-01 00:00:00');
    }

    /**
     * @return string The condition that leaves out the orders that wait for their payment
     */
    protected function getVisibleOrdersSql(): string
    {
        return (string) ConfigboxCommerce2Provisional::sqlVisible();
    }
}
