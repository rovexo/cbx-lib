<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use KenedoObject;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;

/**
 * The daily reminders: each assignee hears about their recommendations past their deadline (one e-mail per
 * person), the supervisor about everybody's, and - once a day - the supervisor or, in direct mode, each audience's
 * recipients about the new ones that wait.
 *
 * The scheduled job of its own (hourly, with or without the AI assistant) and the end of every analysis call it.
 * A recommendation is reminded of at most once a day (`last_reminded_at`), so hourly runs from both send one
 * e-mail a day. Only what a mail went out about is stamped - to its assignee or, where there is one, to the
 * supervisor: a recommendation nobody heard about (no address, the mailer refused) is tried again by the next run.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationReminders`.
 */
class RecommendationReminders
{
    /** System variable: when the daily e-mail of new recommendations last went out (UTC) */
    public const DIGEST_VAR = 'recommendation_digest_last';

    public function __construct(
        protected Database $database,
        protected Recommendations $recommendations,
        protected RecommendationPeople $people,
        protected RecommendationMails $mails,
        protected RecommendationLinks $links,
        protected RecommendationTimes $times,
        protected SystemVariables $systemVariables,
        protected StoreDays $days
    ) {
    }

    /**
     * @param string|null $today Y-m-d (tests); null for today in the store's time zone
     * @return array{assignees: int, supervisor: int, digest: int} How many e-mails went out
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::sendReminders')]
    public function send(?string $today = null): array
    {
        $today ??= $this->times->today();
        $result = ['assignees' => 0, 'supervisor' => 0, 'digest' => 0];

        // 1. Assignees: their recommendations past the deadline that they were not reminded of today
        $overdue = $this->recommendations->toRecords($this->database->getRows('
        SELECT * FROM `#__cbx_chat_recommendations`
        WHERE `status` IN (:statuses) AND `deadline` IS NOT NULL AND `deadline` < :today AND `assigned_to_id` IS NOT NULL
            AND (`last_reminded_at` IS NULL OR `last_reminded_at` < :dayStart)
        ORDER BY `deadline` ASC', ['statuses' => Recommendations::ACTIVE_STATUSES, 'today' => $today, 'dayStart' => $this->days->getStart($today)]));

        $byAssignee = [];

        foreach ($overdue as $rec) {
            $byAssignee[(new Row(get_object_vars($rec)))->int('assigned_to_id')][] = $rec;
        }

        // What a mail went out about, in the order of the list
        $reminded = [];

        foreach ($byAssignee as $userId => $items) {
            if ($this->tellOverdue($userId, $items, false)) {
                $result['assignees']++;
                $reminded = array_merge($reminded, $items);
            }
        }

        // 2. The supervisor: everybody's (the same ones), in one e-mail
        if ($this->people->isSupervised() && $overdue) {
            if ($this->tellOverdue($this->people->getSupervisorId(), $overdue, true)) {
                $result['supervisor']++;
                $reminded = $overdue;
            }
        }

        if ($reminded) {
            $ids = [];
            foreach ($overdue as $rec) {
                if (\in_array($rec, $reminded, true)) {
                    $ids[] = (new Row(get_object_vars($rec)))->int('id');
                }
            }
            $this->database->run('UPDATE `#__cbx_chat_recommendations` SET `last_reminded_at` = ? WHERE `id` IN (?)', [$this->times->now(), $ids]);
        }

        // 3. The new ones since the last list - once a day
        $last = (string) $this->systemVariables->get(static::DIGEST_VAR);

        if ($last === '' || $this->days->getDayOf($last) < $today) {
            $result['digest'] = $this->tellNew($last);
            $this->systemVariables->set(static::DIGEST_VAR, $this->times->now());
        }

        return $result;
    }

    /**
     * One e-mail about recommendations past their deadline.
     *
     * @param list<KenedoObject> $items
     * @param bool $forSupervisor True: everybody's, with who has each; false: the account's own
     */
    protected function tellOverdue(int $userId, array $items, bool $forSupervisor): bool
    {
        return $this->mails->send($userId, 'overdue', function () use ($items, $forSupervisor): array {
            $lines = [
                $forSupervisor
                    ? sprintf((string) KText::_('RECOMMENDATION_MAIL_OVERDUE_SUPERVISOR_INTRO', '%s recommendations are past their deadline.'), \count($items))
                    : sprintf((string) KText::_('RECOMMENDATION_MAIL_OVERDUE_INTRO', '%s of your recommendations are past their deadline.'), \count($items)),
                '',
            ];

            foreach ($items as $rec) {
                $row = new Row(get_object_vars($rec));
                $lines[] = '- "' . $row->string('title') . '" - ' . KText::_('RECOMMENDATION_MAIL_DEADLINE', 'Deadline') . ' ' . $this->mails->formatDay($row->string('deadline'))
                    . (($forSupervisor && $row->raw('assigned_to_name') !== '') ? ' (' . $row->string('assigned_to_name') . ')' : '');
                $url = $this->links->getItemUrl($row->int('id'));
                if ($url !== '') {
                    $lines[] = '  ' . $url;
                }
            }

            $lines[] = '';
            $lines[] = $forSupervisor
                ? (string) KText::_('RECOMMENDATION_MAIL_OVERDUE_SUPERVISOR_WHAT', 'Ask the people working on them, move the deadline, or hand them to somebody else.')
                : (string) KText::_('RECOMMENDATION_MAIL_OVERDUE_WHAT', 'Finish them, or add a note and ask for a new deadline.');

            return [sprintf((string) KText::_('RECOMMENDATION_MAIL_OVERDUE_SUBJECT', 'Past their deadline: %s recommendations'), \count($items)), $lines];
        });
    }

