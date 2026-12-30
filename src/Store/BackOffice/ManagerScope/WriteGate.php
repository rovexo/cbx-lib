<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use KenedoModel;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What a regional sales manager may store and delete: rows of their own sales partners, in the tables that
 * are theirs to write (ScopeTables), as far as the store's switches go (ManagerSwitches). KenedoModel::store()
 * and delete() ask it first. Nothing happens for other users and other tables.
 *
 * What a manager can never change is put back on the record before it is stored: who looks after a company
 * and what kind of company it is, and the company a customer belongs to.
 */
class WriteGate
{
    /** Whether whileAddingRequestedCompany() runs */
    protected bool $addingRequestedCompany = false;

    public function __construct(
        protected ManagerIdentity $identity,
        protected ScopeTables $tables,
        protected ManagerSwitches $switches,
        protected SwitchTexts $texts,
        protected FieldLocks $fieldLocks,
        protected RecordVisibility $visibility,
        protected VisibleIds $visible,
        protected ScopeMemory $memory,
        protected Database $database,
    ) {
    }

    /**
     * A regional sales manager adds no companies - except the one an account request they decide on asks for.
     * Runs $store with that one exception: the new company is theirs to look after, whatever $store was given.
     * Only ConfigboxCompanyFromRequest::create() uses it, after the approval checked that the request is theirs.
     *
     * @template T
     * @param callable(): T $store
     * @return T What $store answers
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::whileAddingRequestedCompany')]
    public function whileAddingRequestedCompany(callable $store): mixed
    {
        $before = $this->addingRequestedCompany;
        $this->addingRequestedCompany = true;

        try {
            return $store();
        } finally {
            $this->addingRequestedCompany = $before;
            // The new company belongs to what they see from now on.
            $this->memory->forget();
        }
    }

    /**
     * Refuses a restricted user a write that is not theirs, and keeps what they may not change.
     *
     * @param object $data The record about to be stored; pinned fields are put back on it
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::assertMayStore')]
    public function assertMayStore(KenedoModel $model, object $data): void
    {
        $tableName = self::toText($model->getTableName());
        $rule = $this->tables->getRule($tableName);

        if ($rule === null || !$this->identity->isRestricted()) {
            return;
        }

        $key = self::toText($model->getTableKey());
        $id = isset($data->{$key}) ? self::toInt($data->{$key}) : 0;

        // The company of an account request they approve, and the party that stands for it on documents.
        if ($this->addingRequestedCompany && $id === 0 && \in_array($tableName, ['#__cbx_company', '#__cbx_party'], true)) {
            if ($tableName === '#__cbx_company') {
                $this->put($data, 'regional_sales_manager_id', $this->identity->getManagerId());
            }

            return;
        }

        if (!$this->tables->isWritable($tableName) || ($id === 0 && !$this->tables->takesNewRows($tableName))) {
            throw new KenedoValidationException(KText::_('COMMERCE2_MANAGER_SCOPE_NO_WRITE', 'As a regional sales manager you cannot add or change this.'));
        }

        // What the store's switches close: a new row of such a table, and the fields of an existing one.
        if ($id === 0 && !$this->switches->mayAddAndDeleteRows($tableName)) {
            throw new KenedoValidationException($this->texts->getRefusal($this->switches->getClosedTableSwitch($tableName)));
        }

        // A table that is written as a whole with one switch (territories, invitations).
        if ($id !== 0 && !$this->switches->hasFieldSwitches($tableName) && !$this->switches->mayAddAndDeleteRows($tableName)) {
            throw new KenedoValidationException($this->texts->getRefusal($this->switches->getClosedTableSwitch($tableName)));
        }

        $this->fieldLocks->assertMayChange($model, $data);

        if ($id !== 0 && !$this->visibility->isVisible($tableName, $id)) {
            throw new KenedoValidationException(KText::_('COMMERCE2_MANAGER_SCOPE_NOT_FOUND', 'This record was not found among your sales partners.'));
        }

        // What the row hangs off has to be theirs as well - a row cannot be moved to, or added under,
        // somebody else's partner.
        $column = $rule['column'] ?? '';

        if (($rule['by'] === 'partner' || $rule['by'] === 'party') && $column !== 'id') {
            $parentId = isset($data->{$column}) ? self::toInt($data->{$column}) : 0;
            $visible = ($rule['by'] === 'partner') ? $this->visible->getPartnerIds() : $this->visible->getPartyIds();

            if (!\in_array($parentId, $visible, true)) {
                throw new KenedoValidationException(KText::_('COMMERCE2_MANAGER_SCOPE_NOT_FOUND', 'This record was not found among your sales partners.'));
            }
        }

        // Who looks after a company, and what kind of company it is, is the store's decision.
        if ($tableName === '#__cbx_company') {
            $stored = $this->database->getRow('SELECT `regional_sales_manager_id`, `company_type` FROM `#__cbx_company` WHERE `id` = :id', ['id' => $id]);

            if ($stored !== null) {
                $this->put($data, 'regional_sales_manager_id', $stored['regional_sales_manager_id']);
                $this->put($data, 'company_type', $stored['company_type']);
            }
        }

        // A customer stays with the company that keeps it.
        if ($tableName === '#__cbx_party') {
            $stored = $this->database->getRow('SELECT `owner_agent_party_id`, `platform_user_id`, `kind` FROM `#__cbx_party` WHERE `id` = :id', ['id' => $id]);

            if ($stored !== null) {
                $this->put($data, 'owner_agent_party_id', $stored['owner_agent_party_id']);
                $this->put($data, 'platform_user_id', $stored['platform_user_id']);
                $this->put($data, 'kind', $stored['kind']);
            }
        }
    }

    /**
     * Refuses a restricted user a deletion that is not theirs.
     *
     * @param array<array-key, mixed> $ids The ids of the rows to delete
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::assertMayDelete')]
    public function assertMayDelete(KenedoModel $model, array $ids): void
    {
        $tableName = self::toText($model->getTableName());

        if (!$this->tables->has($tableName) || !$this->identity->isRestricted()) {
            return;
        }

        if (!$this->tables->givesUpRows($tableName)) {
            throw new KenedoValidationException(KText::_('COMMERCE2_MANAGER_SCOPE_NO_WRITE', 'As a regional sales manager you cannot add or change this.'));
        }

        if (!$this->switches->mayAddAndDeleteRows($tableName)) {
            throw new KenedoValidationException($this->texts->getRefusal($this->switches->getClosedTableSwitch($tableName)));
        }

        foreach ($ids as $id) {
            if (!$this->visibility->isVisible($tableName, self::toInt($id))) {
                throw new KenedoValidationException(KText::_('COMMERCE2_MANAGER_SCOPE_NOT_FOUND', 'This record was not found among your sales partners.'));
            }
        }
    }

    /**
     * Puts a value on the record that is about to be stored.
     */
    protected function put(object $record, string $field, mixed $value): void
    {
        $record->{$field} = $value;
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * A value as the whole number PHP's own conversion made of it before this code had strict types: a list is 1
     * unless it is empty, an object is 1.
     */
    protected static function toInt(mixed $value): int
    {
        if (\is_scalar($value) || $value === null) {
            return (int) $value;
        }

        return (\is_array($value) && \count($value) === 0) ? 0 : 1;
    }
}
