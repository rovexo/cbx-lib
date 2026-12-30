<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Runtime;
use Throwable;

/**
 * Who the back-office user of the request is for the regional scope: their account, the regional sales
 * manager's record linked to it, and whether they see only their own sales partners.
 *
 * A regional sales manager's record can be linked to a back-office user (`platform_user_id` on
 * #__cbx_regional_sales_manager). WHO IS RESTRICTED:
 *
 *   - the host's highest privilege (BackOfficeUsers::getBackOfficeAccessLevel() 'full': Joomla's Super User) -
 *     never;
 *   - a user the host marks as regional sales manager only ('regional_manager': Joomla's "Regional sales
 *     manager only" permission) - always, with or without a linked record; without one they see no sales
 *     partner at all (the link went missing: closed, not open);
 *   - any other back-office user ('standard') - while linked to a manager's record.
 *
 * Nobody is restricted in a trusted process (the command line: the server's operator), and nobody on a host
 * that does not say who its back-office user is (the account 0). An account the host does not know is
 * 'standard' on the hosts as they are: not restricted unless a manager's record is linked to its number. The
 * scope narrows; whether somebody may enter the back office at all is the host's permission check, which runs
 * before it.
 *
 * API tokens are out of scope: the entity API and the MCP server authenticate by bearer token, a token is
 * minted on a screen a restricted user cannot open and is bound to no back-office user.
 *
 * Worked out once per request and kept. forget() makes the next question work it out again (the request goes on
 * as somebody else); what VisibleIds remembers of the sales partners is a separate memory (ScopeMemory::forget()
 * drops both).
 *
 * @see docs/technical/com_configbox_regional_manager_scope.md
 */
class ManagerIdentity
{
    /** @var array{userId: int, level: string, managerId: int, restricted: bool}|null What this request found out */
    protected ?array $state = null;

    /** Whether the manager's table has the link column (migration 3.8.54); null until asked */
    protected ?bool $hasLinkColumn = null;

    public function __construct(
        protected Runtime $runtime,
        protected BackOfficeUsers $backOffice,
        protected Database $database,
        protected SchemaReader $schema,
        protected ScopeActor $actor,
        protected HostUsers $hostUsers,
    ) {
    }

    /**
     * @return int The back-office user the scope is asked for, 0 for nobody (and in a trusted process)
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getCurrentUserId')]
    public function getUserId(): int
    {
        return ($this->state ?? $this->load())['userId'];
    }

    /**
     * @return int The regional sales manager's record linked to the current back-office user - also for a full
     *             administrator, who is not restricted but has "their" partners too. 0 for none
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getCurrentManagerId')]
    public function getManagerId(): int
    {
        return ($this->state ?? $this->load())['managerId'];
    }

    /**
     * @return bool Whether the current user sees only their own sales partners
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::isRestricted')]
    public function isRestricted(): bool
    {
        return ($this->state ?? $this->load())['restricted'];
    }

    /**
     * Forgets whose scope it is: the request goes on as somebody else.
     */
    public function forget(): void
    {
        $this->state = null;
    }

    /**
     * @return int The regional sales manager's record linked to that back-office user, 0 for none. Asked of the
     *             table every time
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getManagerIdForUser')]
    public function getManagerIdOfUser(int $backOfficeUserId): int
    {
        if ($backOfficeUserId === 0 || !$this->hasLinkColumn()) {
            return 0;
        }

        return (int) $this->database->getValue(
            'SELECT `id` FROM `#__cbx_regional_sales_manager` WHERE `platform_user_id` = :user LIMIT 1',
            ['user' => $backOfficeUserId]
        );
    }

    /**
     * @return array{userId: int, level: string, managerId: int, restricted: bool}
     */
    protected function load(): array
    {
        $state = ['userId' => 0, 'level' => 'full', 'managerId' => 0, 'restricted' => false];

        $actingUserId = $this->actor->getUserId();

        if ($actingUserId !== null) {
            // Somebody named decides in this request (ScopeActor). Where the back office has accounts of its own
            // (Magento), that is a storefront account: never look its id up among the back-office users. "full"
            // here is only the regional scope (nobody's sales partners are narrowed), NOT a permission: naming an
            // account is for tests, and a live caller has to check the person's rights itself.
            // Somebody named who is nobody the host knows - a value that is no account id, or the id of an
            // account that is not there: a manager without sales partners. They see nothing. The account 0
            // stays "nobody is signed in".
            if ($actingUserId < 0) {
                return $this->state = ['userId' => 0, 'level' => 'regional_manager', 'managerId' => 0, 'restricted' => true];
            }

            if (!$this->backOffice->backOfficeUsersAreStorefrontAccounts()) {
                return $this->state = $state;
            }

            if ($actingUserId > 0 && !$this->isAccount($actingUserId)) {
                return $this->state = ['userId' => $actingUserId, 'level' => 'regional_manager', 'managerId' => 0, 'restricted' => true];
            }

            $state['userId'] = $actingUserId;
        } elseif ($this->runtime->isTrusted()) {
            // A trusted process is the server's operator (KenedoController::isAuthorized())
            return $this->state = $state;
        } else {
            try {
                $state['userId'] = $this->backOffice->getBackOfficeUserId();
            } catch (Throwable) {
                $state['userId'] = 0;
            }
        }

        if ($state['userId'] === 0) {
            return $this->state = $state;
        }

        $state['managerId'] = $this->getManagerIdOfUser($state['userId']);

        $level = $this->backOffice->getBackOfficeAccessLevel($state['userId']);
        $state['level'] = \in_array($level, ['full', 'standard', 'regional_manager'], true) ? $level : 'standard';

        $state['restricted'] = ($state['level'] === 'regional_manager' || ($state['level'] === 'standard' && $state['managerId'] > 0));

        return $this->state = $state;
    }

    /**
     * The link column arrives with migration 3.8.54. The scope is asked on every back-office request, the one
     * that applies the migration included.
     */
    /**
     * @return bool Whether the host has an account with that id. A host that cannot say is taken to have none
     */
    protected function isAccount(int $accountId): bool
    {
        try {
            return $this->hostUsers->getUserName($accountId) !== '';
        } catch (Throwable) {
            return false;
        }
    }

    protected function hasLinkColumn(): bool
    {
        return $this->hasLinkColumn ??= ($this->schema->hasTable('#__cbx_regional_sales_manager') && $this->schema->hasColumn('#__cbx_regional_sales_manager', 'platform_user_id'));
    }
}
