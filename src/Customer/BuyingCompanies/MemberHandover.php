<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use ConfigboxCommerce2Provisional;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What goes to an administrator when a member is taken out of a buying company: the member's quotes and
 * orders - those they wrote, and those they are the customer of unless a sales partner made them for them.
 *
 * The confirmation of "Remove" says the numbers counted here, with the condition MemberRemoval moves by, so
 * it never promises another number.
 */
class MemberHandover
{
    /** Whose documents move, in a statement with the values `author` and `customer` (both the member's party) */
    public const MOVES = '(`author_party_id` = :author OR (`customer_party_id` = :customer AND `sales_partner_id` IS NULL))';

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return array{quotes: int, orders: int} How many quotes and orders would go to the administrator; orders
     *                                         that wait for their payment are not counted
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getHandoverCounts')]
    public function getCounts(int $memberPartyId): array
    {
        $whose = ['author' => $memberPartyId, 'customer' => $memberPartyId];

        return [
            'quotes' => (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_quote` WHERE ' . self::MOVES, $whose),
            'orders' => (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_order` WHERE ' . self::MOVES . ' AND ' . $this->getVisibleOrdersSql(), $whose),
        ];
    }

    /**
     * What the confirmation of "Remove" says: where the person's quotes and orders go, and what ends.
     *
     * @param string $name The member's name
     * @param array{quotes: int, orders: int} $counts getCounts()
     */
    #[LegacyName('ConfigboxCommerce2Mandate::describeRemoval')]
    public function describeRemoval(string $name, array $counts): string
    {
        $what = $this->describeCounts($counts);
        $text = \sprintf(KText::_('COMMERCE2_COMPANY_REMOVE_CONFIRM_LEAD', 'Take %s out of the company account?'), $name);

        if ($what !== '') {
            $text .= ' ' . \sprintf(KText::_('COMMERCE2_COMPANY_REMOVE_CONFIRM_MOVE', 'Their %s move to you and stay with the company. They still show who made them.'), $what);
        } else {
            $text .= ' ' . KText::_('COMMERCE2_COMPANY_REMOVE_CONFIRM_NOTHING', 'They have no quotes or orders yet.');
        }

        return $text . ' ' . KText::_('COMMERCE2_COMPANY_REMOVE_CONFIRM_ACCESS', 'Their API keys and AI agent connections are switched off. Their shop login stays theirs, without access to the company.');
    }

    /**
     * "1 quote and 2 orders" - what getCounts() counted, in words.
     *
     * @param array{quotes: int, orders: int} $counts
     * @return string '' for nothing
     */
    #[LegacyName('ConfigboxCommerce2Mandate::describeCounts')]
    public function describeCounts(array $counts): string
    {
        $parts = [];

        if ($counts['quotes'] !== 0) {
            $parts[] = ($counts['quotes'] === 1) ? KText::_('COMMERCE2_COMPANY_COUNT_QUOTE_ONE', '1 quote') : \sprintf(KText::_('COMMERCE2_COMPANY_COUNT_QUOTES', '%s quotes'), $counts['quotes']);
        }

        if ($counts['orders'] !== 0) {
            $parts[] = ($counts['orders'] === 1) ? KText::_('COMMERCE2_COMPANY_COUNT_ORDER_ONE', '1 order') : \sprintf(KText::_('COMMERCE2_COMPANY_COUNT_ORDERS', '%s orders'), $counts['orders']);
        }

        return \implode(KText::_('COMMERCE2_COMPANY_COUNT_AND', ' and '), $parts);
    }

    /**
     * @return string The condition that leaves out the orders that wait for their payment
     */
    protected function getVisibleOrdersSql(): string
    {
        return (string) ConfigboxCommerce2Provisional::sqlVisible();
    }
}