    /**
     * The new recommendations since $since that nobody has: to the supervisor, or per audience to its recipients.
     *
     * @param string $since UTC; '' for the last day
     * @return int E-mails sent
     */
    protected function tellNew(string $since): int
    {
        $since = ($since !== '') ? $since : gmdate('Y-m-d H:i:s', time() - 86400);

        $fresh = $this->recommendations->toRecords($this->database->getRows("
        SELECT * FROM `#__cbx_chat_recommendations`
        WHERE `created_at` >= :since AND `status` = 'open' AND `assigned_to_id` IS NULL AND `stakeholder` <> 'vendor'
        ORDER BY `ratio` DESC, `id` ASC", ['since' => $since]));

        if (!$fresh) {
            return 0;
        }

        $sent = 0;
        $plan = [];

        if ($this->people->isSupervised()) {
            $plan[$this->people->getSupervisorId()] = $fresh;
        } else {
            foreach ($fresh as $rec) {
                foreach ($this->people->getRecipientIds((new Row(get_object_vars($rec)))->string('stakeholder')) as $userId) {
                    $plan[$userId][] = $rec;
                }
            }
        }

        foreach ($plan as $userId => $items) {
            $ok = $this->mails->send($userId, 'new', function () use ($items): array {
                $lines = [sprintf((string) KText::_('RECOMMENDATION_MAIL_NEW_INTRO', '%s new recommendations from the conversations with your website\'s visitors wait for you.'), \count($items)), ''];

                foreach ($items as $rec) {
                    $row = new Row(get_object_vars($rec));
                    $lines[] = '- "' . $row->string('title') . '" - ' . KText::_('RECOMMENDATION_MAIL_PAYOFF', 'Payoff') . ' ' . number_format($row->float('ratio'), 1) . 'x';
                }

                $url = $this->links->getListUrl();

                if ($url !== '') {
                    $lines[] = '';
                    $lines[] = (string) KText::_('RECOMMENDATION_MAIL_NEW_WHAT', 'Hand them out, take them or dismiss them here:');
                    $lines[] = $url;
                }

                return [sprintf((string) KText::_('RECOMMENDATION_MAIL_NEW_SUBJECT', 'New recommendations: %s'), \count($items)), $lines];
            });

            if ($ok) {
                $sent++;
            }
        }

        return $sent;
    }
}
