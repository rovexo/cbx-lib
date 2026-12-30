<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KText;
use Rovexo\CbxCore\Customer\AccountSecurity\AccountKinds;
use Rovexo\CbxCore\Customer\AccountSecurity\SecuritySupport;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInPolicies;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountOffer;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\StaffRights;

/**
 * The steps of the phase "People" as they ship: accounts and website groups, sales partners, the store's own staff,
 * who handles what.
 *
 * A store changes a step through onConfigboxGetSetupSteps, or replaces this class with
 * `CbxCustom\Store\SetupAssistant\PeopleStepDefinitions`.
 */
class PeopleStepDefinitions
{
    public function __construct(protected StaffRights $staffRights, protected SecuritySupport $security, protected SignInPolicies $policies, protected BackOfficeUsers $backOfficeUsers)
    {
    }

    /**
     * @return array<string, array<string, mixed>> step key => definition (the keys are said at StepList::getAll())
     */
    public function get(): array
    {
        return [

            // The old steps groups and companies (keys still accepted) are this one now.
            'accounts' => [
                'type' => 'fields',
                'phase' => 'people', 'position' => 10,
                'features' => [SetupFeatures::PARTNERS, SetupFeatures::COMPANIES, SetupFeatures::AGENTS, SetupFeatures::QUOTES],
                'title' => KText::_('SETUP_STEP_ACCOUNTS_TITLE', 'Accounts and website groups'),
                'intro' => KText::_('SETUP_STEP_ACCOUNTS_PURPOSE', 'Who may open a company account, and the website groups that give each kind of account its pages.'),
                'introMore' => KText::_('SETUP_STEP_ACCOUNTS_INTRO', 'How customers get a company account, and which website group each kind of account is in.'),
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                // Asked only while company accounts are among the features (getStepsForStore()).
                'fields' => ['company_accounts_mode'],
                'fieldsFor' => ['company_accounts_mode' => SetupFeatures::COMPANIES],
                'fieldLabels' => ['company_accounts_mode' => KText::_('SETUP_ACCOUNTS_COMPANY_LABEL', 'Company accounts for your customers')],
                'fieldHelps' => ['company_accounts_mode' => ''],
                'fieldChoices' => [
                    'company_accounts_mode' => [
                        CompanyAccountOffer::OPEN => ['label' => KText::_('SETUP_ACCOUNTS_COMPANY_OPEN', 'Open to everyone'), 'hint' => KText::_('SETUP_ACCOUNTS_COMPANY_OPEN_HINT', 'a customer sets up the company account themselves')],
                        CompanyAccountOffer::ON_REQUEST => ['label' => KText::_('SETUP_ACCOUNTS_COMPANY_REQUEST', 'On request'), 'hint' => KText::_('SETUP_ACCOUNTS_COMPANY_REQUEST_HINT', 'a customer applies and you approve')],
                    ],
                ],
                // The website groups and the accounts in none, under the fields.
                'partsEnd' => ['groups'],
            ],

            'partners' => [
                'type' => 'fields',
                'phase' => 'people', 'position' => 20,
                'features' => [SetupFeatures::PARTNERS],
                'title' => KText::_('SETUP_ASSISTANT_STEP_PARTNERS', 'Sales partners'),
                'intro' => KText::_('SETUP_ASSISTANT_STEP_PARTNERS_PURPOSE', 'What your sales partners earn and see. Each partner can differ on its own record.'),
                'introMore' => KText::_('SETUP_ASSISTANT_STEP_PARTNERS_INTRO', 'What your sales partners earn and see. Each partner can be set differently on its own record later.'),
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                'fields' => ['partner_commission_percent', 'partner_customer_disclosure', 'partner_territories_enabled', 'partner_welcome_auto'],
                'columns' => 2,
                'fieldLabels' => [
                    'partner_customer_disclosure' => KText::_('SETUP_PARTNERS_DISCLOSURE_LABEL', 'Partners name their customers'),
                    'partner_territories_enabled' => KText::_('SETUP_PARTNERS_TERRITORIES_LABEL', 'Sales territories'),
                    'partner_welcome_auto' => KText::_('SETUP_PARTNERS_WELCOME_LABEL', 'Welcome e-mail when a company is approved'),
                ],
                'fieldHelps' => ['partner_commission_percent' => '', 'partner_customer_disclosure' => ''],
                'fieldChoices' => [
                    'partner_customer_disclosure' => [
                        'required' => ['label' => KText::_('COMMERCE2_DISCLOSURE_REQUIRED', 'Must name the customer'), 'hint' => ''],
                        'optional' => ['label' => KText::_('COMMERCE2_DISCLOSURE_OPTIONAL', 'May keep the customer to itself'), 'hint' => ''],
                    ],
                ],
                'fieldSwitches' => [
                    'partner_territories_enabled' => ['hint' => KText::_('SETUP_PARTNERS_TERRITORIES_HINT', 'Each partner gets its postcodes or regions; requests go to the right one.')],
                    'partner_welcome_auto' => ['hint' => KText::_('SETUP_PARTNERS_WELCOME_HINT', 'Sent by the partner’s name to the new customer.')],
                ],
                // The sales partners who cannot order from the cart, with the fix, under the fields
                'partsEnd' => ['partners_fix'],
            ],

            // The people who work for the store: everybody has an administrator at least. Where the host has no roles,
            // there is nobody to show.
            'staff' => [
                'type' => 'fields',
                'phase' => 'people', 'position' => 25,
                'since' => '3.8.956',
                'available' => $this->staffRights->hasRoles(),
                'title' => KText::_('SETUP_STEP_STAFF', 'Your staff'),
                'intro' => KText::_('SETUP_STEP_STAFF_PURPOSE', 'Who works in the back office, and what each person may do.'),
                'part' => 'staff',
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                // A back office with users of its own (Magento) has its own second step
                'fields' => $this->backOfficeUsers->backOfficeUsersAreStorefrontAccounts() ? ['signin_second_step_staff'] : [],
                'fieldLabels' => ['signin_second_step_staff' => KText::_('SETUP_STAFF_SECURITY', 'Passkey or authenticator app for your staff')],
                'fieldChoices' => ['signin_second_step_staff' => $this->getSecurityChoices()],
            ],

            // Who handles what: the people for account requests, quote prices and what visitors ask for - the old
            // steps approvals and recommendations (keys still accepted) and the quotes step's pricers.
            'roles' => [
                'type' => 'fields',
                'phase' => 'people', 'position' => 30,
                'since' => '3.8.520',
                'features' => [SetupFeatures::PARTNERS, SetupFeatures::COMPANIES, SetupFeatures::AGENTS, SetupFeatures::QUOTES, SetupFeatures::ASSISTANT],
                'title' => KText::_('SETUP_STEP_ROLES', 'Who handles what'),
                'intro' => KText::_('SETUP_STEP_ROLES_PURPOSE', 'Who at your store decides requests, prices quotes and acts on what visitors ask for.'),
                'introMore' => KText::_('SETUP_STEP_ROLES_INTRO', 'Some things wait for a person at your store. Choose who is told and decides – you, somebody else, or nobody yet.'),
                'model' => 'ConfigboxModelConfig',
                'recordId' => 1,
                'fields' => ['quote_pricers_mode'],
                'fieldsFor' => ['quote_pricers_mode' => [SetupFeatures::QUOTES, SetupFeatures::PARTNERS]],
                // Asked once: a switch in the quote pricers' row of the roles (part role_pricers_mode)
                'fieldsInPart' => ['quote_pricers_mode' => 'role_pricers_mode'],
                // Each role only for the features it serves (getStepsForStore()).
                'roles' => [SetupRoles::ROLE_APPROVALS, SetupRoles::ROLE_PRICERS, SetupRoles::ROLE_RECOMMENDATIONS],
                'rolesFor' => [
                    SetupRoles::ROLE_APPROVALS => [SetupFeatures::PARTNERS, SetupFeatures::COMPANIES, SetupFeatures::AGENTS, SetupFeatures::QUOTES],
                    SetupRoles::ROLE_PRICERS => [SetupFeatures::QUOTES, SetupFeatures::PARTNERS],
                    SetupRoles::ROLE_RECOMMENDATIONS => [SetupFeatures::ASSISTANT],
                ],
            ],

        ];
    }

