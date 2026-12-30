<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The history of a recommendation (#__cbx_chat_recommendation_history): every change, who made it and why.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationHistory`.
 */
class RecommendationHistory
{
    public function __construct(
        protected Database $database,
        protected RecommendationActor $actor,
        protected RecommendationTimes $times
    ) {
    }

    /**
     * Writes a row.
     *
     * @param string      $event    status|assigned|deadline|created|vendor_sent|vendor_dismissed|edited
     * @param string|null $from     What it was, at most 255 letters; null and '' for nothing
     * @param string|null $to       What it is now, the same
     * @param int|null    $userId   Who did it; null: who acts; 0: nobody (the analysis)
     * @param string|null $userName Their name; null: the name of $userId
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::addHistory')]
    public function add(int $id, string $event, ?string $from, ?string $to, string $note = '', ?int $userId = null, ?string $userName = null): void
    {
        $userId ??= $this->actor->getUserId();
        $userName ??= $this->actor->getNameOf($userId);
        $note = trim($note);

        $this->database->run('
        INSERT INTO `#__cbx_chat_recommendation_history` (`recommendation_id`, `user_id`, `user_name`, `event`, `from_value`, `to_value`, `note`, `created_at`)
        VALUES (:id, :u, :n, :event, :from, :to, :note, :now)', [
            'id' => $id,
            'u' => $userId,
            'n' => $userName,
            'event' => $event,
            'from' => ($from !== null && $from !== '') ? mb_substr($from, 0, 255) : null,
            'to' => ($to !== null && $to !== '') ? mb_substr($to, 0, 255) : null,
            'note' => ($note !== '') ? $note : null,
            'now' => $this->times->now(),
        ]);
    }
}
