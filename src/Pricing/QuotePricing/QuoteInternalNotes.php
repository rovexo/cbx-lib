<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Approvals\ActingAccount;
use Rovexo\CbxCore\Sales\Approvals\AnsweringBackOfficeUser;

/**
 * The internal note of a quote - for the store's people only.
 *
 * It is on the back-office quote and on the pricing page (QuotePricingDetails::getDetail()), never in
 * Commerce2QuoteService::projectQuote() - which every customer- and partner-facing surface reads - nor on an
 * order, a PDF, a mail to the buyer or a webhook.
 */
class QuoteInternalNotes
{
    public function __construct(
        protected QuotePricingDetails $details,
        protected Database $database,
        protected ActingAccount $acting,
        protected AnsweringBackOfficeUser $answering
    ) {
    }

    /**
     * Keeps the internal note of a quote, with who wrote it and when.
     *
     * @param string $note '' removes it
     * @param int $byUserId 0: the person deciding in this request
     * @return bool Whether it changed
     */
    #[LegacyName('ConfigboxQuotePricing::setInternalNote')]
    public function set(int $quoteId, string $note, int $byUserId = 0): bool
    {
        $quote = $this->details->getQuoteRow($quoteId);
        $note = \trim($note);

        if ($quote === null || !\property_exists($quote, 'internal_note') || (new Row(\get_object_vars($quote)))->string('internal_note') === $note) {
            return false;
        }

        if (!$byUserId) {
            $byUserId = (int) $this->acting->getId();
        }

        $backOfficeUserId = $this->answering->getId($byUserId);

        // updateObject() skips NULLs - written by hand so that removing it really removes it.
        $this->database->run('UPDATE `#__cbx_quote` SET `internal_note` = :note, `internal_note_updated_at` = :now, `internal_note_updated_by_user_id` = :by, `internal_note_in_back_office` = :inBackOffice WHERE `id` = :id', [
            'note' => ($note !== '') ? $note : null,
            'now' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
            'by' => ($backOfficeUserId ?: $byUserId) ?: null,
            'inBackOffice' => ($backOfficeUserId !== 0) ? 1 : 0,
            'id' => $quoteId,
        ]);

        return true;
    }
}
