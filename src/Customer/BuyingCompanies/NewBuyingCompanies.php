<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use ConfigboxStorefrontCommerceHelper;
use KenedoTimeHelper;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\Companies\NewCompanies;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use stdClass;

/**
 * A customer founds a buying company in their account: the organization party, the company's record (a
 * company that buys for itself) and the founder as its administrator - all of it or nothing.
 *
 * The VAT ID follows the store's customer fields (the "Account" column): left out where the store hides it,
 * needed where the store requires it.
 */
class NewBuyingCompanies
{
    public function __construct(
        protected Database $database,
        protected Memberships $memberships,
        protected Partners $partners,
        protected NewCompanies $newCompanies,
        protected NewMemberships $newMemberships
    ) {
    }

    /**
     * @return int The company's organization party
     * @throws KenedoValidationException With one issue per field that is missing (company_name,
     *                                   company_tax_id); when the founder belongs to a buying company
     *                                   already, or to a sales partner
     */
    #[LegacyName('ConfigboxCommerce2Mandate::createCompany')]
    public function create(int $founderPartyId, string $name, string $taxId = ''): int
    {
        $name = \trim($name);
        $taxMode = $this->getTaxIdMode();
        $taxId = ($taxMode === 'hidden') ? '' : \trim($taxId);

        // Every problem is named at once, on its field
        $problems = [];

        if ($name === '') {
            $problems[] = ['field' => 'company_name', 'label' => 'company_name', 'message' => KText::_('COMMERCE2_COMPANY_NAME_NEEDED', 'Please enter the company\'s name.')];
        }

        if ($taxMode === 'required' && $taxId === '') {
            $problems[] = ['field' => 'company_tax_id', 'label' => 'company_tax_id', 'message' => KText::_('COMMERCE2_FIELD_ISSUE_REQUIRED', 'Fill in this field.')];
        }

        if ($problems !== []) {
            throw new KenedoValidationException($problems[0]['message'], $problems);
        }

        if ($this->memberships->getOf($founderPartyId) !== null) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_ALREADY_MEMBER', 'You already belong to a company account.'));
        }

        if ($this->partners->getOfParty($founderPartyId) !== null) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_IS_PARTNER', 'Your account belongs to a sales partner. A company account is for companies that buy for themselves.'));
        }

        $now = $this->getNow();
        $displayName = \mb_substr($name, 0, 255);
        $storedTaxId = ($taxId !== '') ? \mb_substr($taxId, 0, 64) : null;

        $companyPartyId = $this->database->transaction(function () use ($founderPartyId, $displayName, $storedTaxId, $now): int {
            $companyPartyId = $this->database->insert(
                "INSERT INTO `#__cbx_party` (`kind`, `display_name`, `tax_id`, `is_anonymous`, `created_at`, `updated_at`)
                VALUES ('organization', :name, :taxId, '0', :created, :updated)",
                ['name' => $displayName, 'taxId' => $storedTaxId, 'created' => $now, 'updated' => $now]
            );

            // The company record the back office keeps - a company that buys for itself, on the party made above
            $profile = new stdClass();
            $profile->party_id = $companyPartyId;
            $profile->company_name = $displayName;
            $profile->tax_id = $storedTaxId;
            $this->newCompanies->create(CompanyTypes::DIRECT_CUSTOMER, $profile);

            $this->newMemberships->add($founderPartyId, $companyPartyId, MemberRoles::ADMIN, null, null);

            return $companyPartyId;
        });

        $this->memberships->forget();

        return $companyPartyId;
    }

    /**
     * @return string How the store asks for the VAT ID in the account: hidden | optional | required
     */
    protected function getTaxIdMode(): string
    {
        $modes = ConfigboxStorefrontCommerceHelper::getAccountFieldModes();
        $mode = \is_array($modes) ? ($modes['tax_id'] ?? null) : null;

        return \is_string($mode) ? $mode : 'optional';
    }

    /**
     * @return string The time of the request, as the tables store it
     */
    protected function getNow(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }
}
