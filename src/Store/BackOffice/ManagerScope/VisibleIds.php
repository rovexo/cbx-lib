<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What the current regional sales manager sees, as ids: their sales partners, the account requests they decide
 * on and the parties that hang off both. Meaningful for a restricted user only (for everybody else the lists
 * say what "their own" would be: a full administrator linked to a manager's record has partners too).
 *
 * Each list is read once per request and kept, whoever the scope is asked for by then: forget() drops the
 * three. ManagerIdentity::forget() alone does not - who changes the account the scope is asked for and wants
 * the lists to follow calls ScopeMemory::forget().
 */
class VisibleIds
{
    /** @var list<int>|null */
    protected ?array $partnerIds = null;

    /** @var list<int>|null */
    protected ?array $partyIds = null;

    /** @var list<int>|null */
    protected ?array $requestIds = null;

    public function __construct(protected ManagerIdentity $identity, protected Database $database)
    {
    }

    /**
     * @return list<int> The companies (sales partners) assigned to the current manager. Empty for a restricted
     *                   user without a linked record
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getVisiblePartnerIds')]
    public function getPartnerIds(): array
    {
        return $this->partnerIds ??= $this->getPartnerIdsOf($this->identity->getManagerId());
    }

    /**
     * @return list<int> The companies assigned to that manager, whatever their status. Asked of the table
     *                   every time
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getPartnerIdsOfManager')]
    public function getPartnerIdsOf(int $managerId): array
    {
        if ($managerId === 0) {
            return [];
        }

        return self::toInts($this->database->getColumn(
            'SELECT `id` FROM `#__cbx_company` WHERE `regional_sales_manager_id` = :manager ORDER BY `id`',
            ['manager' => $managerId]
        ));
    }

    /**
     * The account requests the current manager decides on: the people who ask for an account and name a
     * country in which one of the manager's partners has a territory. (A request names no company of the
     * store - the country is all it says about where it belongs.)
     *
     * @return list<int> ids of #__cbx_company_user rows without a company
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getVisibleRequestIds')]
    public function getRequestIds(): array
    {
        return $this->requestIds ??= $this->getRequestIdsOf($this->getPartnerIds());
    }

    /**
     * @param array<array-key, mixed> $partnerIds Company ids; what is no number or 0 is left out
     * @return list<int> The account requests (rows of #__cbx_company_user without a company) that name a
     *                   country in which one of these partners has a territory - whole or in part
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getRequestIdsOfPartners')]
    public function getRequestIdsOf(array $partnerIds): array
    {
        $partnerIds = \array_values(\array_filter(\array_map('\intval', $partnerIds)));

        if (\count($partnerIds) === 0) {
            return [];
        }

        $countries = [];

        foreach ($this->database->getColumn('SELECT DISTINCT `country_code` FROM `#__cbx_sales_partner_territory` WHERE `sales_partner_id` IN (:partners)', ['partners' => $partnerIds]) as $code) {
            $countries[] = \strtoupper((string) $code);
        }

        if (\count($countries) === 0) {
            return [];
        }

        $ids = [];

        foreach (Row::listOf($this->database->getRows('SELECT `id`, `company_info` FROM `#__cbx_company_user` WHERE `company_id` IS NULL')) as $row) {
            $info = \json_decode($row->string('company_info'), true);
            $country = (\is_array($info) && isset($info['country_code']) && \is_scalar($info['country_code'])) ? \strtoupper(\trim((string) $info['country_code'])) : '';

            if ($country !== '' && \in_array($country, $countries, true)) {
                $ids[] = $row->int('id');
            }
        }

        return $ids;
    }

    /**
     * The parties the current manager sees: their partners' own parties, the customers those partners keep,
     * the people who work for them and the people whose request they decide on.
     *
     * @return list<int>
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getVisiblePartyIds')]
    public function getPartyIds(): array
    {
        if ($this->partyIds !== null) {
            return $this->partyIds;
        }

        $ids = [];
        $partnerIds = $this->getPartnerIds();

        if (\count($partnerIds) > 0) {
            $companyPartyIds = self::toInts($this->database->getColumn('SELECT `party_id` FROM `#__cbx_company` WHERE `id` IN (:partners) AND `party_id` IS NOT NULL', ['partners' => $partnerIds]));
            $ids = $companyPartyIds;

            if (\count($companyPartyIds) > 0) {
                $ids = \array_merge($ids, self::toInts($this->database->getColumn('SELECT `id` FROM `#__cbx_party` WHERE `owner_agent_party_id` IN (:parties)', ['parties' => $companyPartyIds])));
                $ids = \array_merge($ids, self::toInts($this->database->getColumn('SELECT `from_party_id` FROM `#__cbx_party_relationship` WHERE `to_party_id` IN (:parties)', ['parties' => $companyPartyIds])));
            }

            $ids = \array_merge($ids, self::toInts($this->database->getColumn('SELECT `party_id` FROM `#__cbx_company_user` WHERE `company_id` IN (:partners)', ['partners' => $partnerIds])));
        }

        $requestIds = $this->getRequestIds();

        if (\count($requestIds) > 0) {
            $ids = \array_merge($ids, self::toInts($this->database->getColumn('SELECT `party_id` FROM `#__cbx_company_user` WHERE `id` IN (:requests)', ['requests' => $requestIds])));
        }

        return $this->partyIds = \array_values(\array_unique(\array_filter($ids)));
    }

    /**
     * Makes the next questions read the tables again: after a manager's record or a company was stored, and
     * when the scope is asked for somebody else.
     */
    public function forget(): void
    {
        $this->partnerIds = null;
        $this->partyIds = null;
        $this->requestIds = null;
    }

    /**
     * @param list<string|null> $values A column as the database gives it
     * @return list<int>
     */
    protected static function toInts(array $values): array
    {
        $ints = [];

        foreach ($values as $value) {
            $ints[] = (int) $value;
        }

        return $ints;
    }
}
