<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KText;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationLabels;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPeople;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPermissions;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerSettings;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Sales\Approvals\ApprovalKinds;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientLists;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * The roles the step "Who handles what" asks about - who decides requests, who prices quotes, who acts on what
 * visitors ask for - and what each of their rows names today.
 *
 * The owner chooses from the site's accounts - themselves first; "Somebody else" searches every account. The
 * chosen account is named in the role's list (Permissions › Who handles what): being listed lets
 * it decide or price, and puts it into the role's website group, which only shows it the menu item. "Decide
 * later" stores nothing and leaves the step skipped, so its checklist item stays on the dashboard.
 *
 * A store adds a role or a row by replacing this class with `CbxCustom\Store\SetupAssistant\SetupRoles`.
 */
class SetupRoles
{
    public const ROLE_APPROVALS = 'approvals';
    public const ROLE_PRICERS = 'pricers';

    /** Who acts on what visitors ask for: the supervisor and each group's person */
    public const ROLE_RECOMMENDATIONS = 'recommendations';

    public function __construct(
        protected ApprovalKinds $approvalKinds,
        protected RecommendationLabels $recommendationLabels,
        protected RecommendationPeople $recommendationPeople,
        protected RecommendationPermissions $recommendationPermissions,
        protected QuotePricingPermissions $pricingPermissions,
        protected QuotePricerSettings $pricerSettings,
        protected StoreDeciders $storeDeciders,
        protected RecipientLists $recipientLists,
        protected BackOfficeAccounts $backOfficeAccounts,
        protected SetupWebsiteGroups $websiteGroups,
        protected BackOfficeUsers $backOfficeUsers
    ) {
    }

    /**
     * @return array<string, array{title: mixed, rowTitle: mixed, description: mixed, question: mixed, groupRole: string, rows: array<string, array{label: mixed, main: bool}>}>
     *         role => title, groupRole (the kind of website group that carries the permission, '' for none), rows
     *         (row key => label, main: the row every store answers)
     */
    #[LegacyName('ConfigboxSetupAssistant::getRoles')]
    public function getAll(): array
    {
        $approvalRows = [
            RecipientLists::DEFAULT_ROW => ['label' => KText::_('SETUP_ROLE_APPROVALS_DEFAULT', 'Every kind of request'), 'main' => true],
        ];

        foreach ($this->approvalKinds->getStoreKinds() as $type) {
            $definition = $this->approvalKinds->get($type);
            if ($type === ApprovalTypes::PRICE_RELEASE || !$definition || empty($definition['inUse'])) {
                continue;
            }
            $approvalRows[$type] = ['label' => StepValues::text($definition['labelPlural']), 'main' => false];
        }

        // The supervisor first, then one row per group of recommendations (not the software vendor's -
        // they go to the vendor relay).
        $recommendationRows = [
            'supervisor' => ['label' => KText::_('SETUP_ROLE_RECOMMENDATIONS_SUPERVISOR', 'Supervisor'), 'main' => true],
        ];

        $audienceLabels = $this->recommendationLabels->getAudienceLabels();
        foreach (RecommendationPeople::AUDIENCES as $audience) {
            $recommendationRows[$audience] = ['label' => $audienceLabels[$audience] ?? $audience, 'main' => false];
        }

        return [
            self::ROLE_APPROVALS => [
                'title' => KText::_('SETUP_ROLE_APPROVALS', 'Who decides account requests'),
                'rowTitle' => KText::_('SETUP_ROLE_APPROVALS_ROW', 'Account requests'),
                'description' => KText::_('SETUP_ROLE_APPROVALS_DESC', 'Sales partner and company accounts, AI agent use, held agent orders. They are told by e-mail and decide on the Approvals page.'),
                'question' => KText::_('SETUP_ROLE_APPROVALS_QUESTION', 'Who decides account requests?'),
                'groupRole' => 'store_approvers',
                'rows' => $approvalRows,
            ],
            self::ROLE_PRICERS => [
                'title' => KText::_('SETUP_ROLE_PRICERS', 'Who prices quotes that wait for prices'),
                'rowTitle' => KText::_('SETUP_ROLE_PRICERS_ROW', 'Prices for quotes that wait for prices'),
                'description' => KText::_('SETUP_ROLE_PRICERS_DESC', 'Only when quotes are priced by hand, or a partner’s manager is away.'),
                'question' => KText::_('SETUP_ROLE_PRICERS_QUESTION', 'Who prices quotes that wait for prices?'),
                'groupRole' => 'pricers',
                'rows' => [
                    'default' => ['label' => KText::_('SETUP_ROLE_PRICERS_DEFAULT', 'Quotes that wait for prices'), 'main' => true],
                ],
            ],
            self::ROLE_RECOMMENDATIONS => [
                'title' => KText::_('SETUP_ASSISTANT_STEP_RECOMMENDATIONS', 'Who acts on what visitors ask for'),
                'rowTitle' => KText::_('SETUP_ROLE_RECOMMENDATIONS_ROW', 'What visitors ask for in the AI chat'),
                'description' => KText::_('SETUP_ROLE_RECOMMENDATIONS_DESC', 'The chat turns visitor wishes into recommendations. A supervisor gets them all first, or each group gets theirs.'),
                'question' => KText::_('SETUP_ROLE_RECOMMENDATIONS_QUESTION', 'Who gets what visitors ask for first?'),
                // No website group: being named is what lets an account see its recommendations.
                'groupRole' => '',
                'rows' => $recommendationRows,
            ],
        ];
    }

