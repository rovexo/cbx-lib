<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Parties;

use KenedoModel;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The record of a party that is not stored yet, and the storing of a person's party.
 *
 * A party is who a quote or an order is for: a person or an organization (`#__cbx_party`). The parties' model
 * (ConfigboxModelParty) stores them; it wants a complete record, with a store's own fields in it.
 */
class PartyRecords
{
    /** The model that stores parties */
    public const MODEL = 'ConfigboxModelParty';

    /**
     * @param KenedoModel|null $model The parties' model where the caller holds it already; null for it
     * @return \stdClass Every field the model keeps in the parties' table, at its default, with the id 0
     */
    #[LegacyName('ConfigboxCommerce2Party::emptyPartyRecord')]
    public function blank(?KenedoModel $model = null): \stdClass
    {
        $model ??= $this->model();
        $record = new \stdClass();

        foreach ($model->getProperties() as $name => $property) {
            // Kept in a table of its own: the model stores it apart
            if ($property->getPropertyDefinition('storeExternally')) {
                continue;
            }

            $record->{$name} = $property->getPropertyDefinition('default');
        }

        $record->id = 0;

        return $record;
    }

    /**
     * Stores a new party of the kind person for a website account.
     *
     * @param string $accountId The host's id of the account the person signs in with
     * @param array<string, string|null> $fields What is known of the person (display_name, first_name, last_name,
     *        email); what is left out stays at the field's default. Without a display name the model makes one
     *        of the name parts, or says "unnamed".
     * @return int The new party's id
     * @throws \Exception When the model cannot store it; the exception says whether the caller could have fixed it
     */
    public function createPerson(string $accountId, array $fields): int
    {
        $model = $this->model();
        $record = $this->blank($model);

        $record->kind = 'person';
        foreach ($fields as $name => $value) {
            $record->{$name} = $value;
        }
        $record->platform_user_id = $accountId;
        $record->is_anonymous = 0;

        $model->prepareForStorage($record);
        $model->store($record);

        return self::idOf($record);
    }

    /**
     * @return int The id a stored record carries
     */
    public static function idOf(object $record): int
    {
        $id = $record->id ?? 0;

        return is_numeric($id) ? (int) $id : 0;
    }

    public function model(): KenedoModel
    {
        return KenedoModel::getModel(self::MODEL);
    }
}
