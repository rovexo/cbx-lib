<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use Commerce2QuoteService;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientRecords;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;
use Rovexo\CbxCore\Store\TimeZones\CustomerZones;
use stdClass;

/**
 * Who is told about a quote: the people who price it while it waits for prices, and the person who asked for it
 * once the store released, declined or returned it.
 *
 * WHO PRICES - the setting "Who prices requested quotes" (QuotePricerSettings):
 *   manager   the quote's sales partner's regional sales manager, when they have an account that may price and
 *             the store lets its managers release prices; else, and for quotes without a partner, the chosen accounts
 *   accounts  the chosen accounts, always
 *
 * A recipient is the record RecipientNotifications::notify() takes: email, name, platformUserId, canDecide,
 * language, zone - and backOffice for an admin user of a back office with accounts of its own (Magento).
 *
 * @see docs/technical/com_configbox_quote_pricing.md
 */
class QuotePricingRecipients
{
    public function __construct(
        protected QuotePricerSettings $settings,
        protected QuotePricingPermissions $permissions,
        protected Database $database,
        protected RecipientRecords $recipientRecords,
        protected BackOfficeAccounts $backOfficeAccounts,
        protected CustomerZones $customerZones,
    ) {
    }

    /**
     * The people told about a quote that waits for prices.
     *
     * @param object|null $quote A #__cbx_quote row; null: the store's (the chosen accounts)
     * @return list<object> Recipients, canDecide = may price; each address once
     */
    #[LegacyName('ConfigboxQuotePricing::getRecipients')]
    public function getPricers(?object $quote): array
    {
        $ids = [];

        if ($quote !== null && $this->settings->getMode() === QuotePricerSettings::MODE_MANAGER) {
            $managerUserId = $this->getManagerUserId($quote);

            if ($managerUserId) {
                // A regional sales manager is a back-office account: on Magento an admin user, never a customer.
                if ($this->backOfficeAccounts->areSeparate()) {
                    $manager = $this->permissions->backOfficeUserMayPrice($managerUserId) ? $this->getBackOfficeRecipient($managerUserId) : null;

                    if ($manager !== null) {
                        return [$manager];
                    }
                } elseif ($this->permissions->mayPrice($managerUserId)) {
                    $ids[] = $managerUserId;
                }
            }
        }

        if (!$ids) {
            $ids = $this->settings->getAccountIds();
        }

        $out = [];

        foreach ($ids as $id) {
            $recipient = $this->backOfficeAccounts->areSeparate() ? $this->getBackOfficeRecipient($id) : $this->recipientRecords->ofAccountId($id);

            if ($recipient instanceof stdClass) {
                $recipient->canDecide = $this->permissions->mayStaffPrice($id);
                $out[\strtolower($this->emailOf($recipient))] = $recipient;
            }
        }

        return \array_values($out);
    }

    /**
     * @param object $quote A #__cbx_quote row
     * @return int The platform account of the quote's sales partner's regional sales manager, 0 for none
     */
    #[LegacyName('ConfigboxQuotePricing::getManagerUserIdOfQuote')]
    public function getManagerUserId(object $quote): int
    {
        $partnerId = (new Row(\get_object_vars($quote)))->int('sales_partner_id');

        if (!$partnerId) {
            return 0;
        }

        return (int) $this->database->getValue('SELECT m.`platform_user_id` FROM `#__cbx_company` AS sp
				JOIN `#__cbx_regional_sales_manager` AS m ON m.`id` = sp.`regional_sales_manager_id`
				WHERE sp.`id` = :id', ['id' => $partnerId]);
    }

    /**
     * The person who asked for the quote, as a recipient (their account's language and time zone when
     * the address is their account's). For a sales partner's quote that is the partner's person who asked.
     *
     * @param object $quote A #__cbx_quote row
     * @return object|null null when they have no e-mail address (logged)
     */
    public function getBuyer(object $quote): ?object
    {
        $row = new Row(\get_object_vars($quote));
        $party = Commerce2QuoteService::projectParty($row->int('author_party_id'));
        $email = (\is_array($party) && !empty($party['email']) && \is_scalar($party['email'])) ? (string) $party['email'] : '';

        if ($email === '') {
            KLog::log('Quote ' . $row->string('quote_number') . ' is ' . $row->string('status') . ', but whoever asked for it has no e-mail address - nobody was told.', 'warning');

            return null;
        }

        $userId = (int) $this->database->getValue('SELECT `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id', ['id' => $row->int('author_party_id')]);

        $recipient = $userId ? $this->recipientRecords->ofAccountId($userId) : null;

        if ($recipient === null || \strcasecmp($this->emailOf($recipient), $email) !== 0) {
            $recipient = $this->recipientRecords->ofAddress($email);
        }

        return $recipient;
    }

    /**
     * An admin user as a recipient of the pricing mails (the shape of RecipientRecords).
     *
     * @return object|null null for an unknown or blocked admin user
     */
    protected function getBackOfficeRecipient(int $backOfficeUserId): ?object
    {
        $account = $this->backOfficeAccounts->getAccount($backOfficeUserId);
        $row = \is_object($account) ? new Row(\get_object_vars($account)) : null;

        if ($row === null || !empty($row->raw('blocked')) || $row->string('email') === '') {
            return null;
        }

        $recipient = new stdClass();
        $recipient->email = $row->string('email');
        $recipient->name = $row->string('name');
        $recipient->platformUserId = $row->int('id');
        $recipient->canDecide = true;
        $recipient->language = $row->string('language');
        $recipient->zone = $this->customerZones->getNameForEmail($row->string('email'));
        $recipient->backOffice = true;

        return $recipient;
    }

    /**
     * @return string The address of a recipient
     */
    protected function emailOf(object $recipient): string
    {
        return (new Row(\get_object_vars($recipient)))->string('email');
    }
}
