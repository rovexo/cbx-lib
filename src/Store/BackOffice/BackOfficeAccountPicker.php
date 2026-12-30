<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Sales\Approvals\Recipients\AccountPicker;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientAccounts;

/**
 * What the pickers of a back-office account find (adminpicker, task staffaccounts), and the account behind an
 * e-mail address.
 *
 * Where the back office's users are the website's accounts (Joomla, WordPress), every account of the website
 * can be found. Where the back office has users of its own (Magento), only the admin users whose role opens
 * ConfigBox are offered, and a customer is never found.
 *
 * A store replaces this class with `CbxCustom\Store\BackOffice\BackOfficeAccountPicker`.
 */
class BackOfficeAccountPicker
{
    public const SEARCH_LINK = 'index.php?option=com_configbox&controller=adminpicker&task=staffaccounts&output_mode=view_only';

    public function __construct(
        protected BackOfficeAccounts $accounts,
        protected BackOfficeUsers $backOffice,
        protected Urls $urls,
        protected AccountPicker $websiteAccountPicker,
        protected RecipientAccounts $websiteAccounts
    ) {
    }

    /**
     * @param int $limit The most to give
     * @return list<array<string, mixed>> Each with value (the id) and text ("Name (e-mail)"); a website's account
     *                                    also with name, email, groups and note, for the pickers that show them apart
     */
    #[LegacyName('ConfigboxBackOfficeAccounts::searchAccounts')]
    public function search(string $term, int $limit = 30): array
    {
        if (!$this->accounts->areSeparate()) {
            return $this->searchWebsiteAccounts($term, $limit);
        }

        $term = trim($term);
        $out = [];

        foreach ($this->backOffice->getBackOfficeUsers() as $user) {
            $words = self::text($user->name ?? null) . ' ' . self::text($user->username ?? null) . ' ' . self::text($user->email ?? null);

            if ($term === '' || mb_stripos($words, $term) !== false) {
                $out[] = ['value' => self::text($user->id ?? null), 'text' => $this->getLabel($user)];
            }
        }

        return \array_slice($out, 0, $limit);
    }

    /**
     * @return int The account with that address, 0 for none
     */
    #[LegacyName('ConfigboxBackOfficeAccounts::findAccountIdByEmail')]
    public function findIdByEmail(string $email): int
    {
        if (!$this->accounts->areSeparate()) {
            return $this->findWebsiteAccountId($email);
        }

        $email = trim($email);

        if ($email === '') {
            return 0;
        }

        foreach ($this->backOffice->getBackOfficeUsers() as $user) {
            if (strcasecmp(self::text($user->email ?? null), $email) === 0) {
                return (int) self::text($user->id ?? null);
            }
        }

        return 0;
    }

    /**
     * @return string The address the pickers search at
     */
    #[LegacyName('ConfigboxBackOfficeAccounts::getSearchUrl')]
    public function getSearchUrl(): string
    {
        return $this->urls->getRoute(self::SEARCH_LINK, false);
    }

    /**
     * @return string Who can be picked, where that is not every account of the website; '' elsewhere
     */
    #[LegacyName('ConfigboxBackOfficeAccounts::getOfferedNote')]
    public function getOfferedNote(): string
    {
        return $this->accounts->areSeparate()
            ? (string) KText::_('ACCOUNT_PICK_STAFF_ONLY', 'Only administration users whose role opens ConfigBox can be picked, not customers.')
            : '';
    }

    /**
     * @return list<array<string, mixed>> The website's accounts that match
     */
    protected function searchWebsiteAccounts(string $term, int $limit): array
    {
        $found = [];

        foreach ($this->websiteAccountPicker->search($term, $limit) as $one) {
            if (\is_array($one)) {
                $found[] = LegacyPlatform::toRecord($one);
            }
        }

        return $found;
    }

    protected function findWebsiteAccountId(string $email): int
    {
        return (int) $this->websiteAccounts->findIdByEmail($email);
    }

    /**
     * @return string "Name (e-mail)", the e-mail address alone for an account without a name
     */
    protected function getLabel(object $account): string
    {
        return $this->websiteAccountPicker->getLabel($account);
    }

    /**
     * @return string A text or a number as text; '' for everything else
     */
    protected static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
