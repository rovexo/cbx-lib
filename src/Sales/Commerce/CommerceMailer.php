<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce;

use ConfigboxMailHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Mailer;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * Sends the plain-text mails of Commerce: about sales partners and their requests, changes of company details,
 * AI agents, account security, customer webhooks and (through sendApart()) orders that wait for an approval.
 *
 * A mail is written as plain text and sent in the store's e-mail frame (logo, the store's address and company
 * details). The text is escaped, web addresses become links. A store changes the recipients, the subject or the
 * text, attaches a file or stops the mail with an observer of onConfigboxCommerceBeforeMail, which gets the mail
 * with its type.
 *
 * What went to the mailer in this request is kept here (getDispatched(), forget()) - the test automation of
 * every platform reads it, through the old name's ConfigboxCommerce2PartnerMail::$dispatched.
 *
 * @see docs/technical/com_configbox_emails.md
 */
class CommerceMailer
{
    /** The event a store's observer changes or stops a mail with */
    public const EVENT = 'onConfigboxCommerceBeforeMail';

    /** @var list<array<string, mixed>> One entry per address a mail went to: to, cc, subject, body, html, text, sent, kind */
    protected array $dispatched = [];

    /** How many entries of $dispatched were handed out by takeNew() */
    protected int $taken = 0;

    public function __construct(protected StoreRecords $stores, protected Mailer $mailer)
    {
    }

    /**
     * Sends one mail from the store's sender address.
     *
     * @param string $type What the observers know these mails as ($mail['type']): partner, ai_agent ...
     * @param string $body The mail as plain text
     * @param list<string> $cc Addresses that get a copy
     * @param array<int, mixed> $button The mail's main action: address, label and optionally a line below - a
     *                                  button with the address below it; empty: the text as it is
     * @return bool Whether the mailer took it for every recipient; false also when an observer stopped it
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::send')]
    public function send(string $type, string $to, string $subject, string $body, array $cc = [], array $button = []): bool
    {
        $result = $this->sendApart($type, $to, $subject, $body, $cc, $button);

        foreach ($result['entries'] as $entry) {
            $this->dispatched[] = $entry;
        }

        return $result['sent'];
    }

    /**
     * Sends one mail like send() and hands the record of it to the caller, without keeping it here: for a sender
     * with a record of its own (the mails about approvals, which the test automation reads apart from these).
     *
     * @param list<string> $cc
     * @param array<int, mixed> $button
     * @return array{sent: bool, entries: list<array<string, mixed>>} Whether the mailer took it for every
     *         recipient (false also when an observer stopped it), and one entry per address it went to
     */
    public function sendApart(string $type, string $to, string $subject, string $body, array $cc = [], array $button = []): array
    {
        $html = $this->frame($body, $button);

        // A store changes the recipients, the subject or the text, attaches a file - or sends nothing (send = false)
        $mail = ConfigboxMailHelper::askStore(self::EVENT, ['type' => $type, 'kind' => '', 'to' => [$to], 'cc' => $cc, 'subject' => $subject, 'html' => $html, 'text' => $body]);

        if (!\is_array($mail) || $mail === []) {
            return ['sent' => false, 'entries' => []];
        }

        $entries = [];
        $sent = (bool) ConfigboxMailHelper::sendToAll($mail, $entries);

        return ['sent' => $sent, 'entries' => self::toEntries($entries)];
    }

    /**
     * @return list<array<string, mixed>> What the mail helper recorded, entry by entry
     */
    protected static function toEntries(mixed $recorded): array
    {
        $entries = [];

        foreach (\is_array($recorded) ? $recorded : [] as $entry) {
            if (!\is_array($entry)) {
                continue;
            }

            $named = [];

            foreach ($entry as $key => $value) {
                $named[(string) $key] = $value;
            }

            $entries[] = $named;
        }

        return $entries;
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
    #[LegacyName('ConfigboxCommerce2PartnerMail::keepDispatched')]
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
     * @param array<int, mixed> $button Address, label and optionally a line below; empty for no button
     * @return string The text in the store's e-mail frame, as HTML
     */
    protected function frame(string $body, array $button): string
    {
        $html = ($button !== [])
            ? ConfigboxMailHelper::frameTextWithButton($body, self::toText($button[0] ?? null), self::toText($button[1] ?? null), isset($button[2]) ? self::toText($button[2]) : null)
            : ConfigboxMailHelper::frameText($body);

        return \is_string($html) ? $html : '';
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return string The store's name as a mail signs with it: the store record's, else the mailer's sender name
     */
    public function getStoreName(): string
    {
        $store = $this->stores->get();
        $name = ($store !== null) ? ($store->shopname ?? null) : null;

        return (\is_scalar($name) && (string) $name !== '' && (string) $name !== '0') ? (string) $name : $this->mailer->getMailerFromName();
    }
}
