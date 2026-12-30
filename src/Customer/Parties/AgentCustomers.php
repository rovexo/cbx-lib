<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Parties;

use ConfigboxCommerceEnums;
use KenedoObject;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\Currency\CurrencyPreferences;
use Rovexo\CbxCore\Pricing\Currency\EnabledCurrencies;

/**
 * The customers an agent keeps: a sales partner's people and the store's staff add customers, pick one and
 * raise documents for them.
 *
 * Such a customer is a party without an account: a name and contact details, so that documents can say who they
 * are for. It belongs to the agent, or to the agent's sales company, where colleagues share it.
 */
class AgentCustomers
{
    /** What a customer in a list carries */
    public const COLUMNS = '`id`, `kind`, `display_name`, `first_name`, `last_name`, `email`, `phone`, `tax_id`, `is_anonymous`, `preferred_currency_id`, `default_billing_address_id`, `default_shipping_address_id`';

    /** The columns of COLUMNS that hold a number or nothing: a record has them as int or null, as it always had */
    protected const NUMBERS = ['id', 'preferred_currency_id', 'default_billing_address_id', 'default_shipping_address_id'];

    /** What a form or an API call may set as it is typed, apart from the kind, the anonymous flag and the currency */
    protected const TEXT_FIELDS = ['display_name', 'first_name', 'last_name', 'email', 'phone', 'tax_id'];

    public function __construct(
        protected Database $database,
        protected PartyMemberships $memberships,
        protected SalesAgents $agents,
        protected PartyRecords $records,
        protected CurrencyPreferences $currencyPreferences,
        protected EnabledCurrencies $enabledCurrencies
    ) {
    }

    /**
     * The customers an agent may work for: its own and its company's.
     *
     * @param string $term Only those whose name (the company's, or the person's) or e-mail address has every
     *                     word of it; '' for all
     * @param int $limit The most to give; 0 for all
     * @return list<KenedoObject> Each with the columns of COLUMNS, by name
     */
    #[LegacyName('ConfigboxCommerce2Party::listCustomersForAgent')]
    public function listFor(int $agentPartyId, string $term = '', int $limit = 0): array
    {
        $acting = $this->memberships->getActingPartyIds($agentPartyId);

        if (!$acting) {
            return [];
        }

        $conditions = '';
        $values = ['acting' => $acting];

        foreach (preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $n => $word) {
            $conditions .= " AND CONCAT_WS(' ', `display_name`, `first_name`, `last_name`, `email`) LIKE :word" . $n;
            // The word as it is: % and _ in it are no wildcards
            $values['word' . $n] = '%' . addcslashes($word, '%_\\') . '%';
        }

        $rows = $this->database->getRows(
            'SELECT ' . self::COLUMNS . '
            FROM `#__cbx_party`
            WHERE `owner_agent_party_id` IN (:acting)' . $conditions . '
            ORDER BY `display_name`, `id`' . (($limit > 0) ? ' LIMIT 0, ' . $limit : ''),
            $values
        );

        return array_map(fn (array $row): KenedoObject => $this->toRecord($row), $rows);
    }

    /**
     * @return KenedoObject|null The customer as listFor() has it; null when it is not the agent's
     */
    #[LegacyName('ConfigboxCommerce2Party::getCustomerOfAgent')]
    public function get(int $customerPartyId, int $agentPartyId): ?KenedoObject
    {
        if (!$this->isOwnedBy($customerPartyId, $agentPartyId)) {
            return null;
        }

        $row = $this->database->getRow('SELECT ' . self::COLUMNS . ' FROM `#__cbx_party` WHERE `id` = :id', ['id' => $customerPartyId]);

        return ($row !== null) ? $this->toRecord($row) : null;
    }

    /**
     * Whether a customer is the agent's - its own or its company's. Every path asks this before it acts on a
     * customer id it was handed.
     */
    #[LegacyName('ConfigboxCommerce2Party::agentOwnsCustomer')]
    public function isOwnedBy(int $customerPartyId, int $agentPartyId): bool
    {
        $acting = $this->memberships->getActingPartyIds($agentPartyId);

        if ($customerPartyId === 0 || !$acting) {
            return false;
        }

        return (int) $this->database->getValue(
            'SELECT COUNT(*) FROM `#__cbx_party` WHERE `id` = :id AND `owner_agent_party_id` IN (:acting)',
            ['id' => $customerPartyId, 'acting' => $acting]
        ) > 0;
    }

