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
 * What the vendor reviewer does with a recommendation for the software vendor, while the automatic relay is off:
 * edits what goes out, sends it by hand, or keeps it back with a reason.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\VendorSubmissions`.
 */
class VendorSubmissions
{
    public function __construct(
        protected Database $database,
        protected Recommendations $recommendations,
        protected RecommendationPermissions $permissions,
        protected RecommendationChangeChecks $checks,
        protected RecommendationHistory $history,
        protected RecommendationActor $actor,
        protected RecommendationStatusChanges $statusChanges,
        protected VendorReview $review,
        protected VendorRelay $relay,
        protected RecommendationTimes $times
    ) {
    }

    /**
     * Edits what goes to the software vendor: title, text, the question that sums it up, and the visitor quotes -
     * each kept, changed (a name taken out) or removed. Stored on the recommendation itself, so whatever sends it
     * later - by hand or the automatic relay - sends the reviewed text.
     *
     * @param array<array-key, mixed> $data title, body, customer_question, quotes (evidence id => text; '' removes
     *                                      the quote)
     * @return KenedoObject The recommendation as it is now
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::reviseForVendor')]
    public function revise(int $id, array $data): KenedoObject
    {
        $rec = $this->requireManageable($id);
        $was = new Row(get_object_vars($rec));
        $recId = $was->int('id');
        $now = $this->times->now();
        $title = isset($data['title']) ? trim($this->toText($data['title'])) : $was->string('title');

        if ($title === '') {
            throw $this->checks->refuse('title', (string) KText::_('RECOMMENDATION_CREATE_TITLE_MISSING', 'Give it a title.'));
        }

        $this->checks->check('vendor-revise', $rec, $data);

        $texts = [
            'title' => mb_substr($title, 0, 255),
            'body' => isset($data['body']) ? ((trim($this->toText($data['body'])) !== '') ? $this->toText($data['body']) : null) : $was->stringOrNull('body'),
            'customer_question' => isset($data['customer_question'])
                ? ((trim($this->toText($data['customer_question'])) !== '') ? mb_substr($this->toText($data['customer_question']), 0, 500) : null)
                : $was->stringOrNull('customer_question'),
        ];

        $textChanged = false;

        foreach ($texts as $key => $value) {
            // A browser sends line breaks its own way: no change
            if (trim(str_replace("\r\n", "\n", (string) $value)) !== trim(str_replace("\r\n", "\n", $was->string($key)))) {
                $textChanged = true;
            }
        }

        if ($textChanged) {
            $this->database->run(
                'UPDATE `#__cbx_chat_recommendations` SET `title` = :t, `body` = :b, `customer_question` = :q, `updated_at` = :now WHERE `id` = :id',
                ['t' => $texts['title'], 'b' => $texts['body'], 'q' => $texts['customer_question'], 'now' => $now, 'id' => $recId]
            );
        }

        $changedQuotes = 0;

        if (isset($data['quotes']) && \is_array($data['quotes'])) {
            $existing = [];

            foreach ($this->database->getRows('SELECT `id`, `quote` FROM `#__cbx_chat_recommendation_evidence` WHERE `recommendation_id` = :id', ['id' => $recId]) as $row) {
                $existing[(int) $row['id']] = (string) $row['quote'];
            }

            foreach ($data['quotes'] as $evidenceId => $text) {
                $evidenceId = (int) $evidenceId;
                $text = trim($this->toText($text));

                if (!\array_key_exists($evidenceId, $existing) || $existing[$evidenceId] === $text) {
                    continue;
                }

                $this->database->run(
                    'UPDATE `#__cbx_chat_recommendation_evidence` SET `quote` = :q, `redacted_at` = :now WHERE `id` = :id AND `recommendation_id` = :rid',
                    ['q' => ($text !== '') ? $text : null, 'now' => $now, 'id' => $evidenceId, 'rid' => $recId]
                );
                $changedQuotes++;
            }
        }

        // Saved without a change: nothing for the history
        if (!$textChanged && !$changedQuotes) {
            return $rec;
        }

        if (!$textChanged) {
            $this->database->run('UPDATE `#__cbx_chat_recommendations` SET `updated_at` = :now WHERE `id` = :id', ['now' => $now, 'id' => $recId]);
        }

        $this->history->add(
            $recId,
            'edited',
            null,
            null,
            $changedQuotes ? sprintf((string) KText::_('RECOMMENDATION_HISTORY_QUOTES_EDITED', '%s visitor quotes changed or removed for the software vendor.'), $changedQuotes) : ''
        );

        return $this->recommendations->get($recId) ?? $rec;
    }

    /**
     * Sends one recommendation to the software vendor, by hand: the reviewed text, now. Sent, it is completed here:
     * the store's part is done with that.
     *
     * @return array{ok: bool, hubId: int|null, status: string, message: string, rec: KenedoObject|null}
     *         hubId: the vendor's number for it; rec: the recommendation as it is now
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::sendToVendor')]
    public function send(int $id): array
    {
        $rec = $this->requireManageable($id);
        $recId = (new Row(get_object_vars($rec)))->int('id');

        $this->checks->check('vendor-send', $rec, []);

        $result = $this->relay->sendOne($recId);

        if ($result['ok']) {
            $this->markSent($rec, $result['hubId']);
        }

        $result['rec'] = $this->recommendations->get($recId);

        return $result;
    }

    /**
     * Sends several to the software vendor - in as few requests as they fit in, not one each. Each is checked and
     * settled on its own: what is refused or could not be sent stays where it is.
     *
     * @param array<array-key, mixed> $ids
     * @return array{done: list<int>, failed: array<int, string>} failed: id => why
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::sendManyToVendor')]
    public function sendMany(array $ids): array
    {
        $ready = [];
        $result = ['done' => [], 'failed' => []];

        foreach ($ids as $id) {
            $id = \is_scalar($id) ? (int) $id : 0;

            try {
                $rec = $this->requireManageable($id);
                if (!$this->review->isAwaited($rec)) {
                    throw new KenedoValidationException(KText::_('RECOMMENDATION_VENDOR_NOT_WAITING', 'It does not wait to be sent any more.'));
                }
                $this->checks->check('vendor-send', $rec, []);
                $ready[(new Row(get_object_vars($rec)))->int('id')] = $rec;
            } catch (KenedoValidationException $e) {
                $result['failed'][$id] = $this->checks->getProblemText($e);
            } catch (KenedoNotFoundException $e) {
                $result['failed'][$id] = $e->getMessage();
            }
        }

        if ($ready) {
            $sending = $this->relay->sendMany(array_keys($ready));

            foreach ($sending['sent'] as $id => $hubId) {
                if (isset($ready[$id])) {
                    $this->markSent($ready[$id], $hubId);
                }
                $result['done'][] = $id;
            }

            $result['failed'] += $sending['failed'];
        }

        return $result;
    }

    /**
     * Keeps one from the software vendor: dismissed with a reason, and stamped as settled for the relay, so that
     * switching the automatic relay on later does not send it after all (unless visitors bring new evidence for
     * it - then it is a changed recommendation).
     *
     * @return KenedoObject The recommendation as it is now
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::keepFromVendor')]
    public function keepBack(int $id, string $reason): KenedoObject
    {
        $rec = $this->requireManageable($id);
        $recId = (new Row(get_object_vars($rec)))->int('id');

        if (trim($reason) === '') {
            throw $this->checks->refuse('note', (string) KText::_('RECOMMENDATION_KEEP_NEEDS_REASON', 'Say why it stays here.'));
        }

        $this->checks->check('vendor-keep', $rec, ['note' => $reason]);

        $this->statusChanges->set($recId, Recommendations::STATUS_DISMISSED, $reason, 'admin', true);

        $userId = $this->actor->getUserId();

        $this->database->run("
        UPDATE `#__cbx_chat_recommendations` SET
            `vendor_review` = 'dismissed', `vendor_reviewed_by_id` = :u, `vendor_reviewed_by_name` = :n, `vendor_reviewed_at` = :now, `relayed_at` = `updated_at`
        WHERE `id` = :id", ['u' => $userId ?: null, 'n' => $this->actor->getNameOf($userId), 'now' => $this->times->now(), 'id' => $recId]);

        $this->history->add($recId, 'vendor_dismissed', null, null, $reason);

        return $this->recommendations->get($recId) ?? $rec;
    }

    /**
     * The recommendation, when it is the software vendor's and the account that acts manages it.
     *
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    protected function requireManageable(int $id): KenedoObject
    {
        $rec = $this->checks->requireVisible($id);

        if ($rec->stakeholder !== RecommendationPeople::AUDIENCE_VENDOR || !$this->permissions->mayManage($rec)) {
            throw new KenedoValidationException(KText::_('RECOMMENDATION_VENDOR_NOT_YOURS', 'You cannot change what goes to the software vendor.'));
        }

        return $rec;
    }

    /**
     * Notes that one reached the software vendor. Completed here: the store's part is done with that. `updated_at`
     * is left alone, so the relay does not count this change as one to send again.
     *
     * @param object   $rec   The recommendation as it was before
     * @param int|null $hubId The vendor's number for it
     */
    protected function markSent(object $rec, ?int $hubId): void
    {
        $was = new Row(get_object_vars($rec));
        $recId = $was->int('id');
        $userId = $this->actor->getUserId();
        $now = $this->times->now();

        $this->database->run("
        UPDATE `#__cbx_chat_recommendations` SET
            `vendor_review` = 'sent', `vendor_reviewed_by_id` = :u, `vendor_reviewed_by_name` = :n, `vendor_reviewed_at` = :now,
            `status` = 'completed', `status_changed_at` = :now2, `status_source` = 'admin'
        WHERE `id` = :id", ['u' => $userId ?: null, 'n' => $this->actor->getNameOf($userId), 'now' => $now, 'now2' => $now, 'id' => $recId]);

        $this->history->add($recId, 'vendor_sent', null, ($hubId !== null) ? '#' . $hubId : null, '');

        if ($was->raw('status') !== Recommendations::STATUS_COMPLETED) {
            $this->history->add($recId, 'status', $was->stringOrNull('status'), Recommendations::STATUS_COMPLETED, '');
        }
    }

    protected function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