    /**
     * @return array<string, array{label: string, hint: string}> "Required" is left out where the host has neither passkeys nor apps
     */
    protected function getSecurityChoices(): array
    {
        $choices = [
            SignInPolicies::RECOMMENDED => ['label' => (string) KText::_('SETUP_CHECK_LEVEL_RECOMMENDED', 'Recommended'), 'hint' => (string) KText::_('SETUP_STAFF_SECURITY_RECOMMENDED_HINT', 'Everybody is asked to set one up, and may leave it out.')],
            SignInPolicies::REQUIRED => ['label' => (string) KText::_('SETUP_STATE_REQUIRED', 'Required'), 'hint' => (string) KText::_('SETUP_STAFF_SECURITY_REQUIRED_HINT', 'Nobody gets in without one – you included. If you have none yet, you are asked to set it up right after saving.')],
            SignInPolicies::OPTIONAL => ['label' => (string) KText::_('SETUP_ASSISTANT_LEGAL_OPTIONAL', 'Optional'), 'hint' => (string) KText::_('SETUP_STAFF_SECURITY_OPTIONAL_HINT', 'Nobody is asked.')],
        ];

        if (!$this->security->isAvailable() && $this->policies->get(AccountKinds::STAFF) !== SignInPolicies::REQUIRED) {
            unset($choices[SignInPolicies::REQUIRED]);
        }

        return $choices;
    }
}