    /**
     * Creates a customer for an agent, or changes one it owns. These are the rules of the partner area's
     * customer form and of the API alike.
     *
     * @param array<array-key, mixed> $fields display_name, kind (person or organization), first_name, last_name,
     *        email, phone, tax_id, is_anonymous, preferred_currency_id (an enabled currency's id or ISO code, or
     *        nothing); what is left out stays as it is
     * @param int $customerPartyId 0 to create one
     * @return int The customer's party id
     * @throws KenedoValidationException When the data is refused or the customer is not the agent's
     * @throws \Exception When the model cannot store it
     */
    #[LegacyName('ConfigboxCommerce2Party::saveCustomerForAgent')]
    public function save(int $agentPartyId, array $fields, int $customerPartyId = 0): int
    {
        if ($agentPartyId === 0) {
            throw new KenedoValidationException('An agent is required to keep a customer.');
        }

        $model = $this->records->model();

        if ($customerPartyId) {
            if (!$this->isOwnedBy($customerPartyId, $agentPartyId)) {
                throw new KenedoValidationException('That customer is not one of yours.');
            }

            $record = $model->getRecord($customerPartyId);

            // The model's records are plain objects (stdClass or a class of the store's that extends it)
            if (!$record instanceof \stdClass) {
                throw new KenedoValidationException('That customer is not one of yours.');
            }
        } else {
            $record = $this->records->blank($model);
            $record->kind = 'person';
            $record->owner_agent_party_id = $this->agents->getOwnerPartyId($agentPartyId);
            // A customer an agent keeps has no account
            $record->platform_user_id = null;
            $record->is_anonymous = 0;
        }

        if (isset($fields['kind']) && $this->isKind($fields['kind'])) {
            $record->kind = $fields['kind'];
        }

        foreach (self::TEXT_FIELDS as $name) {
            if (\array_key_exists($name, $fields)) {
                $text = trim(self::toText($fields[$name]));
                $record->{$name} = ($text !== '') ? $text : null;
            }
        }

        if (\array_key_exists('is_anonymous', $fields)) {
            $record->is_anonymous = empty($fields['is_anonymous']) ? 0 : 1;
        }

        // The currency the agent's quotes for this customer start in
        if (\array_key_exists('preferred_currency_id', $fields)) {
            try {
                $record->preferred_currency_id = $this->toCurrencyId($fields['preferred_currency_id']);
            } catch (KenedoValidationException $e) {
                throw new KenedoValidationException($e->getMessage(), [['field' => 'preferred_currency_id', 'label' => 'Preferred currency', 'message' => $e->getMessage()]]);
            }
        }

        // A person's display name follows the name parts when the caller changed those and did not say what to
        // show: the model fills an empty one only
        if (!\array_key_exists('display_name', $fields) && (\array_key_exists('first_name', $fields) || \array_key_exists('last_name', $fields))) {
            $record->display_name = null;
        }

        $name = trim(self::toText($record->display_name ?? null) . ' ' . self::toText($record->first_name ?? null) . ' ' . self::toText($record->last_name ?? null));

        if ($name === '') {
            $message = KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME_NEEDED', 'A customer needs a name.');
            throw new KenedoValidationException($message, [['field' => 'display_name', 'label' => 'Name', 'message' => $message]]);
        }

        if (!empty($record->email) && filter_var($record->email, FILTER_VALIDATE_EMAIL) === false) {
            $message = KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.');
            throw new KenedoValidationException($message, [['field' => 'email', 'label' => 'Email', 'message' => $message]]);
        }

        $model->prepareForStorage($record);
        $model->store($record);

        return PartyRecords::idOf($record);
    }

    /**
     * The narrower way in, for the storefront's customer picker: a new customer with a name.
     *
     * @return int The new customer's party id
     * @throws KenedoValidationException When the data is refused
     * @throws \Exception When the model cannot store it
     */
    #[LegacyName('ConfigboxCommerce2Party::createCustomerForAgent')]
    public function create(int $agentPartyId, string $displayName, ?string $email = null, bool $isAnonymous = false): int
    {
        return $this->save($agentPartyId, [
            'display_name' => $displayName,
            'email' => $email,
            'is_anonymous' => $isAnonymous ? 1 : 0,
        ]);
    }

    /**
     * @param array<string, string|null> $row
     */
    protected function toRecord(array $row): KenedoObject
    {
        $values = $row;

        foreach (self::NUMBERS as $name) {
            if (isset($row[$name])) {
                $values[$name] = (int) $row[$name];
            }
        }

        return new KenedoObject($values);
    }

    /**
     * @param mixed $kind What a form or an API call names as the kind
     * @return bool Whether it is a kind of party the store has (person, organization)
     */
    protected function isKind(mixed $kind): bool
    {
        return ConfigboxCommerceEnums::isValid('partyKind', $kind);
    }

    /**
     * @param mixed $value An id (a number in a JSON body may come as 2.0), an ISO code, or nothing
     * @return int|null An enabled currency's id; null for the store's default
     * @throws KenedoValidationException For a currency that is not enabled
     */
    protected function toCurrencyId(mixed $value): ?int
    {
        if ($value === null || \is_int($value) || \is_float($value) || \is_string($value)) {
            return $this->currencyPreferences->normalize($value);
        }

        // TRUE, a list: never "no preference". Looked up as the text PHP makes of it: TRUE is the currency 1, a list
        // is refused, as no currency has that name.
        return $this->enabledCurrencies->need(self::toText($value))->id;
    }

    /**
     * @return string A text and a number as text, TRUE as '1'; '' for nothing; a list as the word PHP makes of it
     */
    protected static function toText(mixed $value): string
    {
        if (\is_scalar($value)) {
            return (string) $value;
        }

        return \is_array($value) ? 'Array' : '';
    }
}
