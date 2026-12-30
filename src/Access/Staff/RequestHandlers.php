<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Agents\Access\StoreAgentSettings;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPeople;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerAccounts;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerSettings;
use Rovexo\CbxCore\Sales\Approvals\ApprovalKinds;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientListChanges;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientLists;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * Who is told about what waits for the store, and decides it: the tab "Who handles what" of the Permissions screen.
 *
 * It reads and writes the lists the store always had (Recipients\RecipientLists, QuotePricerSettings,
 * RecommendationPeople); it keeps nothing of its own. A kind of request a store adds (ApprovalKinds) has a row too.
 *
 * @phpstan-type Person array{id: int|string, name: string, isGone: bool, isBlocked: bool}
 * @phpstan-type Handler array{key: string, label: string, permissions: list<string>, first: string, people: list<Person>,
 *                             inherited: bool, mayChange: bool, alsoCount: int, alsoText: string}
 */
class RequestHandlers
{
    /** What visitors ask for in the AI chat: the supervisor and each group's people */
    public const RECOMMENDATIONS = 'recommendations';

    /** The wishes that go to the software vendor */
    public const VENDOR = 'vendor';

    protected const CONVERSATIONS = 'conversations:manage';

    /** @var array<string, int> */
    protected array $counts = [];

    public function __construct(
        protected ApprovalKinds $kinds,
        protected RecipientLists $lists,
        protected RecipientListChanges $changes,
        protected QuotePricerSettings $pricerSettings,
        protected QuotePricerAccounts $pricerAccounts,
        protected StoreAgentSettings $agentSettings,
        protected RecommendationPeople $recommendations,
        protected BackOfficeAccounts $backOfficeAccounts,
        protected CommerceSettings $settings,
        protected StaffRights $staffRights,
        protected NamingRights $naming,
        protected Permissions $permissions,
    ) {
    }

    /**
     * @return list<Handler> Every kind of request, the row for all of them first
     */
    public function getRequests(): array
    {
        $handlers = [$this->make(
            RecipientLists::DEFAULT_ROW,
            KText::_('PERMISSIONS_HANDLES_DEFAULT', 'Every kind that names nobody'),
            [Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE],
            '',
            $this->lists->getAll()[RecipientLists::DEFAULT_ROW]['users'] ?? []
        )];

        foreach ($this->kinds->getStoreKinds() as $kind) {
            $definition = new Row($this->kinds->get($kind) ?? []);

            if (!$definition->bool('inUse')) {
                continue;
            }

            $isPrices = ($kind === ApprovalTypes::PRICE_RELEASE);
            $entry = $isPrices ? ['users' => $this->pricerSettings->getAccountIds(), 'inherited' => false] : $this->lists->getEffective($kind);
            $managersFirst = $isPrices ? $this->pricerSettings->getMode() === QuotePricerSettings::MODE_MANAGER : $definition->bool('managers');

            $handlers[] = $this->make(
                $kind,
                $definition->string('labelPlural'),
                [$definition->string('permission', Permissions::CUSTOMERS_APPROVE)],
                $managersFirst ? KText::_('PERMISSIONS_HANDLES_MANAGER_FIRST', 'The regional sales manager, then') : '',
                $entry['users'],
                $entry['inherited']
            );
        }

        return $handlers;
    }

    /**
     * @return list<Handler> What visitors ask for in the AI chat
     */
    public function getConversations(): array
    {
        $supervised = $this->recommendations->isSupervised();
        $people = $supervised ? [$this->recommendations->getSupervisorId()] : [];

        if (!$supervised) {
            foreach (RecommendationPeople::AUDIENCES as $audience) {
                $people = [...$people, ...$this->recommendations->getRecipientIds($audience)];
            }
        }

        $reviewer = $this->recommendations->getVendorReviewerId();

        return [
            $this->make(
                self::RECOMMENDATIONS,
                KText::_('PERMISSIONS_HANDLES_RECOMMENDATIONS', 'New recommendations'),
                [self::CONVERSATIONS],
                $supervised ? KText::_('PERMISSIONS_HANDLES_SUPERVISOR_FIRST', 'First to the supervisor:') : '',
                \array_values(\array_unique($people))
            ),
            $this->make(
                self::VENDOR,
                KText::_('PERMISSIONS_HANDLES_VENDOR', 'Wishes to the software vendor'),
                [self::CONVERSATIONS],
                '',
                ($reviewer !== 0) ? [$reviewer] : []
            ),
        ];
    }

    /**
     * @return Handler|null
     */
    public function get(string $key): ?array
    {
        foreach ([...$this->getRequests(), ...$this->getConversations()] as $handler) {
            if ($handler['key'] === $key) {
                return $handler;
            }
        }

        return null;
    }

