<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use Commerce2QuoteService;
use ConfigboxMailHelper;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientNotifications;

/**
 * Tells people about a quote by e-mail: the people who price it that it waits for prices, the person who asked
 * that its prices are released, or that the store declined it or sent it back for changes.
 *
 * Each person gets the mail in their language and time zone (RecipientNotifications::notify()). A store
 * changes a mail before it goes out, or stops it, with an observer of onConfigboxCommerceBeforeQuoteMail.
 *
 * What went to the mailer in this request is kept here (getDispatched(), forget()) - the test automation of every
 * platform reads it, through the old name's ConfigboxQuotePricing::$dispatched.
 *
 * @see docs/technical/com_configbox_quote_pricing.md
 * @see docs/technical/com_configbox_emails.md
 */
class QuotePricingNotifications
{
    /** @var list<array<string, mixed>> One entry per address a mail went to: to, cc, subject, body, html, text, sent, kind */
    protected array $dispatched = [];

    public function __construct(
        protected QuotePricingDetails $details,
        protected QuotePricingRecipients $recipients,
        protected QuotePricingMails $mails,
        protected RecipientNotifications $notifications
    ) {
    }

    /**
     * @return list<array<string, mixed>> What went to the mailer in this request, in the order it went: to, cc,
     *         subject, body, html, text, sent (whether the mailer took it), kind
     */
    public function getDispatched(): array
    {
        return $this->dispatched;
    }

    /**
     * Forgets what went out in this request.
     */
    public function forget(): void
    {
        $this->dispatched = [];
    }

    /**
     * One e-mail to each person who prices a quote that now waits for prices. Quotes priced
     * automatically are nobody's business here.
     *
     * @return int How many went out
     */
    #[LegacyName('ConfigboxQuotePricing::notifyRequested')]
    public function notifyRequested(int $quoteId): int
    {
        $quote = $this->details->getQuoteRow($quoteId);
        $row = Row::of($quote);

        if ($quote === null || $row === null || $row->raw('pricing_mode') !== 'on_request' || $row->raw('status') !== 'requested') {
            return 0;
        }

        $recipients = $this->recipients->getPricers($quote);

        if (!$recipients) {
            KLog::log('Quote ' . $row->string('quote_number') . ' waits for prices, but nobody is named to price it (Settings > Quotes > Who prices requested quotes).', 'warning');

            return 0;
        }

        return $this->tell($recipients, fn (object $recipient): array => $this->mails->composeRequest($quoteId, $recipient));
    }

    /**
     * Tells the person who asked for a quote that the store declined it or sent it back for changes -
     * with the store's message and a button to the quote. In their language and time zone.
     *
     * @return bool Whether it went out
     */
    #[LegacyName('ConfigboxQuotePricing::notifyBuyerOfDecline')]
    public function notifyBuyerOfDecline(int $quoteId): bool
    {
        $quote = $this->details->getQuoteRow($quoteId);

        if ($quote === null || !\in_array((new Row(\get_object_vars($quote)))->raw('status'), [Commerce2QuoteService::DECLINE_FINAL, Commerce2QuoteService::DECLINE_RETURN], true)) {
            return false;
        }

        $recipient = $this->recipients->getBuyer($quote);

        if ($recipient === null) {
            return false;
        }

        return $this->tell([$recipient], fn (object $recipient): array => $this->mails->composeDecline($quote)) > 0;
    }

    /**
     * Tells the person who asked for a quote that its prices are released - the total, how long the
     * offer stands and a button to the quote. In their language and time zone. For a sales partner's
     * quote that is the partner's person who asked (the partner is the buyer of the store's prices).
     *
     * Called once per release, by Commerce2QuoteService::release() - which every surface goes through
     * (pricing page, Approvals page, back office, REST, MCP). Saving prices without releasing them tells
     * nobody.
     *
     * @return bool Whether it went out
     */
    #[LegacyName('ConfigboxQuotePricing::notifyBuyerOfRelease')]
    public function notifyBuyerOfRelease(int $quoteId): bool
    {
        $quote = $this->details->getQuoteRow($quoteId);

        if ($quote === null || empty((new Row(\get_object_vars($quote)))->raw('released_at'))) {
            return false;
        }

        $recipient = $this->recipients->getBuyer($quote);

        if ($recipient === null) {
            return false;
        }

        return $this->tell([$recipient], fn (object $recipient): array => $this->mails->composeRelease($quote)) > 0;
    }

    /**
     * One mail per person, composed for them: in their language and time zone.
     *
     * @param list<object> $recipients
     * @param callable(object): array<string, mixed> $compose The mail for one person, as QuotePricingMails composes it
     * @return int How many went out
     */
    protected function tell(array $recipients, callable $compose): int
    {
        return $this->notifications->notify(ApprovalTypes::PRICE_RELEASE, function ($recipient) use ($compose): bool {
            if (!\is_object($recipient)) {
                return false;
            }

            return $this->send((new Row(\get_object_vars($recipient)))->string('email'), $compose($recipient));
        }, $recipients);
    }

    /**
     * @param array<string, mixed> $mail As QuotePricingMails composes it
     * @return bool Whether it went out to everybody it was meant for
     */
    protected function send(string $to, array $mail): bool
    {
        // A store changes the recipients, the subject or the text, attaches a file - or sends nothing (send = false)
        $mail = ConfigboxMailHelper::askStore('onConfigboxCommerceBeforeQuoteMail', $mail + ['to' => [$to]]);

        if (!$mail) {
            return false;
        }

        $dispatched = $this->dispatched;
        $sent = (bool) ConfigboxMailHelper::sendToAll($mail, $dispatched);
        $this->dispatched = \array_values($dispatched);

        return $sent;
    }
}
