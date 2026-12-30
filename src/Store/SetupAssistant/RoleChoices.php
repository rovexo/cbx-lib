<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\Staff\NamingRights;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPeople;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerAccounts;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerSettings;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientListChanges;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientLists;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientMemory;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Stores what the owner chose for a step's roles.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\RoleChoices`.
 */
class RoleChoices
{
    public function __construct(
        protected SetupRoles $roles,
        protected CommerceSettings $commerceSettings,
        protected QuotePricerAccounts $pricerAccounts,
        protected RecipientLists $recipientLists,
        protected RecipientListChanges $recipientListChanges,
        protected RecommendationPeople $recommendationPeople,
        protected SetupWebsiteGroups $websiteGroups,
        protected StoreDeciders $storeDeciders,
        protected QuotePricingPermissions $pricingPermissions,
        protected RecipientMemory $recipientMemory,
        protected NamingRights $naming,
        protected QuotePricerSettings $pricerSettings
    ) {
    }

    /**
     * Every choice is checked before anything is stored. The accounts chosen (one, or several comma-separated where
     * the row takes several) are put into the role's website group (where the assistant can do that) and named in
     * the role's setting; KEEP and LATER store nothing; SAME takes the kind's own row away.
     *
     * @param array<array-key, mixed> $roleKeys The step's roles
     * @param array<array-key, mixed> $posted   "<role>__<row>" => choice (roles[] of the request)
     * @return array{later: bool, granted: list<mixed>} later (a main row was left for later), granted (names put
     *                                                  into a group)
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxSetupAssistant::storeRoles')]
    public function store(array $roleKeys, array $posted): array
    {
        $roles = $this->roles->getAll();
        $plan = [];
        $issues = [];

        foreach ($roleKeys as $role) {
            if (!(\is_string($role) || \is_int($role)) || !isset($roles[$role])) {
                continue;
            }

            $role = (string) $role;

            foreach ($roles[$role]['rows'] as $rowKey => $row) {
                $rowKey = (string) $rowKey;
                $field = $role . '__' . $rowKey;

                if (!isset($posted[$field])) {
                    continue;
                }

                $choice = \trim(StepValues::text($posted[$field]));

                if ($role === SetupRoles::ROLE_RECOMMENDATIONS) {
                    $allowed = $row['main'] ? [RoleViews::CHOICE_LATER, RoleViews::CHOICE_KEEP, RoleViews::CHOICE_NONE] : [RoleViews::CHOICE_NOBODY, RoleViews::CHOICE_KEEP];
                } else {
                    $allowed = $row['main'] ? [RoleViews::CHOICE_LATER, RoleViews::CHOICE_KEEP, RoleViews::CHOICE_NOBODY] : [RoleViews::CHOICE_SAME, RoleViews::CHOICE_KEEP];
                }

                if (\in_array($choice, $allowed, true)) {
                    $plan[] = ['role' => $role, 'row' => $rowKey, 'choice' => $choice, 'main' => $row['main'], 'accounts' => []];
                    continue;
                }

                // Any account of the site that can sign in: "Somebody else" searches them all. A row that takes several
                // people gets their ids comma-separated.
                $ids = \array_values(\array_unique(\array_filter(\array_map('trim', \explode(',', $choice)), static function (string $id): bool {
                    return $id !== '';
                })));

                $accounts = [];
                foreach ($ids as $id) {
                    $account = $this->roles->getAccount($role, $id);
                    if (!$account || !empty($account->blocked)) {
                        $accounts = [];
                        break;
                    }
                    $accounts[] = $account;
                }

                if (!$accounts) {
                    $issues[] = ['field' => 'role-' . $field, 'label' => '', 'message' => KText::_('SETUP_ROLE_CHOOSE', 'Choose somebody, or Decide later.')];
                    continue;
                }

                if (\count($accounts) > 1 && !$this->roles->rowTakesSeveral($role, $row)) {
                    $issues[] = ['field' => 'role-' . $field, 'label' => '', 'message' => KText::_('SETUP_ROLE_CHOOSE_ONE', 'Choose one person here.')];
                    continue;
                }

                $plan[] = ['role' => $role, 'row' => $rowKey, 'choice' => $choice, 'main' => $row['main'], 'accounts' => $accounts];
            }
        }

        foreach ($plan as $item) {
            try {
                $this->naming->assertMayName($this->getPermissionsNamedBy($item));
            } catch (KenedoValidationException $e) {
                $issues[] = ['field' => 'role-' . $item['role'] . '__' . $item['row'], 'label' => '', 'message' => $e->getMessage()];
            }
        }

        if ($issues) {
            throw new KenedoValidationException('', $issues);
        }

        $later = false;
        $granted = [];

        foreach ($plan as $item) {
            // Remembered, so the step shows "Nobody yet" again instead of "Decide later"; any other answer forgets it
            if ($item['role'] !== SetupRoles::ROLE_RECOMMENDATIONS && $item['main']) {
                $this->commerceSettings->set('setup_role_nobody_' . $item['role'] . '_' . $item['row'], ($item['choice'] === RoleViews::CHOICE_NOBODY) ? '1' : '');
            }

            if ($item['choice'] === RoleViews::CHOICE_LATER) {
                $later = true;
                continue;
            }

            if ($item['choice'] === RoleViews::CHOICE_KEEP) {
                continue;
            }

            // The recommendations: the supervisor switch and account, and each group's one account.
            // No website group to put anybody in.
            if ($item['role'] === SetupRoles::ROLE_RECOMMENDATIONS) {
                $this->storeRecommendationRow($item['row'], $item['choice'], $item['accounts']);
                continue;
            }

            // "Nobody yet" (a main row): the list is emptied on purpose - requests wait on the Approvals page, quotes
            // for prices for whoever has the permission
            if ($item['choice'] === RoleViews::CHOICE_NOBODY) {
                $this->nameAccounts($item['role'], $item['row'], []);
                continue;
            }

            if ($item['choice'] === RoleViews::CHOICE_SAME) {
                $lists = $this->recipientLists->getAll();
                unset($lists[$item['row']]);
                $this->recipientListChanges->replaceAll($lists);
                continue;
            }

            $groupId = $this->websiteGroups->getGroupIdForNamed($roles[$item['role']]['groupRole']);
            $wasInGroup = [];
            $ids = [];

            foreach ($item['accounts'] as $account) {
                $id = StepValues::id($account->id ?? null);
                $wasInGroup[(string) $id] = $groupId ? $this->websiteGroups->hasMember($groupId, $id) : true;
                $ids[] = $id;
            }

            // Named in the role's list. The list puts the accounts into the role's website group (noted as the
            // store's doing, so removing one from the list takes it out again; Super Users are left alone).
            $this->nameAccounts($item['role'], $item['row'], $ids);

            foreach ($item['accounts'] as $account) {
                $id = StepValues::id($account->id ?? null);
                if (!$wasInGroup[(string) $id] && $this->websiteGroups->hasMember($groupId, $id)) {
                    $granted[] = $account->name ?? null;
                }
            }
        }

        $this->storeDeciders->forget();
        $this->pricingPermissions->forget();
        $this->recipientMemory->forget();
        $this->recommendationPeople->forget();

        return ['later' => $later, 'granted' => $granted];
    }

    /**
     * The rights that change hands with a choice; none where the same people stay.
     *
     * @param array{role: string, row: string, choice: string, main: mixed, accounts: list<object>} $item
     * @return list<string>
     */
    protected function getPermissionsNamedBy(array $item): array
    {
        if (\in_array($item['choice'], [RoleViews::CHOICE_LATER, RoleViews::CHOICE_KEEP], true)) {
            return [];
        }

        $row = $item['row'];
        $ids = \array_map(static fn (object $account): string => (string) StepValues::id($account->id ?? null), $item['accounts']);

        if ($item['role'] === SetupRoles::ROLE_RECOMMENDATIONS) {
            if ($row === 'supervisor') {
                $before = $this->recommendationPeople->isSupervised() ? [$this->recommendationPeople->getSupervisorId()] : [];
            } else {
                $before = $this->recommendationPeople->getRecipientIds($row);
            }
            $permissions = ['conversations:manage'];
        } elseif ($item['role'] === SetupRoles::ROLE_PRICERS) {
            $before = $this->pricerSettings->getAccountIds();
            $permissions = [Permissions::QUOTES_PRICE];
        } else {
            $before = $this->recipientLists->getAll()[$row]['users'] ?? [];
            $permissions = ($row === RecipientLists::DEFAULT_ROW)
                ? [Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE]
                : [ApprovalTypes::PERMISSIONS[$row] ?? Permissions::CUSTOMERS_APPROVE];
        }

        return (\array_map('strval', \array_values($before)) === $ids) ? [] : $permissions;
    }

