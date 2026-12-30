<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientAccounts;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * The name of who decided: a back-office user's for a decision made in the back office, a website account's
 * otherwise, a party's for a decision inside a customer's company.
 */
class DeciderNames
{
    public function __construct(
        protected BackOfficeAccounts $backOffice,
        protected RecipientAccounts $accounts,
        protected StoreQuotes $quotes
    ) {
    }

    /**
     * @param mixed $inBackOffice The record's marker of where it was decided. Decisions from before 3.8.710
     *                            carry none (NULL) and are looked up as website accounts
     * @return string '' for nobody and for an id nobody has
     */
    #[LegacyName('ConfigboxApprovals::getDeciderName')]
    public function getName(int|string $accountId, mixed $inBackOffice): string
    {
        if (!(int) $accountId) {
            return '';
        }

        return !empty($inBackOffice) ? $this->backOffice->getFullName($accountId) : $this->getAccountName($accountId);
    }

    /**
     * @return string The website account's name; '' for none
     */
    #[LegacyName('ConfigboxApprovals::getUserName')]
    public function getAccountName(int|string $accountId): string
    {
        if (!$accountId) {
            return '';
        }

        $account = $this->accounts->get($accountId);

        return ($account !== null) ? (new Row(\get_object_vars($account)))->string('name') : '';
    }

    /**
     * @return string The party's name as quotes show it; '' for none
     */
    public function getPartyName(int $partyId): string
    {
        return $this->quotes->getPartyName($partyId);
    }
}
