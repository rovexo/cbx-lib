<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use ConfigboxMailHelper;
use Exception;
use KenedoTimeHelper;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\Mailer;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientNotifications;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * The e-mails about recommendations: one to one account, in their language and time zone, in the store's frame,
 * from the store's sales address.
 *
 *   assigned    a recommendation was handed to somebody
 *   review      one is ready for review
 *   completed   one was completed
 *   sent_back   one came back from review
 *   overdue, new   the daily reminders (RecommendationReminders)
 *
 * These mails go straight to the host's mailer: the event `onConfigboxCommerceBeforeMail`, with which a store
 * changes or stops the mails of Commerce, does not fire for them.
 *
 * What went to the mailer in this request is kept (getDispatched()), for the tests of every platform.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationMails`.
 */
class RecommendationMails
{
    /** @var list<array{to: string, subject: string, body: string, kind: string, sent: bool}> The mails of this request */
    protected array $dispatched = [];

    /** How many entries of $dispatched were handed out by takeNew() */
    protected int $taken = 0;

    public function __construct(
        protected StaffAccounts $accounts,
        protected StoreRecords $stores,
        protected Mailer $mailer,
        protected RecommendationActor $actor,
        protected RecommendationLabels $labels,
        protected RecommendationLinks $links,
        protected RecipientNotifications $notifications
    ) {
    }

    /**
     * One e-mail to one account.
     *
     * @param string $kind assigned|review|overdue|completed|sent_back|new
     * @param callable(object): array{0: string, 1: array<int, string>} $build Gets the recipient (email, name,
     *        language, zone) while the language and the time zone are theirs; gives the subject and the lines
     * @return bool Whether the mailer took it; false also for an account without an address or a blocked one
     */
    public function send(int $userId, string $kind, callable $build): bool
    {
        $recipient = $this->accounts->getRecipient($userId);

        if ($recipient === null || (new Row(get_object_vars($recipient)))->raw('email') === '') {
            return false;
        }

        $sent = $this->notify('recommendation_' . $kind, function (object $recipient) use ($build, $kind): bool {
            [$subject, $lines] = $build($recipient);

            $to = (new Row(get_object_vars($recipient)))->string('email');
            $store = Row::of($this->stores->get());
            $fromEmail = ($store !== null && !empty($store->raw('shopemailsales'))) ? $store->string('shopemailsales') : $this->mailer->getMailerFromEmail();
            $fromName = ($store !== null && !empty($store->raw('shopname'))) ? $store->string('shopname') : $this->mailer->getMailerFromName();
            $body = implode("\n", $lines);
            $ok = false;

            if (empty($fromEmail)) {
                KLog::log('This site has no sender address configured - the recommendation e-mail "' . $subject . '" was not sent.', 'error');
            } else {
                try {
                    $ok = $this->mailer->sendEmail($fromEmail, $fromName, $to, $subject, $this->frame($body), true);
                } catch (Exception $e) {
                    KLog::log('The recommendation e-mail "' . $subject . '" to ' . $to . ' failed: ' . $e->getMessage(), 'error');
                }
            }

            $this->dispatched[] = ['to' => $to, 'subject' => $subject, 'body' => $body, 'kind' => $kind, 'sent' => $ok];

            return $ok;
        }, $recipient);

        return $sent > 0;
    }

    /**
     * Tells the assignee that a recommendation was handed to them.
     *
     * @param object $rec  The recommendation as it is now
     * @param string $note What who handed it out wrote for them
     */
    public function tellAssigned(object $rec, string $note): bool
    {
        $title = $this->getTitle($rec);

        return $this->send((new Row(get_object_vars($rec)))->int('assigned_to_id'), 'assigned', function () use ($rec, $note, $title): array {
            $lines = array_merge(
                $this->getIntroLines((string) KText::_('RECOMMENDATION_MAIL_ASSIGNED_INTRO', '%s handed a recommendation from your website\'s visitors to you.'), $note),
                $this->getItemLines($rec),
                ['', (string) KText::_('RECOMMENDATION_MAIL_ASSIGNED_WHAT', 'Set it to In progress when you start, add notes as you go, and set it to Ready for review when you are done.')]
            );

            return [sprintf((string) KText::_('RECOMMENDATION_MAIL_ASSIGNED_SUBJECT', 'For you: %s'), $title), $lines];
        });
    }

    /**
     * Tells who reviews it that a recommendation is ready for review.
     */
    public function tellReadyForReview(object $rec, int $to, string $note): bool
    {
        $title = $this->getTitle($rec);

        return $this->send($to, 'review', function () use ($rec, $note, $title): array {
            $lines = array_merge(
                $this->getIntroLines((string) KText::_('RECOMMENDATION_MAIL_REVIEW_INTRO', '%s finished a recommendation and asks you to review it.'), $note),
                $this->getItemLines($rec),
                ['', (string) KText::_('RECOMMENDATION_MAIL_REVIEW_WHAT', 'Set it to Completed if it is done, or send it back with a note.')]
            );

            return [sprintf((string) KText::_('RECOMMENDATION_MAIL_REVIEW_SUBJECT', 'Ready for review: %s'), $title), $lines];
        });
    }

    /**
     * Tells somebody that a recommendation was completed.
     */
    public function tellCompleted(object $rec, int $to, string $note): bool
    {
        $title = $this->getTitle($rec);

        return $this->send($to, 'completed', function () use ($rec, $note, $title): array {
            $lines = array_merge(
                $this->getIntroLines((string) KText::_('RECOMMENDATION_MAIL_COMPLETED_INTRO', '%s marked a recommendation as completed.'), $note),
                $this->getItemLines($rec)
            );

            return [sprintf((string) KText::_('RECOMMENDATION_MAIL_COMPLETED_SUBJECT', 'Completed: %s'), $title), $lines];
        });
    }

    /**
     * Tells the assignee that a recommendation came back from review, and why.
     */
    public function tellSentBack(object $rec, int $to, string $note): bool
    {
        $title = $this->getTitle($rec);

        return $this->send($to, 'sent_back', function () use ($rec, $note, $title): array {
            $lines = array_merge(
                $this->getIntroLines((string) KText::_('RECOMMENDATION_MAIL_SENT_BACK_INTRO', '%s sent a recommendation back to you.'), $note),
                $this->getItemLines($rec)
            );

            return [sprintf((string) KText::_('RECOMMENDATION_MAIL_SENT_BACK_SUBJECT', 'Sent back to you: %s'), $title), $lines];
        });
    }

    /**
     * The lines every e-mail about one recommendation carries: title, audience, status, deadline, the start of its
     * text and its address in the back office.
     *
     * @return list<string>
     */
    public function getItemLines(object $rec): array
    {
        $row = new Row(get_object_vars($rec));
        $audiences = $this->labels->getAudienceLabels();
        $audience = $row->string('stakeholder');

        $lines = [
            '"' . $row->string('title') . '"',
            KText::_('RECOMMENDATION_MAIL_FOR', 'For') . ': ' . ($audiences[$audience] ?? $audience),
            KText::_('RECOMMENDATION_MAIL_STATUS', 'Status') . ': ' . $this->labels->getStatusLabel($row->string('status')),
        ];

        if (!empty($row->raw('deadline'))) {
            $lines[] = KText::_('RECOMMENDATION_MAIL_DEADLINE', 'Deadline') . ': ' . $this->formatDay($row->string('deadline'));
        }

        if ($row->raw('body')) {
            $lines[] = '';
            $lines[] = mb_strimwidth(trim(strip_tags($row->string('body'))), 0, 600, '…');
        }

        $url = $this->links->getItemUrl($row->int('id'));

        if ($url !== '') {
            $lines[] = '';
            $lines[] = (string) KText::_('RECOMMENDATION_MAIL_OPEN', 'Open it in the back office:');
            $lines[] = $url;
        }

        return $lines;
    }

    /**
     * @param string $day Y-m-d
     * @return string The day as the reader of the mail writes dates
     */
    public function formatDay(string $day): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly($day . ' 12:00:00', 'date');
    }

    /**
     * @return list<array{to: string, subject: string, body: string, kind: string, sent: bool}> What went to the
     *         mailer in this request, in the order it went; sent: whether the mailer took it
     */
    public function getDispatched(): array
    {
        return $this->dispatched;
    }

    /**
     * What went to the mailer since this was asked last - each entry is handed out once. The old name adds it to
     * its public record after each of its calls.
     *
     * @return list<array{to: string, subject: string, body: string, kind: string, sent: bool}>
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::keepDispatched')]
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
     * The first lines of a mail about what somebody did: who did it, and their note.
     *
     * @param string $intro The sentence, with %s for who did it
     * @return list<string>
     */
    protected function getIntroLines(string $intro, string $note): array
    {
        $by = $this->actor->getName();
        $lines = [sprintf($intro, ($by !== '') ? $by : (string) KText::_('RECOMMENDATION_MAIL_SOMEBODY', 'Somebody')), ''];

        if (trim($note) !== '') {
            $lines[] = KText::_('RECOMMENDATION_MAIL_NOTE', 'Note') . ': ' . $note;
            $lines[] = '';
        }

        return $lines;
    }

    protected function getTitle(object $rec): string
    {
        return (new Row(get_object_vars($rec)))->string('title');
    }

    /**
     * Has $send build and send the mail while the language and the time zone are the recipient's.
     *
     * @param callable(object): bool $send
     * @return int How many went out: 1 or 0
     */
    protected function notify(string $type, callable $send, object $recipient): int
    {
        return $this->notifications->notify($type, $send, [$recipient]);
    }

    /**
     * @return string The text as a page of HTML in the store's frame
     */
    protected function frame(string $text): string
    {
        return (string) ConfigboxMailHelper::frameText($text);
    }
}
