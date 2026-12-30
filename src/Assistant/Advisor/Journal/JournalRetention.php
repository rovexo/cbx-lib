<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Journal;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Deletes the conversations of the journal that are older than the store keeps them.
 *
 * The journal keeps what visitors TYPED. How long is the store's decision: a number of days, 0 for "keep
 * everything", which is the default, so that an update never deletes what is there. Turns and events go with
 * their conversation (the database deletes them with it).
 *
 * NOT THE CONVERSATIONS OF THE BACK-OFFICE ASSISTANT (persona `author`): they share the tables and have a rule
 * of their own.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Journal\JournalRetention`.
 */
class JournalRetention
{
    /** The persona of the back-office assistant's conversations */
    public const PERSONA_AUTHOR = 'author';

    public function __construct(protected Database $database)
    {
    }

    /**
     * @param int $retentionDays 0 to keep everything
     * @return int How many conversations were deleted
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::pruneJournal')]
    public function prune(int $retentionDays): int
    {
        if ($retentionDays <= 0) {
            return 0;
        }

        // By the last activity, not by the start: a long conversation someone came back to is as recent as its
        // last turn. (The time is stored in UTC and compared with the database's own clock, as it always was.)
        return $this->database->run(
            'DELETE FROM `#__cbx_chat_conversations`
			WHERE `updated_at` IS NOT NULL
			AND `persona` <> :author
			AND `updated_at` < DATE_SUB(NOW(), INTERVAL ' . $retentionDays . ' DAY)',
            ['author' => static::PERSONA_AUTHOR]
        );
    }
}
