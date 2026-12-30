<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use KenedoTimeHelper;
use Rovexo\CbxCore\Customer\Parties\PartyRecords;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The organization party that stands for a company on documents (`#__cbx_party`, kind organization).
 *
 * Documents and the party lists read the party; the company record (`#__cbx_company`) is what the store edits.
 */
class CompanyParties
{
    public function __construct(protected Database $database, protected PartyRecords $records)
    {
    }

    /**
     * Creates the organization party of a company.
     *
     * @param object $profile company_name, company_email, company_phone, tax_id
     * @return int The party's id
     * @throws \Exception When the parties' model cannot store it
     */
    #[LegacyName('ConfigboxCommerce2Partner::createOrganizationParty')]
    public function create(object $profile): int
    {
        $model = $this->records->model();
        $company = new Row(get_object_vars($profile));

        $organization = $this->records->blank($model);
        $organization->kind = 'organization';
        $organization->is_anonymous = 0;
        $organization->platform_user_id = null;
        $organization->display_name = trim($company->string('company_name'));
        $organization->email = !empty($company->raw('company_email')) ? $company->string('company_email') : null;
        $organization->phone = !empty($company->raw('company_phone')) ? $company->string('company_phone') : null;
        $organization->tax_id = !empty($company->raw('tax_id')) ? $company->string('tax_id') : null;

        $model->prepareForStorage($organization);
        $model->store($organization);

        return PartyRecords::idOf($organization);
    }

    /**
     * Copies name, e-mail address, phone number and tax id from the company record onto its organization
     * party. An e-mail address, phone number or tax id the company record no longer has is taken off the party
     * too (NULL, as create() stores what a company does not have): documents made from then on do not name it.
     * The name is copied as it is.
     */
    #[LegacyName('ConfigboxCommerce2Partner::syncOrganizationParty')]
    public function sync(int $companyId): void
    {
        $company = Row::of($this->database->getRow('SELECT * FROM `#__cbx_company` WHERE `id` = :id', ['id' => $companyId]));

        if ($company === null || $company->int('party_id') === 0) {
            return;
        }

        $values = ['display_name' => $company->string('company_name')];

        // What the company record has, and nothing where it has nothing: a value that was emptied there goes
        foreach (['email' => 'company_email', 'phone' => 'company_phone', 'tax_id' => 'tax_id'] as $column => $from) {
            $values[$column] = ($company->string($from) !== '') ? $company->string($from) : null;
        }

        $values['updated_at'] = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

        $this->database->run(
            'UPDATE `#__cbx_party` SET ' . implode(', ', array_map(fn (string $column): string => $this->database->quoteName($column) . ' = ?', array_keys($values))) . ' WHERE `id` = ?',
            [...array_values($values), $company->int('party_id')]
        );
    }
}
