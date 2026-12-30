<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Commerce\MailAddressLists;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccountPicker;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * The settings of before as they read now (the settings API, the test automation): an e-mail list per old
 * key is the addresses of its row's accounts.
 *
 *   partner_notify_emails          the default row
 *   company_request_notify_emails  the company account requests' row
 *   agent_notify_emails            the AI agent requests' row; written, the rows for held agent orders and
 *                                  access for systems follow, as they always shared the list
 */
class LegacyAddressLists
{
    public function __construct(
        protected RecipientLists $lists,
        protected RecipientListChanges $changes,
        protected BackOfficeAccounts $accounts,
        protected BackOfficeAccountPicker $picker,
        protected MailAddressLists $addressLists
    ) {
    }

    /**
     * @return array<string, string> Old key => the row it reads and writes
     */
    #[LegacyName('ConfigboxApprovalRecipients::getLegacyKeys')]
    public function getKeys(): array
    {
        return [
            'partner_notify_emails' => RecipientLists::DEFAULT_ROW,
            'company_request_notify_emails' => ApprovalTypes::DIRECT_CUSTOMER,
            'agent_notify_emails' => ApprovalTypes::AGENT_USE,
        ];
    }

    /**
     * @param string $key One of getKeys()
     * @return string The addresses of the row's accounts, one per line
     */
    #[LegacyName('ConfigboxApprovalRecipients::getLegacyList')]
    public function get(string $key): string
    {
        $lists = $this->lists->getAll();
        $row = $this->getKeys()[$key] ?? '';
        $addresses = [];

        foreach ($lists[$row]['users'] ?? [] as $accountId) {
            $account = Row::of($this->accounts->getAccount($accountId));

            if ($account !== null) {
                $addresses[] = $account->string('email');
            }
        }

        return \implode("\n", $addresses);
    }

    /**
     * Writes a row from a list of addresses, as the old setting did: each address becomes the account with
     * that address; an address of no account is dropped (and logged) - only accounts are told.
     *
     * @param string $key One of getKeys()
     * @param string $list Addresses, separated by commas or line breaks
     * @return list<string> The addresses dropped
     */
    #[LegacyName('ConfigboxApprovalRecipients::setLegacyList')]
    public function set(string $key, string $list): array
    {
        $rows = $this->getKeys();

        if (!isset($rows[$key])) {
            return [];
        }

        $targets = [$rows[$key]];

        if ($key === 'agent_notify_emails') {
            $targets[] = ApprovalTypes::AGENT_ORDER;
            $targets[] = ApprovalTypes::MACHINE_ACCESS;
        }

        $users = [];
        $dropped = [];

        foreach ($this->addressLists->parse($list) as $email) {
            $accountId = $this->picker->findIdByEmail($email);

            if ($accountId) {
                $users[] = $accountId;
            } else {
                $dropped[] = $email;
                KLog::log('Approvals: ' . $key . ' named ' . $email . ', which belongs to no account of the site - only accounts are told, so it was left out.', 'warning');
            }
        }

        $lists = $this->lists->getAll();

        foreach ($targets as $row) {
            $lists[$row] = ['users' => $users];
        }

        $this->changes->replaceAll($lists);

        return $dropped;
    }
}
