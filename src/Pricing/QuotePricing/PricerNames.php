<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientAccounts;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * What the people who worked on a quote's prices are called: who released it, who set a line's price, who
 * declined it, who wrote the internal note.
 *
 * A name is asked of the platform once per request (forget() drops what was read).
 */
class PricerNames
{
    /** @var array<int, string> Platform user id => name */
    protected array $names = [];

    public function __construct(protected RecipientAccounts $recipientAccounts, protected BackOfficeAccounts $backOfficeAccounts)
    {
    }

    /**
     * @return string The name of a platform account (a customer on Magento), '' for none, '#<id>' for one that is gone
     */
    #[LegacyName('ConfigboxQuotePricing::getUserName')]
    public function getAccountName(int $platformUserId): string
    {
        if (!$platformUserId) {
            return '';
        }

        if (!isset($this->names[$platformUserId])) {
            $account = $this->recipientAccounts->get($platformUserId);
            $this->names[$platformUserId] = \is_object($account) ? (new Row(\get_object_vars($account)))->string('name') : '#' . $platformUserId;
        }

        return $this->names[$platformUserId];
    }

    /**
     * Who released the prices of a quote: an account of the website, or - where the release was made in a back
     * office with users of its own (Magento) - that admin user.
     *
     * @param object $quote A #__cbx_quote row, or a row of the quote list
     * @return string '' while nobody did
     */
    #[LegacyName('ConfigboxQuotePricing::getReleaserName')]
    public function getReleaserName(object $quote): string
    {
        $row = new Row(\get_object_vars($quote));

        return $this->getNameOf($row->int('released_by_user_id'), !empty($row->raw('released_in_back_office')));
    }

    /**
     * Who declined a quote request or sent it back, looked up as getReleaserName() does.
     *
     * @param object $quote A #__cbx_quote or #__cbx_quote_revision row
     * @return string '' while nobody did
     */
    #[LegacyName('ConfigboxQuotePricing::getDeclinerName')]
    public function getDeclinerName(object $quote): string
    {
        $row = new Row(\get_object_vars($quote));

        return $this->getNameOf($row->int('declined_by_user_id'), !empty($row->raw('declined_in_back_office')));
    }

    /**
     * Who set the store's own price of a line, looked up as getReleaserName() does.
     *
     * @param object $line A #__cbx_quote_line or #__cbx_order_line row
     * @return string '' while nobody did
     */
    public function getLinePricerName(object $line): string
    {
        return $this->getLinePricerNameOf(new Row(\get_object_vars($line)));
    }

    /**
     * @param Row $line As getLinePricerName()
     */
    public function getLinePricerNameOf(Row $line): string
    {
        return $this->getNameOf($line->int('approver_price_by_user_id'), !empty($line->raw('approver_price_in_back_office')));
    }

    /**
     * Who wrote the internal note of a quote, looked up as getReleaserName() does.
     *
     * @param object $quote A #__cbx_quote row
     * @return string '' while nobody did
     */
    public function getNoteWriterName(object $quote): string
    {
        $row = new Row(\get_object_vars($quote));

        return $this->getNameOf($row->int('internal_note_updated_by_user_id'), !empty($row->raw('internal_note_in_back_office')));
    }

    protected function getNameOf(int $userId, bool $inBackOffice): string
    {
        if ($userId === 0) {
            return '';
        }

        if ($inBackOffice) {
            $account = $this->backOfficeAccounts->getAccount($userId);
            $account = \is_object($account) ? new Row(\get_object_vars($account)) : null;

            return ($account !== null && $account->has('name')) ? $account->string('name') : '#' . $userId;
        }

        return $this->getAccountName($userId);
    }

    /**
     * Forgets the names this request read.
     */
    public function forget(): void
    {
        $this->names = [];
    }
}