    /**
     * Whether whoever is signed in can change any of it.
     */
    public function mayChangeAny(): bool
    {
        foreach ([Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE, Permissions::QUOTES_PRICE, self::CONVERSATIONS] as $permission) {
            if ($this->naming->mayName([$permission])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the regional sales manager can be asked first for a kind, and that is a choice.
     */
    public function hasManagerChoice(string $key): bool
    {
        return \in_array($key, [ApprovalTypes::PRICE_RELEASE, ApprovalTypes::AGENT_USE], true);
    }

    public function asksManagerFirst(string $key): bool
    {
        return ($key === ApprovalTypes::PRICE_RELEASE)
            ? $this->pricerSettings->getMode() === QuotePricerSettings::MODE_MANAGER
            : $this->agentSettings->getApprover() === StoreAgentSettings::APPROVER_MANAGER;
    }

    /**
     * Writes who handles a kind of request.
     *
     * @param list<int> $accountIds
     * @param bool|null $managerFirst Null where that is no choice (hasManagerChoice())
     * @throws \Rovexo\CbxCore\Framework\Errors\ValidationException When whoever is signed in may not choose that
     */
    public function change(string $key, array $accountIds, ?bool $managerFirst = null): void
    {
        $handler = $this->get($key);

        if ($handler === null || \in_array($key, [self::RECOMMENDATIONS, self::VENDOR], true)) {
            return;
        }

        $this->naming->assertMayName($handler['permissions']);

        if ($key === ApprovalTypes::PRICE_RELEASE) {
            $this->pricerAccounts->set($accountIds);
        } else {
            $this->changes->setRow($key, ['users' => $accountIds]);
        }

        if ($managerFirst !== null && $this->hasManagerChoice($key)) {
            if ($key === ApprovalTypes::PRICE_RELEASE) {
                $this->settings->set(QuotePricerSettings::SETTING_MODE, $managerFirst ? QuotePricerSettings::MODE_MANAGER : QuotePricerSettings::MODE_ACCOUNTS);
            } else {
                $this->settings->set('agent_request_approver', $managerFirst ? StoreAgentSettings::APPROVER_MANAGER : StoreAgentSettings::APPROVER_STAFF);
            }
        }
    }

    /**
     * The kinds of request somebody of the staff is named for, with what they may do through that.
     *
     * @return array<string, list<string>> Permission => labels of the kinds
     */
    public function getNamedFor(int $accountId): array
    {
        $named = [];

        foreach ($this->getRequests() as $handler) {
            if ($handler['key'] === RecipientLists::DEFAULT_ROW) {
                continue;
            }

            foreach ($handler['people'] as $person) {
                if ((string) $person['id'] === (string) $accountId) {
                    $named[$handler['permissions'][0]][] = $handler['label'];
                }
            }
        }

        return $named;
    }

    /**
     * @param list<string> $permissions
     * @param array<array-key, int|string> $accountIds
     * @return Handler
     */
    protected function make(string $key, string $label, array $permissions, string $first, array $accountIds, bool $inherited = false): array
    {
        $count = $this->countWith($permissions[0]);
        $right = ($permissions[0] === self::CONVERSATIONS) ? $this->permissions->getAreas()['conversations']->label : $this->permissions->getLabel($permissions[0]);

        return [
            'key' => $key,
            'label' => $label,
            'permissions' => $permissions,
            'first' => $first,
            'people' => \array_values(\array_map(fn (int|string $id): array => $this->toPerson($id), $accountIds)),
            'inherited' => $inherited,
            'mayChange' => $this->naming->mayName($permissions),
            'alsoCount' => $count,
            'alsoText' => ($count === 1)
                ? \sprintf(KText::_('PERMISSIONS_HANDLES_ALSO_ONE', '1 person has %s'), $right)
                : \sprintf(KText::_('PERMISSIONS_HANDLES_ALSO_MANY', '%1$s people have %2$s'), $count, $right),
        ];
    }

    protected function countWith(string $permission): int
    {
        return $this->counts[$permission] ??= \count($this->staffRights->getAccountIdsWith($permission));
    }

    /**
     * @return Person
     */
    protected function toPerson(int|string $accountId): array
    {
        $account = Row::of($this->backOfficeAccounts->getAccount($accountId));

        if ($account === null) {
            return ['id' => $accountId, 'name' => \sprintf(KText::_('PERMISSIONS_ACCOUNT_GONE', 'Account %s'), $accountId), 'isGone' => true, 'isBlocked' => false];
        }

        return [
            'id' => $accountId,
            'name' => ($account->string('name') !== '') ? $account->string('name') : $account->string('email'),
            'isGone' => false,
            'isBlocked' => $account->bool('blocked'),
        ];
    }
}
