<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What a write through the entity API changed, put through the workflow. The write itself was stored by the
 * model; this does what the back office does on top: the history, the e-mails and the webhooks
 * (recommendation.created, recommendation.status_changed, recommendation.assigned - each once per change).
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationApiWrites`.
 */
class RecommendationApiWrites
{
    public function __construct(
        protected Database $database,
        protected Recommendations $recommendations,
        protected RecommendationHistory $history,
        protected RecommendationStatusChanges $statusChanges,
        protected RecommendationActor $actor,
        protected RecommendationMails $mails,
        protected RecommendationWebhooks $webhooks
    ) {
    }

    /**
     * Follows up on a recommendation the API stored.
     *
     * @param object|null $before The recommendation as it was before the write; null for one the write made
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::afterApiStore')]
    public function followUp(?object $before, int $id): void
    {
        $after = $this->recommendations->get($id);

        if ($after === null) {
            return;
        }

        $now = new Row(get_object_vars($after));

        if ($before === null) {
            $this->history->add($id, 'created', null, $now->string('status'), '');
            $this->webhooks->emit(null, $after, 'created');

            return;
        }

        $was = new Row(get_object_vars($before));

        if ($was->string('status') !== $now->string('status')) {
            $this->history->add($id, 'status', $was->stringOrNull('status'), $now->stringOrNull('status'), $now->string('status_note'));
            $this->statusChanges->tellOfChange($before, $after, $now->string('status_note'));
        }

        if ($was->int('assigned_to_id') !== $now->int('assigned_to_id')) {
            $name = $now->raw('assigned_to_id') ? $this->actor->getNameOf($now->int('assigned_to_id')) : '';

            $this->database->run('UPDATE `#__cbx_chat_recommendations` SET `assigned_to_name` = :n, `last_reminded_at` = NULL WHERE `id` = :id', ['n' => $name, 'id' => $id]);

            $this->history->add($id, 'assigned', $was->string('assigned_to_name'), $name, '');

            if ($now->raw('assigned_to_id') && $now->int('assigned_to_id') !== $this->actor->getUserId()) {
                $stored = $this->recommendations->get($id);
                if ($stored !== null) {
                    $this->mails->tellAssigned($stored, '');
                }
            }

            // As an assignment made in the back office (RecommendationAssignments::assign()): once per change
            $this->webhooks->emit($before, $after, 'assigned');
        }

        if ($was->string('deadline') !== $now->string('deadline')) {
            $this->history->add($id, 'deadline', $was->stringOrNull('deadline'), $now->stringOrNull('deadline'), '');
        }
    }
}
