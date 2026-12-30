<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Pricing\QuotePricing\PricerNames;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\VisibleIds;

/**
 * The quotes that match a set of filters (QuoteListFilters) - one query for the storefront page "Quotes" of the
 * people who price and for the back office's Quotes.
 *
 * find() gives the rows of a page; getListCondition() gives the same filters as one SQL condition for the back
 * office's list, which is a Kenedo listing and takes plain conditions (ConfigboxModelQuote::getAccessWheres()).
 * What a set filter adds to the query is the filter's own (QuoteListFilter::getCondition()).
 *
 * @see docs/technical/com_configbox_quote_pricing.md
 */
class QuoteList
{
    /** The tables the lists' filters read */
    public const FROM = 'FROM `#__cbx_quote` AS q
			LEFT JOIN `#__cbx_party` AS c ON c.`id` = q.`customer_party_id`
			LEFT JOIN `#__cbx_company` AS sp ON sp.`id` = q.`sales_partner_id`
			LEFT JOIN `#__cbx_regional_sales_manager` AS m ON m.`id` = sp.`regional_sales_manager_id`';

    public function __construct(
        protected QuoteListFilters $filters,
        protected PricerNames $names,
        protected ManagerIdentity $managerIdentity,
        protected VisibleIds $visibleIds
    ) {
    }

    /**
     * The quotes that match, newest request first - narrowed to their own partners' for a regional
     * sales manager.
     *
     * @param array<array-key, mixed> $filters Raw, or cleaned by QuoteListFilters::clean()
     * @param int $limit At most 500 rows
     * @return array{rows: list<object>, total: int} rows: id, quote_number, status, pricing_mode, created_at,
     *         requested_at, released_at, released_by_user_id, released_in_back_office, released_by (name),
     *         valid_until, total_net, currency, revision, customer_name, partner_id, partner_name, partner_code,
     *         manager_id, manager_name, country_code - as the database gives them; total: of all pages
     */
    #[LegacyName('ConfigboxQuotePricing::find')]
    public function find(array $filters, int $limit = 50, int $offset = 0): array
    {
        $conditions = $this->getConditions($filters);
        $params = $conditions['params'];
        $requested = 'COALESCE(q.`requested_at`, q.`created_at`)';
        $from = self::FROM . ' WHERE ' . \implode(' AND ', $conditions['where']);

        $db = KenedoPlatform::getDb();

        $db->setPreparedQuery('SELECT COUNT(*) ' . $from, $params);
        $total = $db->loadResult();

        $db->setPreparedQuery('SELECT q.`id`, q.`quote_number`, q.`status`, q.`pricing_mode`, q.`created_at`, ' . $requested . ' AS `requested_at`,
					q.`released_at`, q.`released_by_user_id`, q.`released_in_back_office`, q.`valid_until`, q.`total_net`, q.`currency`, q.`revision`,
					c.`display_name` AS `customer_name`, sp.`id` AS `partner_id`, sp.`company_name` AS `partner_name`, sp.`partner_code`,
					m.`id` AS `manager_id`, m.`display_name` AS `manager_name`, sp.`country_code`
				' . $from . '
				ORDER BY ' . $requested . ' DESC, q.`id` DESC
				LIMIT ' . \max(0, $offset) . ', ' . \max(1, \min(500, $limit)), $params);

        $rows = [];

        foreach ((array) $db->loadObjectList() as $row) {
            if (\is_object($row)) {
                $rows[] = $this->withValue($row, 'released_by', $this->names->getReleaserName($row));
            }
        }

        return ['rows' => $rows, 'total' => \is_scalar($total) ? (int) $total : 0];
    }

    /**
     * @param object $row A row of the list, as the database gave it
     * @return object The same row with one value more
     */
    protected function withValue(object $row, string $name, string $value): object
    {
        $row->{$name} = $value;

        return $row;
    }

    /**
     * The filters as one SQL condition on a quote id column - for the back office's Quotes list,
     * which is a Kenedo listing and takes plain conditions (ConfigboxModelQuote::getAccessWheres()). The regional
     * sales manager's narrowing is not in it: the listing adds its own.
     *
     * @param array<array-key, mixed> $filters Raw or clean
     * @param string $idColumn The quote id column of the listing's query, quoted
     * @return string '' when no filter is set
     */
    #[LegacyName('ConfigboxQuotePricing::getListCondition')]
    public function getListCondition(array $filters, string $idColumn): string
    {
        $conditions = $this->getConditions($filters, false);

        if (\count($conditions['where']) <= 1) {
            return '';
        }

        $db = KenedoPlatform::getDb();
        $sql = 'SELECT q.`id` ' . self::FROM . ' WHERE ' . \implode(' AND ', $conditions['where']);

        // The values inline, escaped - in one pass, so a value can never be read as a placeholder. The names
        // are the database class's: letters, digits and _.
        $params = $conditions['params'];
        $sql = \preg_replace_callback('/:([A-Za-z_][A-Za-z0-9_]*)/', static function (array $match) use ($params, $db): string {
            if (!\array_key_exists($match[1], $params)) {
                return $match[0];
            }

            $value = $params[$match[1]];

            return \is_string($value) ? "'" . $db->getEscaped($value) . "'" : (string) $value;
        }, $sql);

        return $idColumn . ' IN (' . $sql . ')';
    }

    /**
     * The conditions of the filters that are set, in the order of the filters' positions.
     *
     * @param array<array-key, mixed> $filters Raw or clean
     * @param bool $withScope Add the regional sales manager's narrowing (the Kenedo listing adds its own)
     * @return array{where: list<string>, params: array<string, int|float|string>}
     */
    protected function getConditions(array $filters, bool $withScope = true): array
    {
        $values = $this->filters->clean($filters);
        $where = ['1 = 1'];
        $params = [];

        foreach ($this->filters->getByPosition() as $key => $filter) {
            if (!isset($values[$key]) || $values[$key] === $filter->getDefault()) {
                continue;
            }

            $condition = $filter->getCondition($values[$key], $values);

            if ($condition !== null && \trim($condition->sql) !== '') {
                $where[] = $this->withFreeNames($condition, $params);
            }
        }

        // A regional sales manager sees their own partners' quotes only.
        if ($withScope && $this->managerIdentity->isRestricted()) {
            $partnerIds = \array_map('intval', $this->visibleIds->getPartnerIds());
            $where[] = $partnerIds ? 'q.`sales_partner_id` IN (' . \implode(',', $partnerIds) . ')' : '0 = 1';
        }

        return ['where' => $where, 'params' => $params];
    }

    /**
     * One filter's condition, ready for the WHERE: in brackets when it has an OR in it, and with placeholder
     * names no earlier condition took - a name that is taken gets a number (:value, :value_2).
     *
     * @param array<string, int|float|string> $params The values so far; the condition's are added
     */
    protected function withFreeNames(QuoteListCondition $condition, array &$params): string
    {
        $sql = \trim($condition->sql);
        $renamed = [];

        foreach ($condition->params as $name => $value) {
            $free = $name;

            for ($number = 2; \array_key_exists($free, $params); $number++) {
                $free = $name . '_' . $number;
            }

            $params[$free] = $value;

            if ($free !== $name) {
                $renamed[$name] = $free;
            }
        }

        if ($renamed) {
            $sql = (string) \preg_replace_callback(
                '/:([A-Za-z_][A-Za-z0-9_]*)/',
                static fn (array $match): string => ':' . ($renamed[$match[1]] ?? $match[1]),
                $sql
            );
        }

        return \preg_match('/\bOR\b/i', $sql) ? '(' . $sql . ')' : $sql;
    }
}
