<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use KenedoNotFoundException;
use KenedoObject;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The notes of the people who work on a recommendation (#__cbx_chat_recommendation_notes).
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationNotes`.
 */
class RecommendationNotes
{
    public function __construct(
        protected Database $database,
        protected Recommendations $recommendations,
        protected RecommendationPermissions $permissions,
        protected RecommendationChangeChecks $checks,
        protected RecommendationActor $actor,
        protected RecommendationTimes $times
    ) {
    }

    /**
     * Adds a note to the thread: who works on the recommendation.
     *
     * @return KenedoObject|null The note as it is stored
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::addNote')]
    public function add(int $id, string $text): ?KenedoObject
    {
        $rec = $this->checks->requireVisible($id);

        if (!$this->permissions->mayWork($rec)) {
            throw new KenedoValidationException(KText::_('RECOMMENDATION_NOTE_NOT_YOURS', 'You cannot add notes to this recommendation.'));
        }

        $text = trim($text);

        if ($text === '') {
            throw $this->checks->refuse('note', (string) KText::_('RECOMMENDATION_NOTE_EMPTY', 'Write the note first.'));
        }

        $this->checks->check('note', $rec, ['note' => $text]);

        $userId = $this->actor->getUserId();
        $recId = (new Row(get_object_vars($rec)))->int('id');

        $noteId = $this->database->insert('
        INSERT INTO `#__cbx_chat_recommendation_notes` (`recommendation_id`, `user_id`, `user_name`, `note`, `created_at`)
        VALUES (:id, :u, :n, :note, :now)', ['id' => $recId, 'u' => $userId, 'n' => $this->actor->getNameOf($userId), 'note' => $text, 'now' => $this->times->now()]);

        $this->database->run('UPDATE `#__cbx_chat_recommendations` SET `updated_at` = :now WHERE `id` = :id', ['now' => $this->times->now(), 'id' => $recId]);

        return $this->recommendations->getNote($noteId);
    }
}
