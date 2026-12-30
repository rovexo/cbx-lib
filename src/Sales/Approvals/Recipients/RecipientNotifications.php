<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Throwable;

/**
 * Tells the people of a kind of approval: one e-mail per person, in that person's language and with times in
 * their zone.
 *
 * The sender of the kind writes and sends the mail. It is called once per person with the language and the
 * time zone switched to theirs, so the subject, the text and every time in it are theirs. A sender that fails
 * for one person is logged and the next person is told all the same; afterwards the language and the zone are
 * the request's again.
 */
class RecipientNotifications
{
    public function __construct(
        protected KindRecipients $recipients,
        protected RecipientZones $zones,
        protected RecipientLanguage $language
    ) {
    }

    /**
     * @param callable $send function(object $recipient): bool - whether the mail went out
     * @param array<array-key, mixed>|null $recipients Others than the kind's (a regional sales manager who
     *                                                 decides); an entry that is no record is passed over
     * @return int How many went out
     */
    #[LegacyName('ConfigboxApprovalRecipients::notify')]
    public function notify(string $type, callable $send, ?array $recipients = null): int
    {
        $recipients ??= $this->recipients->getOf($type);
        $sent = 0;
        $language = $this->language->getTag();

        foreach ($recipients as $recipient) {
            if (!\is_object($recipient)) {
                continue;
            }

            $values = new Row(\get_object_vars($recipient));

            try {
                $theirs = $values->raw('language');

                // A record that names no language at all (not even '') reads the store's own, as before
                if ($theirs !== '' && $theirs !== $language) {
                    $this->language->switchTo(\is_string($theirs) ? $theirs : '');
                }

                $this->zones->writeTimesIn($values->string('zone'));

                if ($send($recipient)) {
                    $sent++;
                }
            } catch (Throwable $e) {
                KLog::log('Telling ' . $values->string('email') . ' about a "' . $type . '" approval failed: ' . $e->getMessage(), 'error');
            } finally {
                if ($this->language->getTag() !== $language) {
                    $this->language->switchTo($language);
                }
                $this->zones->giveBack();
            }
        }

        return $sent;
    }
}
