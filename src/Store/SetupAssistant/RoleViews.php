<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPeople;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * A role as its step shows it: the choices and what each row has chosen now.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\RoleViews`.
 */
class RoleViews
{
    /** A main row left for later */
    public const CHOICE_LATER = 'later';

    /** A row whose list names more than an account of the choices: left as it is */
    public const CHOICE_KEEP = 'keep';

    /** A kind's row that follows the main row */
    public const CHOICE_SAME = 'same';

    /** The recommendations' supervisor row: no supervisor */
    public const CHOICE_NONE = 'none';

    /** A recommendations' group row: nobody yet */
    public const CHOICE_NOBODY = 'nobody';

    public function __construct(
        protected SetupRoles $roles,
        protected RoleCandidates $candidates,
        protected CommerceSettings $commerceSettings,
        protected SetupWebsiteGroups $websiteGroups
    ) {
    }

    /**
     * @return array<string, mixed> role, title, rowTitle, description, question, groupTitle, cannotGive ('' or
     *                              why), candidates (RoleCandidates), rows (key, label, main, selected: account
     *                              ids, comma-separated, or a CHOICE_ constant, keepLabel, accounts: the people
     *                              selected names - id, name, email, isYou -, several: whether the row takes more
     *                              than one person)
     */
    #[LegacyName('ConfigboxSetupAssistant::getRoleView')]
    public function getOf(string $role): array
    {
        $definition = $this->roles->getAll()[$role];
        $candidates = $this->candidates->getOf($role);
        $rows = [];
        $youId = $this->candidates->getYouId($role);

        foreach ($definition['rows'] as $rowKey => $row) {
            $rowKey = (string) $rowKey;
            $value = $this->roles->getRowValue($role, $rowKey);
            $several = $this->roles->rowTakesSeveral($role, $row);
            $keepLabel = '';
            $accounts = [];

            if (!$value['users']) {
                if ($role === SetupRoles::ROLE_RECOMMENDATIONS) {
                    // The supervisor row: "no supervisor" once the store said so (the switch stored off),
                    // else not decided yet. A group: nobody yet.
                    $selected = $row['main']
                        ? (($this->commerceSettings->get(RecommendationPeople::SETTING_SUPERVISED, '') === '0') ? self::CHOICE_NONE : self::CHOICE_LATER)
                        : self::CHOICE_NOBODY;
                } else {
                    // "Nobody yet" chosen on purpose stays so; never answered is "Decide later"
                    $nobody = ($this->commerceSettings->get('setup_role_nobody_' . $role . '_' . $rowKey, '') === '1');
                    $selected = $row['main'] ? ($nobody ? self::CHOICE_NOBODY : self::CHOICE_LATER) : self::CHOICE_SAME;
                }
            } elseif (($accounts = $this->getRowAccounts($role, $value['users'], $youId)) && (\count($accounts) === 1 || $several)) {
                // The people the row names, each an account that can be chosen here: one, or several where the row takes several
                $selected = \implode(',', \array_column($accounts, 'id'));
            } else {
                $accounts = [];
                $selected = self::CHOICE_KEEP;
                $names = [];
                foreach ($value['users'] as $userId) {
                    $account = $this->roles->getAccount($role, $userId);
                    $names[] = $account ? StepValues::text($account->name ?? '') : '#' . $userId;
                }
                $keepLabel = \implode(', ', $names);
            }

            $rows[$rowKey] = ['key' => $rowKey, 'label' => $row['label'], 'main' => $row['main'], 'selected' => $selected, 'keepLabel' => $keepLabel,
                'accounts' => $accounts, 'several' => $several];
        }

        return [
            'role' => $role,
            'title' => $definition['title'],
            'rowTitle' => $definition['rowTitle'],
            'description' => $definition['description'],
            'question' => $definition['question'],
            'groupTitle' => ($definition['groupRole'] !== '') ? $this->websiteGroups->getTitle($definition['groupRole']) : '',
            'cannotGive' => $this->roles->whyCannotBeGiven($role),
            'candidates' => $candidates,
            'rows' => $rows,
        ];
    }

    /**
     * The accounts a row names, for its chips and the picker - none when one of them is not an account that can be
     * chosen here (deleted, blocked, no e-mail address): the row then keeps what it names (CHOICE_KEEP).
     *
     * @param array<array-key, int|string> $userIds
     * @param int|string                   $youId The signed-in person
     * @return list<array{id: string, name: string, email: string, isYou: bool}>
     */
    protected function getRowAccounts(string $role, array $userIds, int|string $youId): array
    {
        $out = [];

        foreach ($userIds as $userId) {
            $account = $this->roles->getAccount($role, $userId);
            if (!$account || !empty($account->blocked) || ($account->email ?? null) === '') {
                return [];
            }

            $id = StepValues::text($account->id ?? '');

            $out[$id] = ['id' => $id, 'name' => StepValues::text($account->name ?? ''), 'email' => StepValues::text($account->email ?? ''),
                'isYou' => ($youId && (string) $youId === $id)];
        }

        return \array_values($out);
    }
}
