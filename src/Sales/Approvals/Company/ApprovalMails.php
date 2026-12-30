<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Company;

use Commerce2QuoteService;
use ConfigboxCommerce2OrderMail;
use ConfigboxMachineAccess;
use KenedoTimeHelper;
use KLink;
use KText;
use Rovexo\CbxCore\Customer\BuyingCompanies\MemberRoles;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Sales\Commerce\CommerceMailer;
use Rovexo\CbxCore\Store\TimeZones\CustomerZones;

/**
 * The mails about an order that waits for an approval above somebody's mandate: the people who can decide are
 * told that it waits, and whoever asked is told what was decided.
 *
 * A mail is written as plain text and sent in the store's e-mail frame, with one button for its main action.
 * A store changes the recipients, the subject or the text, attaches a file or stops the mail with an observer
 * of onConfigboxCommerceBeforeMail, which gets the mail with the type `approval`.
 *
 * What went to the mailer in this request is kept here (getDispatched(), forget()) - the test automation of
 * every platform reads it, through the old name's ConfigboxCommerce2Mandate::$dispatched.
 *
 * @see docs/technical/com_configbox_emails.md
 */
class ApprovalMails
{
    /** What the observers know these mails as ($mail['type']) */
    public const MAIL_TYPE = 'approval';

    /** The event a store's observer changes or stops a mail with */
    public const EVENT = CommerceMailer::EVENT;

    /** @var list<array<string, mixed>> One entry per address a mail went to: to, cc, subject, body, html, text, sent, kind */
    protected array $dispatched = [];

    /** How many entries of $dispatched were handed out by takeNew() */
    protected int $taken = 0;

    public function __construct(
        protected Memberships $memberships,
        protected MemberRoles $roles,
        protected ApprovalRequesters $requesters,
        protected Urls $urls,
        protected CommerceMailer $mailer,
        protected CustomerZones $customerZones
    ) {
    }

    /**
     * Tells the people who can decide that a quote waits for them.
     *
     * In a buying company: its approvers and administrators who are not suspended, without the requester. For
     * a sales partner's system: the partner's people. Where there is nobody else to ask (no company, or the
     * requester is its only approver): the person themselves.
     *
     * Each address gets its own mail, with the time of the request in that reader's time zone.
     *
     * @param object $quote The `#__cbx_quote` row, with the request on it
     * @param string $reason Why it waits - the sentence of Customer\Mandates\MandateExcess
     * @return list<string> The addresses told
     */
    public function tellApprovers(object $quote, string $reason): array
    {
        $values = new Row(\get_object_vars($quote));
        $requesterId = $values->int('approval_requested_by_party_id');
        $requester = $this->getParty($requesterId);
        $companyPartyId = $this->memberships->getCompanyPartyId($requesterId);
        $addresses = [];

        if ($companyPartyId !== null) {
            foreach (Row::listOf($this->memberships->getMembers($companyPartyId)) as $member) {
                $address = \trim($member->string('email'));

                if ($this->roles->approves($member->raw('role')) && empty($member->raw('suspended_at')) && $member->int('from_party_id') !== $requesterId && $address !== '') {
                    $addresses[] = $address;
                }
            }
        } else {
            // A sales partner's system cannot sign in to approve: its partner's people decide
            foreach ($this->getDeciderPartyIds($requesterId) as $deciderId) {
                $address = self::toText($this->getParty($deciderId)['email'] ?? null);

                if ($address !== '' && $address !== '0') {
                    $addresses[] = $address;
                }
            }
        }

        $requesterAddress = self::toText($requester['email'] ?? null);

        // Nobody else to ask (no company, or the requester is its only approver): the person themselves
        if ($addresses === [] && $requesterAddress !== '' && $requesterAddress !== '0') {
            $addresses[] = $requesterAddress;
        }

        $addresses = \array_values(\array_unique($addresses));
        $number = $values->string('quote_number');
        $url = $this->toAbsoluteUrl('index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id=' . $values->int('id'));
        $subject = \sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_SUBJECT', 'Approval needed: quote %s'), $number);

        foreach ($addresses as $address) {
            // The amount as the quote shows it ("€ 7,560.00"), and the time in each approver's own zone (not the
            // requester's), with the zone named
            $body = \sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_INTRO_TOTAL', 'An order is waiting for your approval: quote %1$s over %2$s net.'), $number, $this->formatTotal($quote)) . "\n"
                . $reason . "\n\n"
                . KText::_('COMMERCE2_APPROVAL_MAIL_REQUESTED_BY', 'Requested by') . ': ' . (($requester !== null) ? self::toText($requester['name'] ?? null) : '—') . "\n"
                . (!empty($values->raw('approval_requested_at')) ? KText::_('COMMERCE2_APPROVAL_MAIL_REQUESTED_AT', 'Requested on') . ': ' . $this->formatTimeFor($values->string('approval_requested_at'), $address) . "\n" : '')
                . (!empty($values->raw('approval_note')) ? KText::_('COMMERCE2_APPROVAL_MAIL_NOTE', 'Note') . ': ' . $values->string('approval_note') . "\n" : '')
                . "\n" . KText::_('COMMERCE2_APPROVAL_MAIL_LINK', 'Look at it, then approve or decline it here') . ":\n" . $url . "\n";

            $this->send($address, $subject, $body, $url, KText::_('MAIL_BUTTON_DECIDE', 'Approve or decline'));
        }

        return $addresses;
    }

