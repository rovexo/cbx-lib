<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use KenedoObject;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeConditions;

/**
 * The requests of companies to change their company details (`#__cbx_company_change_request`), as they are
 * read: one, a company's newest, the one that waits, all that wait for the store, and what the partner area and
 * the agent tool say about one.
 *
 * A request is the row with `proposed`, `previous` and `applied` beside it: the three JSON columns as lists,
 * field name => value. One request per company waits at a time.
 *
 * A site that has not run the table's migration yet has no requests: every question answers with nothing.
 */
class CompanyChangeRequests
{
    public const TABLE = '#__cbx_company_change_request';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_WITHDRAWN = 'withdrawn';

    /** The kind in the Account requests screen */
    public const REQUEST_TYPE = 'company_change';

    /** The columns of a single request that are numbers (the others are texts); none of them when the table has NULL */
    protected const NUMBERS = ['id', 'company_id', 'requested_by_party_id', 'via_agent', 'decided_by_user_id', 'decided_in_back_office'];

    public function __construct(
        protected Database $database,
        protected SchemaReader $schema,
        protected CompanyChangeFields $fields,
        protected ScopeConditions $scopeConditions
    ) {
    }

    /**
     * @return bool Whether the table is there (the migration ran)
     */
    public function isInstalled(): bool
    {
        return $this->schema->hasTable(self::TABLE);
    }

