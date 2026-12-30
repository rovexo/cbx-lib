<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use Rovexo\CbxCore\Customer\Companies\Companies;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Customer\Partners\PartnerProgram;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;
use Throwable;

/**
 * What the cascade needs to know of an account: its kind, the company that makes it that kind, and its
 * customer group. Read once per account and request.
 *
 * The kind: somebody of an approved sales partner is a partner; a member of an approved company that buys
 * directly is a company account; everybody else - a company that waits for its approval too - is personal.
 */
class AccountContexts
{
    /** @var array<int, array{kind: string, company: object|null, groupId: int}> By customer */
    protected array $contexts = [];

    public function __construct(
        protected CommerceMode $commerce,
        protected Parties $parties,
        protected Companies $companies,
        protected Customers $customers,
        protected PartnerProgram $partnerProgram,
        protected Partners $partners
    ) {
    }

    /**
     * @return string The kind of account (CustomerKinds); personal for nobody
     */
    #[LegacyName('ConfigboxAgentAccess::getKind')]
    public function getKind(int $customerId): string
    {
        return $this->get($customerId)['kind'];
    }

    /**
     * @return array{kind: string, company: object|null, groupId: int} The company is the sales partner's or
     *                                                                 the buying company's record, null for
     *                                                                 a personal account
     */
    public function get(int $customerId): array
    {
        if (!isset($this->contexts[$customerId])) {
            $context = ['kind' => CustomerKinds::PERSONAL, 'company' => null, 'groupId' => 0];

            if ($customerId > 0) {
                try {
                    if ($this->commerce->isEnabled()) {
                        $partyId = (int) $this->parties->getIdOfCustomer($customerId, false);
                        $partner = ($partyId !== 0) ? $this->getApprovedPartner($partyId) : null;

                        if ($partner !== null) {
                            $context['kind'] = CustomerKinds::PARTNER;
                            $context['company'] = $partner;
                        } elseif ($partyId !== 0) {
                            $company = $this->companies->getOfPerson($partyId);
                            $values = Row::of($company);

                            if ($company !== null && $values !== null && $values->raw('company_type') === CompanyTypes::DIRECT_CUSTOMER && $values->raw('status') === 'approved') {
                                $context['kind'] = CustomerKinds::COMPANY;
                                $context['company'] = $company;
                            }
                        }
                    }
                } catch (Throwable) {
                    // Commerce is not there or not complete: the account is a personal one
                }

                $customer = Row::of($this->customers->get($customerId, false));
                $context['groupId'] = ($customer !== null && !empty($customer->raw('group_id'))) ? $customer->int('group_id') : 0;
            }

            $this->contexts[$customerId] = $context;
        }

        return $this->contexts[$customerId];
    }

    public function forget(): void
    {
        $this->contexts = [];
    }

    /**
     * @return object|null The approved sales partner the person belongs to; null without the partner
     *                     programme
     */
    protected function getApprovedPartner(int $partyId): ?object
    {
        if (!$this->partnerProgram->isEnabled()) {
            return null;
        }

        return $this->partners->getApprovedOfParty($partyId);
    }
}
