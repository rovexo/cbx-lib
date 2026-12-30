<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;
use Rovexo\CbxCore\Sales\Commerce\MailAddressLists;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccountPicker;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * From the e-mail lists of before to accounts only (the updates 3.8.162 and 3.8.285).
 *
 * Since 3.8.285 only accounts are told about approvals: groups and addresses without an account are gone. The
 * update scripts call these methods; what the conversion did is kept for a notice in Settings > Approvals
 * until it was shown once.
 */
class AccountsOnlyConversion
{
    /** System variable: what the move to accounts only converted and dropped, until shown */
    public const NOTICE_VARIABLE = 'approval_recipients_conversion_notice';

    public function __construct(
        protected RecipientLists $lists,
        protected RecipientListChanges $changes,
        protected ListWebsiteGroups $groups,
        protected BackOfficeAccounts $accounts,
        protected BackOfficeAccountPicker $accountSearch,
        protected AccountPicker $picker,
        protected StoreDeciders $deciders,
        protected CommerceSettings $settings,
        protected SystemVariables $variables,
        protected MailAddressLists $addressLists,
        protected CustomersToStaff $customersToStaff
    ) {
    }

    /**
     * Turns the e-mail lists the settings had into the setting of 3.8.162 - addresses as they were; the move
     * to accounts (convert()) then makes accounts of them and says what it dropped. The fall-backs stay as
     * they were - company account and AI agent requests went to the sales partner list when their own was
     * empty, and so they go to the default row now.
     *
     *   partner_notify_emails          -> default (sales partner requests, company changes, and all that falls back)
     *   company_request_notify_emails  -> direct_customer, where it named anybody
     *   agent_notify_emails            -> ai_agent, agent_order and machine_access, where it named anybody
     *
     * Does nothing once the store has recipients of the new kind.
     *
     * @return array<string, array{users: array{}, emails: list<string>}> Row => what was written ([] when nothing)
     */
    #[LegacyName('ConfigboxApprovalRecipients::importLegacyLists')]
    public function importAddressLists(): array
    {
        if (\trim((string) $this->settings->get(RecipientLists::SETTING_KEY, '')) !== '') {
            return [];
        }

        $sources = [
            RecipientLists::DEFAULT_ROW => 'partner_notify_emails',
            ApprovalTypes::DIRECT_CUSTOMER => 'company_request_notify_emails',
            ApprovalTypes::AGENT_USE => 'agent_notify_emails',
            ApprovalTypes::AGENT_ORDER => 'agent_notify_emails',
            ApprovalTypes::MACHINE_ACCESS => 'agent_notify_emails',
        ];

        $stored = [];

        foreach ($sources as $row => $key) {
            $emails = $this->addressLists->parse((string) $this->settings->get($key, ''));

            if ($emails !== []) {
                $stored[$row] = ['users' => [], 'emails' => $emails];
            }
        }

        if ($stored !== []) {
            $this->settings->set(RecipientLists::SETTING_KEY, (string) \json_encode((object) $stored));
            $this->lists->forget();
        }

        return $stored;
    }