    /**
     * @return array<string, string> Status => what it is called, in the language of the request
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::getStatusLabels')]
    public function getStatusLabels(): array
    {
        return [
            self::STATUS_PENDING => KText::_('COMPANY_CHANGE_STATUS_PENDING', 'waiting for the store'),
            self::STATUS_APPLIED => KText::_('COMPANY_CHANGE_STATUS_APPLIED', 'applied'),
            self::STATUS_DECLINED => KText::_('COMPANY_CHANGE_STATUS_DECLINED', 'declined'),
            self::STATUS_WITHDRAWN => KText::_('COMPANY_CHANGE_STATUS_WITHDRAWN', 'withdrawn'),
        ];
    }

    /**
     * @return KenedoObject|null The request (ids and switches as numbers); null when there is none of the id
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::getRequest')]
    public function get(int $requestId): ?KenedoObject
    {
        if (!$this->isInstalled()) {
            return null;
        }

        return $this->toRequest($this->database->getRow('SELECT * FROM `' . self::TABLE . '` WHERE `id` = :id', ['id' => $requestId]), true);
    }

    /**
     * @return KenedoObject|null The request that waits for the store, if one does
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::getOpen')]
    public function getOpen(int $companyId): ?KenedoObject
    {
        $latest = $this->getLatest($companyId);

        return ($latest !== null && ($latest->status ?? null) === self::STATUS_PENDING) ? $latest : null;
    }

    /**
     * @return KenedoObject|null The company's newest request, whatever became of it
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::getLatest')]
    public function getLatest(int $companyId): ?KenedoObject
    {
        if (!$this->isInstalled()) {
            return null;
        }

        return $this->toRequest($this->database->getRow('SELECT * FROM `' . self::TABLE . '` WHERE `company_id` = :company ORDER BY `id` DESC LIMIT 1', ['company' => $companyId]), true);
    }

    /**
     * The requests that wait, oldest first, for the Account requests screen and the dashboard. A regional sales
     * manager gets those of the companies they look after.
     *
     * @return list<KenedoObject> Each the request (every value a text) with the company's name and type, who asked
     *                            (requester_name), and what the screen's rows share: request_type, display_name
     *                            (who asked, else the company), created_at (when it was asked), info and similar
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::getQueueRows')]
    public function getWaiting(): array
    {
        if (!$this->isInstalled()) {
            return [];
        }

        $found = $this->database->getRows(
            'SELECT r.*, c.`company_name`, c.`company_type`, p.`display_name` AS `requester_name`
            FROM `' . self::TABLE . '` AS r
            INNER JOIN `#__cbx_company` AS c ON c.`id` = r.`company_id`
            LEFT JOIN `#__cbx_party` AS p ON p.`id` = r.`requested_by_party_id`
            WHERE r.`status` = \'pending\' AND ' . $this->getManagersCondition('c.`id`') . '
            ORDER BY r.`requested_at`, r.`id`'
        );

        $rows = [];

        foreach ($found as $row) {
            $request = $this->toRequest($row, false);

            if ($request === null) {
                continue;
            }

            $requester = (string) ($row['requester_name'] ?? '');

            $request->request_type = self::REQUEST_TYPE;
            $request->display_name = (trim($requester) !== '') ? $requester : (string) ($row['company_name'] ?? '');
            $request->created_at = $row['requested_at'] ?? null;
            $request->info = [];
            $request->similar = [];
            $rows[] = $request;
        }

        return $rows;
    }

    /**
     * @return int How many requests wait, as getWaiting() sees them
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::countPending')]
    public function countWaiting(): int
    {
        return \count($this->getWaiting());
    }

    /**
     * What the agent tool and the partner area say about a request.
     *
     * @param object|null $request A request as get() gives it
     * @return array{id: int, status: string, statusLabel: string, requestedAt: string, decidedAt: string|null, message: string, decisionNote: string, viaAgent: bool, changes: list<array{field: int|string, label: mixed, was: string, proposed: string, applied: string|null}>}|null
     *         Null for no request
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::project')]
    public function project(?object $request): ?array
    {
        if ($request === null) {
            return null;
        }

        $labels = $this->getStatusLabels();
        $fields = $this->fields->getFor();
        $record = new Row(get_object_vars($request));
        $previous = self::toList($record->raw('previous'));
        $applied = self::toList($record->raw('applied'));
        $status = $record->string('status');
        $decidedAt = $record->string('decided_at');
        $changes = [];

        foreach (self::toList($record->raw('proposed')) as $name => $value) {
            $changes[] = [
                'field' => $name,
                'label' => isset($fields[$name]) ? ($fields[$name]['label'] ?? null) : $name,
                'was' => isset($previous[$name]) ? self::toText($previous[$name]) : '',
                'proposed' => self::toText($value),
                'applied' => \array_key_exists($name, $applied) ? self::toText($applied[$name]) : null,
            ];
        }

        return [
            'id' => $record->int('id'),
            'status' => $status,
            'statusLabel' => $labels[$status] ?? $status,
            'requestedAt' => $record->string('requested_at'),
            'decidedAt' => ($decidedAt !== '' && $decidedAt !== '0') ? $decidedAt : null,
            'message' => $record->string('message'),
            'decisionNote' => $record->string('decision_note'),
            'viaAgent' => ($record->int('via_agent') === 1),
            'changes' => $changes,
        ];
    }

    /**
     * The condition that keeps a regional sales manager to the companies they look after; one that everything
     * matches for everybody else.
     *
     * @param string $column The column with the company's id, quoted
     */
    protected function getManagersCondition(string $column): string
    {
        return $this->scopeConditions->getPartnerCondition($column);
    }

    /**
     * A row as a request: with proposed, previous and applied as lists beside the JSON columns.
     *
     * @param array<string, string|null>|null $row
     * @param bool $numbers Whether ids and switches become numbers (a single request), or stay the texts the
     *                      database gave (the rows of the list)
     */
    protected function toRequest(?array $row, bool $numbers): ?KenedoObject
    {
        if ($row === null) {
            return null;
        }

        $request = new KenedoObject();

        foreach ($row as $column => $value) {
            $request->{$column} = ($numbers && $value !== null && \in_array($column, static::NUMBERS, true)) ? (int) $value : $value;
        }

        foreach (['proposed_values', 'previous_values', 'applied_values'] as $column) {
            $decoded = json_decode((string) ($row[$column] ?? ''), true);
            $request->{str_replace('_values', '', $column)} = \is_array($decoded) ? $decoded : [];
        }

        return $request;
    }

    /**
     * @return array<array-key, mixed> The value if it is a list, else an empty one
     */
    protected static function toList(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