    /**
     * Names the accounts in a role's list: the people who price quotes, or the row of the approvals' recipients.
     *
     * @param list<int|string> $ids None empties the list
     */
    protected function nameAccounts(string $role, string $row, array $ids): void
    {
        if ($role === SetupRoles::ROLE_PRICERS) {
            $this->pricerAccounts->set(\array_map('intval', $ids));

            return;
        }

        $entry = $this->recipientLists->getAll()[$row] ?? $this->recipientLists->clean([]);
        $entry['users'] = $ids;
        $this->recipientListChanges->setRow($row, $entry);
    }

    /**
     * One row of the recommendations role: the supervisor (an account switches supervision on, "none" switches it
     * off) or a group (its accounts become its people, "nobody" empties it).
     *
     * @param list<object> $accounts The accounts of an account choice
     */
    protected function storeRecommendationRow(string $row, string $choice, array $accounts): void
    {
        if ($row === 'supervisor') {
            if ($choice === RoleViews::CHOICE_NONE) {
                $this->commerceSettings->set(RecommendationPeople::SETTING_SUPERVISED, '0');
            } else {
                $this->commerceSettings->set(RecommendationPeople::SETTING_SUPERVISOR, (string) StepValues::number($accounts[0]->id ?? 0));
                $this->commerceSettings->set(RecommendationPeople::SETTING_SUPERVISED, '1');
            }
            $this->recommendationPeople->forget();

            return;
        }

        $config = $this->recommendationPeople->getRecipients();
        $config[$row] = ['users' => ($choice === RoleViews::CHOICE_NOBODY) ? [] : \array_map(static function (object $account): int {
            return StepValues::number($account->id ?? 0);
        }, $accounts)];
        $this->recommendationPeople->setRecipients($config);
    }
}
