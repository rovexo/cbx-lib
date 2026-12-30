<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;
use Throwable;

/**
 * What the pickers of accounts and of website groups offer: Settings > Approvals and > Quotes, the setup
 * assistant.
 *
 * A host that cannot answer a question (HostAccounts) offers nothing there; a host that fails is logged and
 * offers nothing either.
 */
class AccountPicker
{
    /** @var array<array-key, string> Group id => its title, as far as asked in this request */
    protected array $groupTitles = [];

    public function __construct(
        protected HostAccounts $host,
        protected WebsiteGroupSetup $groupSetup,
        protected QuotePricingPermissions $pricingPermissions,
        protected BackOfficeAccounts $backOffice
    ) {
    }

    /**
     * @return list<object> The accounts that hold the approvals permission: id, name, email - by name
     */
    #[LegacyName('ConfigboxApprovalRecipients::getDeciderAccounts')]
    public function getDeciderAccounts(): array
    {
        $accounts = [];

        // Where the back office has users of its own no account of the website may (BackOfficeAccountPicker has those)
        if ($this->backOffice->areSeparate()) {
            return [];
        }

        try {
            foreach ($this->host->getWithCapability(ApprovalTypes::CAPABILITY) ?? [] as $account) {
                $values = self::read($account);

                if (!empty($values->raw('email'))) {
                    $accounts[] = (object) ['id' => $values->raw('id'), 'name' => $values->string('name'), 'email' => $values->string('email')];
                }
            }
        } catch (Throwable $e) {
            KLog::log('Approvals: the platform could not list the accounts that may decide approvals. ' . $e->getMessage(), 'error');
        }

        \usort($accounts, static function (object $a, object $b): int {
            return \strcasecmp(self::read($a)->string('name'), self::read($b)->string('name'));
        });

        return $accounts;
    }

    /**
     * The site's accounts matching a term: any account, by name, user name or e-mail address. Where the host
     * cannot search its accounts, the ones that may decide approvals or price quotes already, filtered here.
     *
     * @param int|null $limit How many at most. Null: as many as there are (the host is asked without a limit)
     * @return list<array{value: string, text: string, name: string, email: string, groups: string, note: string}>
     *         value (the id) and text ("Name (e-mail)") as the remote Tom Select takes them; name, email and
     *         note apart for the setup assistant's people picker
     */
    #[LegacyName('ConfigboxApprovalRecipients::searchAccounts')]
    public function search(string $term, ?int $limit = 30): array
    {
        $term = \trim($term);
        $found = [];

        try {
            $found = $this->host->search($term, $limit);

            if ($found === null) {
                $byId = [];

                foreach (\array_merge($this->getDeciderAccounts(), $this->pricingPermissions->getPermittedAccounts()) as $account) {
                    $byId[self::read($account)->string('id')] = $account;
                }

                $found = [];

                foreach ($byId as $account) {
                    $values = self::read($account);

                    if ($term === '' || \stripos($values->string('name') . ' ' . $values->string('email'), $term) !== false) {
                        $found[] = $account;
                    }
                }

                $found = \array_slice($found, 0, $limit);
            }
        } catch (Throwable $e) {
            KLog::log('Approvals: the platform could not search its accounts. ' . $e->getMessage(), 'error');
            $found = $found ?? [];
        }

        $choices = [];

        foreach ($found as $account) {
            $values = self::read($account);

            if (empty($values->raw('email'))) {
                continue;
            }

            $accountId = $values->raw('id');
            $accountId = (\is_int($accountId) || \is_string($accountId)) ? $accountId : $values->string('id');

            $choices[] = [
                'value' => $values->string('id'),
                'text' => $this->getLabel((object) $values->all()),
                'name' => \trim($values->string('name')),
                'email' => $values->string('email'),
                'groups' => $this->getGroupsText($accountId),
                'note' => $this->backOffice->canOpenBackOffice($accountId) ? '' : KText::_('ACCOUNT_LIST_NO_BACKOFFICE', 'Cannot open the back office'),
            ];
        }

        return $choices;
    }

    /**
     * @return string The website groups the account is in, by title ("Registered, Store approvers"); ''
     *                where the host cannot say
     */
    #[LegacyName('ConfigboxApprovalRecipients::getAccountGroupsText')]
    public function getGroupsText(int|string $accountId): string
    {
        $names = [];

        try {
            $groupIds = $this->host->getGroupIdsOf($accountId);

            if ($groupIds === null) {
                return '';
            }

            foreach ($groupIds as $groupId) {
                if (!\is_int($groupId) && !\is_string($groupId)) {
                    continue;
                }

                if (!isset($this->groupTitles[$groupId])) {
                    $this->groupTitles[$groupId] = $this->host->getGroupTitle($groupId);
                }

                if ($this->groupTitles[$groupId] !== '') {
                    $names[] = $this->groupTitles[$groupId];
                }
            }
        } catch (Throwable) {
            return '';
        }

        return \implode(', ', $names);
    }

    /**
     * @param object $account id, name, email
     * @return string "Name (e-mail)" - how the pickers and lists show an account
     */
    #[LegacyName('ConfigboxApprovalRecipients::getAccountLabel')]
    public function getLabel(object $account): string
    {
        $values = self::read($account);
        $name = \trim($values->string('name'));
        $email = \trim($values->string('email'));

        if ($name === '') {
            return $email;
        }

        return $name . ($email !== '' ? ' (' . $email . ')' : '');
    }

    /**
     * The website groups a group setting offers: every group of the site where the host lists them, else the
     * groups the store's setup made. A group below another is indented with "— " per level, so the select
     * shows the tree (WordPress roles are flat).
     *
     * @return array<array-key, string> Group id => title
     */
    #[LegacyName('ConfigboxApprovalRecipients::getGroupChoices')]
    public function getGroupChoices(): array
    {
        $choices = [];

        try {
            $groups = $this->host->listGroups();

            if ($groups !== null) {
                foreach ($groups as $group) {
                    $values = self::read($group);
                    $choices[$values->string('id')] = \str_repeat('— ', $values->has('depth') ? $values->int('depth') : 0) . $values->string('title');
                }

                return $choices;
            }
        } catch (Throwable) {
            $choices = [];
        }

        foreach ($this->groupSetup->getRoles() as $role) {
            $groupId = $this->groupSetup->getGroupId($role);

            if ($groupId) {
                $choices[(string) $groupId] = $this->host->getGroupTitle($groupId);
            }
        }

        return $choices;
    }

    /**
     * @return array<array-key, mixed> The group's members (ids); none where the host cannot say or fails
     */
    #[LegacyName('ConfigboxApprovalRecipients::getGroupMemberIds')]
    public function getGroupMemberIds(int|string $groupId): array
    {
        try {
            return $this->host->getGroupMemberIds($groupId) ?? [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param mixed $record An account or a group as the host gives it: an object or a list of its values
     */
    protected static function read(mixed $record): Row
    {
        return new Row(\is_object($record) ? \get_object_vars($record) : (array) $record);
    }
}
