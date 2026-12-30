<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use KenedoModel;
use KenedoValidationException;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The fields of a record a regional sales manager may not change because the store switched it off
 * (ManagerSwitches::FIELD_SWITCHES): shown as text in the form, refused when a request changes them anyway,
 * and kept as they are stored.
 */
class FieldLocks
{
    public function __construct(
        protected ManagerIdentity $identity,
        protected ManagerSwitches $switches,
        protected SwitchTexts $texts,
        protected Database $database,
    ) {
    }

    /**
     * Marks the fields the current user may not change as read-only in a model's property definitions: the
     * form then shows their value and the hint instead of an input. For the models whose table is in
     * FIELD_SWITCHES, at the end of getPropertyDefinitions().
     *
     * @param string $tableName With `#__` for the prefix
     * @param array<array-key, mixed> $propDefs By reference: field => its definition
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::lockPropertyDefinitions')]
    public function lockPropertyDefinitions(string $tableName, array &$propDefs): void
    {
        foreach (\array_keys($this->switches->getLockedFields($tableName)) as $field) {
            if (isset($propDefs[$field]) && \is_array($propDefs[$field])) {
                $propDefs[$field]['readOnly'] = true;
                $propDefs[$field]['readOnlyHint'] = $this->texts->getLockedHint();
            }
        }
    }

    /**
     * Refuses a record that changes a field the current user may not change, and puts the stored value on the
     * record for every such field - so what is prepared, validated and stored is the record as the store left
     * it. The store pipeline calls this before anything else (ConfigboxEntityApiHelper::runStorePipeline()),
     * and WriteGate::assertMayStore() once more for a caller that goes around the pipeline. A field the
     * request does not carry (NULL - the form shows a locked field as text) is simply kept. Nothing happens
     * for other users and other tables.
     *
     * @param object $data The record about to be stored; locked fields are put back on it
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::assertMayChangeFields')]
    public function assertMayChange(KenedoModel $model, object $data): void
    {
        $tableName = self::toText($model->getTableName());
        $locked = $this->switches->getLockedFields($tableName);

        if (\count($locked) === 0) {
            return;
        }

        $key = self::toText($model->getTableKey());
        $id = isset($data->{$key}) ? self::toInt($data->{$key}) : 0;

        // A new row: whether it may be added at all is WriteGate::assertMayStore()'s question.
        if ($id === 0) {
            return;
        }

        $stored = $this->database->getRow('SELECT * FROM `' . $tableName . '` WHERE `' . $key . '` = :id', ['id' => $id]);

        if ($stored === null) {
            return;
        }

        foreach ($locked as $field => $switch) {
            $sent = \property_exists($data, $field) ? $data->{$field} : null;

            if ($this->switches->isDerivedField($field)) {
                if ($field === 'territories' && $sent !== null && $this->getTerritoryCodes($id) !== $this->cleanTerritoryCodes($sent)) {
                    $this->refuse($model, $field, $switch);
                }

                // Not carried: the property leaves the rows alone.
                $data->{$field} = null;

                continue;
            }

            if (!\array_key_exists($field, $stored)) {
                continue;
            }

            if ($sent !== null && !$this->isSameValue($sent, $stored[$field])) {
                $this->refuse($model, $field, $switch);
            }

            $data->{$field} = $stored[$field];
        }
    }

    /**
     * @return list<string> The territories a sales partner has: region codes, and country codes where a whole
     *                      country is theirs; in capitals, sorted
     */
    protected function getTerritoryCodes(int $partnerId): array
    {
        $codes = [];

        foreach ($this->database->getRows('SELECT `country_code`, `region_code` FROM `#__cbx_sales_partner_territory` WHERE `sales_partner_id` = :partner', ['partner' => $partnerId]) as $row) {
            $codes[] = ((string) $row['region_code'] !== '') ? \strtoupper((string) $row['region_code']) : \strtoupper((string) $row['country_code']);
        }

        \sort($codes);

        return $codes;
    }

    /**
     * The territories a request carries, as the property of the form reads them
     * (KenedoPropertySalesterritories::cleanCodes()): in capitals, without blanks and doubles, sorted.
     *
     * @param mixed $sent A list of codes, or one text of them separated by commas
     * @return list<string>
     */
    protected function cleanTerritoryCodes(mixed $sent): array
    {
        $clean = [$this->getTerritoriesTypeClass(), 'cleanCodes'];
        $codes = [];

        // The property's class is always there in the component; a store's own type of that name may not have the
        // method, and without it nothing would count as "the same"
        foreach (\is_callable($clean) ? (array) StoreCall::call($clean, $sent) : ["\0"] as $code) {
            $codes[] = self::toText($code);
        }

        \sort($codes);

        return $codes;
    }

    /**
     * @return bool Whether a submitted value says the same as the stored one (5 and 5.00, '' and NULL, 0 and nothing chosen)
     */
    protected function isSameValue(mixed $sent, ?string $stored): bool
    {
        if (!\is_scalar($sent)) {
            return false;
        }

        $sent = \trim((string) $sent);
        $stored = \trim((string) $stored);

        if (($sent === '' || $sent === '0') && ($stored === '' || $stored === '0')) {
            return true;
        }

        if (\is_numeric($sent) && \is_numeric($stored)) {
            return (\abs((float) $sent - (float) $stored) < 0.00001);
        }

        return ($sent === $stored);
    }

    /**
     * @return string The class of the property type that holds a list of territories (its old name: a store's own
     *                type of that name is found by it as well)
     */
    protected function getTerritoriesTypeClass(): string
    {
        return 'KenedoPropertySalesterritories';
    }

    /**
     * @throws KenedoValidationException
     */
    protected function refuse(KenedoModel $model, string $field, string $switch): never
    {
        KLog::log('Regional sales manager scope: back-office user ' . $this->identity->getUserId() . ' (manager record ' . $this->identity->getManagerId() . ') tried to change "' . $field . '" of ' . self::toText($model->getTableName()) . ', which the store does not let its regional sales managers change (' . $this->switches->getSettingKey($switch) . ').', 'authorization');

        $properties = $model->getProperties();

        if (isset($properties[$field])) {
            throw KenedoValidationException::forProperty($properties[$field], $this->texts->getRefusal($switch));
        }

        throw new KenedoValidationException($this->texts->getRefusal($switch));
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