    /**
     * The move to accounts only (3.8.285): a row's e-mail addresses become the accounts with those addresses,
     * a row's website groups become their members who may decide approvals (exactly who was told before - not
     * every member: a group like Registered holds all customers). Addresses without an account (or of a
     * blocked one) are dropped and logged. Everybody listed then goes into the approvers' website group. What
     * was converted and dropped is kept for a notice in Settings > Approvals (getNotice()).
     *
     * Idempotent: a setting without groups and addresses is left as it is.
     *
     * @return array{converted: list<array<string, mixed>>, dropped: list<string>} converted: id, name, email,
     *         row, from (email | group), couldDecide; dropped: the addresses
     */
    #[LegacyName('ConfigboxApprovalRecipients::convertToAccountsOnly')]
    public function convert(): array
    {
        // Where the back office has users of its own the lists name those, and the addresses are looked up there
        $this->customersToStaff->convert();

        $stored = $this->lists->getStored();
        $converted = [];
        $dropped = [];
        $hasOld = false;

        foreach ($stored as $entry) {
            if (\is_array($entry) && (!empty($entry['emails']) || !empty($entry['groups']))) {
                $hasOld = true;
            }
        }

        if (!$hasOld) {
            return ['converted' => [], 'dropped' => []];
        }

        $lists = [];
        $seenDropped = [];
        $seenConverted = [];

        foreach ($stored as $row => $entry) {
            $entry = \is_array($entry) ? $entry : [];
            $users = $this->lists->clean($entry)['users'];

            $add = function (int|string $accountId, string $from, string $email = '') use (&$users, &$converted, &$seenConverted, $row): void {
                if (\in_array($accountId, $users, true)) {
                    return;
                }

                $users[] = $accountId;
                $account = Row::of($this->accounts->getAccount($accountId));

                if (!isset($seenConverted[(string) $accountId])) {
                    $seenConverted[(string) $accountId] = true;
                    $converted[] = [
                        'id' => $accountId,
                        'name' => ($account !== null) ? $account->raw('name') : '',
                        'email' => ($account !== null) ? $account->raw('email') : $email,
                        'row' => (string) $row,
                        'from' => $from,
                        'couldDecide' => $this->deciders->mayStaffDecide($accountId),
                    ];
                }
            };

            foreach ((array) ($entry['groups'] ?? []) as $groupId) {
                // The groups are the website's: none of the back office's own users is in one
                if ($this->accounts->areSeparate() || (!\is_int($groupId) && !\is_string($groupId))) {
                    continue;
                }

                foreach ($this->picker->getGroupMemberIds($groupId) as $memberId) {
                    if (!\is_int($memberId) && !\is_string($memberId)) {
                        continue;
                    }

                    $account = Row::of($this->accounts->getAccount($memberId));

                    if ($account !== null && !$account->bool('blocked') && $this->deciders->mayDecide($memberId)) {
                        $add(\is_numeric($memberId) ? (int) $memberId : $memberId, 'group');
                    }
                }
            }

            foreach ($this->addressLists->parse(self::addressText($entry['emails'] ?? null)) as $email) {
                $accountId = $this->accountSearch->findIdByEmail($email);
                $account = $accountId ? Row::of($this->accounts->getAccount($accountId)) : null;

                if ($account !== null && !$account->bool('blocked')) {
                    $add($accountId, 'email', $email);
                } elseif (!isset($seenDropped[\strtolower($email)])) {
                    $seenDropped[\strtolower($email)] = true;
                    $dropped[] = $email;
                }
            }

            $lists[(string) $row] = ['users' => $users];
        }

        // Written over the stored setting: replaceAll() compares with what was listed before, and the
        // accounts listed already go into the group, too (placeAll())
        $this->lists->forget();
        $this->changes->replaceAll($lists);
        $this->groups->placeAll(ListWebsiteGroups::APPROVERS_ROLE);

        foreach ($dropped as $email) {
            KLog::log('Approvals: the address ' . $email . ' was told about approvals, but belongs to no account of the site. Since 3.8.285 only accounts are told - it was dropped.', 'warning');
        }

        if ($converted !== [] || $dropped !== []) {
            $notice = $this->getNotice();
            $notice['converted'] = \array_merge($notice['converted'], $converted);
            // Each address once. What a stored notice holds that is no text (it never did) is no address
            $notice['dropped'] = \array_values(\array_unique(\array_merge(\array_filter($notice['dropped'], '\is_scalar'), $dropped)));
            $this->variables->set(self::NOTICE_VARIABLE, (string) \json_encode($notice));
        }

        return ['converted' => $converted, 'dropped' => $dropped];
    }

    /**
     * What the move to accounts only did, until it was shown once in Settings > Approvals.
     *
     * @return array{converted: array<array-key, mixed>, dropped: array<array-key, mixed>} See convert()
     */
    #[LegacyName('ConfigboxApprovalRecipients::getConversionNotice')]
    public function getNotice(): array
    {
        $decoded = \json_decode((string) $this->variables->get(self::NOTICE_VARIABLE), true);

        return [
            'converted' => (\is_array($decoded) && isset($decoded['converted'])) ? (array) $decoded['converted'] : [],
            'dropped' => (\is_array($decoded) && isset($decoded['dropped'])) ? (array) $decoded['dropped'] : [],
        ];
    }

    /**
     * The notice was shown.
     */
    #[LegacyName('ConfigboxApprovalRecipients::clearConversionNotice')]
    public function clearNotice(): void
    {
        $this->variables->set(self::NOTICE_VARIABLE, '');
    }

    /**
     * @param mixed $emails A row's addresses of before: a list or one text
     */
    protected static function addressText(mixed $emails): string
    {
        if (\is_array($emails)) {
            return \implode("\n", \array_map(static fn (mixed $one): string => \is_scalar($one) ? (string) $one : '', $emails));
        }

        return \is_scalar($emails) ? (string) $emails : '';
    }
}
