<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use KenedoObject;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The quotes that wait for the store's prices, the one that has waited longest first.
 *
 * A regional sales manager gets the quotes of their own sales partners - and none where they look after no
 * sales partner.
 */
class QuotesAwaitingPrices
{
    public function __construct(protected RegionalManagers $managers, protected Database $database)
    {
    }

    /**
     * @return list<KenedoObject> `#__cbx_quote` rows (every value a text) with customer_name and author_name
     */
    public function getAll(): array
    {
        $narrow = '';
        $values = [];

        if ($this->managers->isRestricted()) {
            $partnerIds = \array_values(\array_map(static fn (mixed $id): int => \is_scalar($id) ? (int) $id : 0, $this->managers->getPartnerIds()));
            $narrow = ($partnerIds !== []) ? ' AND d.`sales_partner_id` IN (:partners)' : ' AND 0 = 1';
            $values = ($partnerIds !== []) ? ['partners' => $partnerIds] : [];
        }

        $rows = $this->database->getRows(
            'SELECT d.*, c.`display_name` AS `customer_name`, a.`display_name` AS `author_name`
            FROM `#__cbx_quote` AS d
            LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id`
            LEFT JOIN `#__cbx_party` AS a ON a.`id` = d.`author_party_id`
            WHERE d.`status` = \'requested\'' . $narrow . '
            ORDER BY d.`created_at`, d.`id`',
            $values
        );

        $quotes = [];

        foreach ($rows as $row) {
            $quotes[] = new KenedoObject($row);
        }

        return $quotes;
    }
}