    /**
     * @param int|string|null $platformUserId The account; null for the person signed in
     * @return bool Whether the account holds the role's permission
     */
    #[LegacyName('ConfigboxSetupAssistant::holdsRole')]
    public function holdsRole(string $role, int|string|null $platformUserId): bool
    {
        if ($role === self::ROLE_PRICERS) {
            return ($platformUserId === null) ? $this->pricingPermissions->mayPrice() : $this->pricingPermissions->mayStaffPrice($platformUserId);
        }

        if ($role === self::ROLE_RECOMMENDATIONS) {
            return $this->recommendationPermissions->maySeeList(($platformUserId === null) ? null : (int) $platformUserId);
        }

        return ($platformUserId === null) ? $this->storeDeciders->mayDecide() : $this->storeDeciders->mayStaffDecide($platformUserId);
    }

    /**
     * @return object|null The account (id, name, email, blocked ...): one of the back office's own users where it has
     *                     such (Magento), else of the website
     */
    public function getAccount(string $role, int|string $userId): ?object
    {
        return $this->backOfficeAccounts->getAccount($userId);
    }

    /**
     * Why the assistant cannot give the role to an account that does not hold it yet - '' when it can.
     *
     * @return mixed A text
     */
    #[LegacyName('ConfigboxSetupAssistant::whyRoleCannotBeGiven')]
    public function whyCannotBeGiven(string $role): mixed
    {
        $groupRole = $this->getAll()[$role]['groupRole'] ?? null;

        // Without a website group nobody is put anywhere - there is nothing that could stop it. Users of the back office's
        // own are in none.
        if ($groupRole === '' || $this->backOfficeAccounts->areSeparate()) {
            return '';
        }

        $groupRole = (string) $groupRole;

        if (!$this->websiteGroups->isAvailable()) {
            return KText::_('SETUP_ROLE_NO_GROUPS', 'this website has no groups CBX can set up');
        }

        if (!$this->websiteGroups->getGroupIdForNamed($groupRole)) {
            return \sprintf(StepValues::text(KText::_('SETUP_ROLE_GROUP_MISSING', 'the website group “%s” is not there yet – the step about website groups makes it')), $this->websiteGroups->getTitle($groupRole));
        }

        if (!$this->backOfficeUsers->userCanEditPlatformUsers()) {
            return KText::_('SETUP_ROLE_NOT_ALLOWED', 'you may not change the groups of the website’s users');
        }

        return '';
    }

    /**
     * What a role's row names today.
     *
     * @return array{users: array<array-key, int|string>, others: array{}} users (ids), others (nothing since
     *         3.8.285: the rows name accounts only)
     */
    #[LegacyName('ConfigboxSetupAssistant::getRoleRowValue')]
    public function getRowValue(string $role, string $row): array
    {
        if ($role === self::ROLE_PRICERS) {
            return ['users' => $this->pricerSettings->getAccountIds(), 'others' => []];
        }

        if ($role === self::ROLE_RECOMMENDATIONS) {
            if ($row === 'supervisor') {
                $supervisorId = $this->recommendationPeople->getSupervisorId();

                return ['users' => ($supervisorId && $this->recommendationPeople->isSupervised()) ? [$supervisorId] : [], 'others' => []];
            }

            return ['users' => $this->recommendationPeople->getRecipientIds($row), 'others' => []];
        }

        $entry = $this->recipientLists->getAll()[$row] ?? $this->recipientLists->clean([]);

        // Accounts only since 3.8.285 - groups and addresses are gone.
        return ['users' => $entry['users'], 'others' => []];
    }

    /**
     * Whether a role's row takes several people: the approvers of each kind of request, the people who price quotes
     * and each recommendations' group do; the recommendations' supervisor is one person.
     *
     * @param array<array-key, mixed> $row The row's definition (label, main)
     */
    #[LegacyName('ConfigboxSetupAssistant::rowTakesSeveral')]
    public function rowTakesSeveral(string $role, array $row): bool
    {
        return !($role === self::ROLE_RECOMMENDATIONS && !empty($row['main']));
    }
}