    /**
     * Tells whoever asked for the approval what was decided - unless they decided it themselves.
     *
     * Approved and ordered: where the order's own mail goes to them, that mail says who approved and what they
     * wrote, and none is sent here. Approved for somebody who pays first: there is no order yet, the mail
     * leads into the quote's checkout. Declined: the mail leads to the quote.
     *
     * @param object $quote The `#__cbx_quote` row as it was when it waited
     * @param string $note What the decider wrote
     * @param int $orderId The order the approval made; 0 for none
     */
    public function tellRequester(object $quote, bool $approved, int $deciderPartyId, string $note, int $orderId): void
    {
        $requesterId = $this->requesters->getOf($quote);

        if ($requesterId === $deciderPartyId) {
            return;
        }

        $address = self::toText($this->getParty($requesterId)['email'] ?? null);

        if ($address === '' || $address === '0') {
            return;
        }

        // Approved and ordered: the order's own e-mail tells them, naming the approver and the note - not two mails
        if ($approved && $orderId !== 0 && $this->orderMailTakesOver($orderId, $requesterId, $note)) {
            return;
        }

        $values = new Row(\get_object_vars($quote));
        $number = $values->string('quote_number');
        $decider = $this->getParty($deciderPartyId);
        $deciderName = ($decider !== null) ? self::toText($decider['name'] ?? null) : '—';

        // Approved for somebody who pays first: no order yet - the link leads into the quote's checkout
        $toCheckout = ($approved && $orderId === 0);

        if ($toCheckout) {
            $subject = \sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_CHECKOUT_SUBJECT', 'Approved: check out quote %s'), $number);
            $text = \sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_CHECKOUT', '%s approved quote %s. Check it out and pay to place the order.'), $deciderName, $number);
        } elseif ($approved) {
            $subject = \sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_APPROVED_SUBJECT', 'Approved: quote %s is ordered'), $number);
            $text = \sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_APPROVED', '%s approved quote %s. It is an order now.'), $deciderName, $number);
        } else {
            $subject = \sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_DECLINED_SUBJECT', 'Declined: quote %s'), $number);
            $text = \sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_DECLINED', '%s declined quote %s. Nothing was ordered.'), $deciderName, $number);
        }

        if ($orderId !== 0) {
            $link = 'index.php?option=com_configbox&controller=commerce2order&task=showOrder&order_id=' . $orderId;
        } elseif ($toCheckout) {
            $link = $this->getCheckoutLink($values->int('id'));
        } else {
            $link = 'index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id=' . $values->int('id');
        }

        $body = $text
            . "\n"
            . ((\trim($note) !== '') ? "\n" . \trim($note) . "\n" : '')
            . "\n" . $this->toAbsoluteUrl($link) . "\n";

        if ($orderId !== 0) {
            $label = KText::_('MAIL_BUTTON_VIEW_ORDER', 'View your order');
        } else {
            $label = $toCheckout ? KText::_('MAIL_BUTTON_CHECKOUT', 'Check out') : KText::_('MAIL_BUTTON_VIEW_QUOTE', 'View the quote');
        }

        $this->send($address, $subject, $body, $this->toAbsoluteUrl($link), $label);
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
     * What went to the mailer since this was asked last - each entry is handed out once. The old name adds it
     * to its public record after each of its calls.
     *
     * @return list<array<string, mixed>>
     */
    #[LegacyName('ConfigboxCommerce2Mandate::keepDispatched')]
    public function takeNew(): array
    {
        $new = \array_slice($this->dispatched, $this->taken);
        $this->taken = \count($this->dispatched);

        return $new;
    }

    /**
     * Forgets what went out in this request.
     */
    public function forget(): void
    {
        $this->dispatched = [];
        $this->taken = 0;
    }

    /**
     * Sends one mail from the store's sender address, in the store's e-mail frame: through the mailer of
     * Commerce, like every other plain-text mail. What went out is kept here, apart from the mailer's own record.
     *
     * @param string $body The mail as plain text
     * @param string $buttonUrl The address of the mail's main action: a button with the address below it
     * @return bool Whether the mailer took it; false also when an observer stopped it
     */
    protected function send(string $to, string $subject, string $body, string $buttonUrl, string $buttonLabel): bool
    {
        $result = $this->mailer->sendApart(self::MAIL_TYPE, $to, $subject, $body, [], [$buttonUrl, $buttonLabel]);

        foreach ($result['entries'] as $entry) {
            $this->dispatched[] = $entry;
        }

        return $result['sent'];
    }

    /**
     * A storefront link as a mail can carry it: with the site's address in front.
     *
     * @param string $link The page's link before routing
     */
    protected function toAbsoluteUrl(string $link): string
    {
        $routed = $this->getShareableRoute($link);

        if (\preg_match('#^https?://#i', $routed) === 1) {
            return $routed;
        }

        $base = \rtrim($this->urls->getUrlBase(), '/');
        $host = (string) \preg_replace('#^(https?://[^/]+).*$#i', '$1', $base);

        return (\str_starts_with($routed, '/') ? $host : $base . '/') . $routed;
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return array<array-key, mixed>|null A party as a quote names it: partyId, kind, name, email (the
     *                                      account's for somebody with a login), phone, taxId; null for a
     *                                      party that is not there
     */
    protected function getParty(int $partyId): ?array
    {
        $party = Commerce2QuoteService::projectParty($partyId);

        return \is_array($party) ? $party : null;
    }

    /**
     * @return list<int> The people of the sales partner whose system the requester is; empty when the
     *                   requester is no such system
     */
    protected function getDeciderPartyIds(int $requesterPartyId): array
    {
        $ids = ConfigboxMachineAccess::getDeciderPartyIds($requesterPartyId);

        return \is_array($ids) ? \array_values(\array_map('intval', $ids)) : [];
    }

    /**
     * @return string The quote's net total as the quote shows it, in the quote's currency
     */
    protected function formatTotal(object $quote): string
    {
        return (string) cbdocprice((new Row(\get_object_vars($quote)))->float('total_net'), $quote);
    }

    /**
     * @param string $time UTC, as stored
     * @return string The time in the time zone of the address's reader, with the zone named
     */
    protected function formatTimeFor(string $time, string $address): string
    {
        return (string) KenedoTimeHelper::getFormattedIn($time, '', $this->customerZones->getNameForEmail($address), true);
    }

    /**
     * Asks the order's own mail whether it tells the person about the approval. Where it does, it carries who
     * approved and their note.
     */
    protected function orderMailTakesOver(int $orderId, int $partyId, string $note): bool
    {
        return (bool) ConfigboxCommerce2OrderMail::takeOver($orderId, $partyId, 'approval', $note);
    }

    /**
     * @return string The link of the quote's checkout, before routing
     */
    protected function getCheckoutLink(int $quoteId): string
    {
        return (string) Commerce2QuoteService::checkoutLink($quoteId);
    }

    /**
     * @param string $link The page's link before routing
     * @return string The page's address as somebody who is not signed in to the back office can open it
     */
    protected function getShareableRoute(string $link): string
    {
        return (string) KLink::getShareableRoute($link);
    }
}
