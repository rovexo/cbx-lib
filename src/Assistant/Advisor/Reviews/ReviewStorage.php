<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Reviews;

use Exception;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The second half of a review: reads the model's answer and writes the review to the conversation - the text, the
 * structure where the answer had one, the tone. On its own so that the way from "an answer arrived" to "the row
 * holds the review" can be gone with an answer no model was asked for (the tests do; nothing else should). An
 * answer without a review is kept on the conversation as a failed attempt.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Reviews\ReviewStorage`.
 */
class ReviewStorage
{
    /** The log the reviews are added to, one after the other */
    public const LOG = 'custom_chatadvisor_lessons';

    public function __construct(protected Database $database, protected ReviewAnswers $reviewAnswers, protected ReviewNeighbours $neighbours)
    {
    }

    /**
     * @param object                  $conversation Needs id, reference, product_id; persona where there is one
     * @param array<array-key, mixed> $response     The model's answer
     * @return string The lessons text
     * @throws Exception when the answer holds no review
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::storeAnalysisResponse')]
    public function store(object $conversation, array $response): string
    {
        $row = \get_object_vars($conversation);
        $conversationId = TraceValues::int($row['id'] ?? null);

        $truncated = (($response['stop_reason'] ?? null) === 'max_tokens');

        // A truncated review misleads more than it informs - mark it rather than store it as whole
        if ($truncated) {
            $tokens = TraceValues::at($response, 'usage', 'output_tokens');

            KLog::log('Chat journal analysis for conversation ' . $conversationId . ' hit max_tokens and is truncated ('
                . ($tokens !== null ? TraceValues::int($tokens) : '?') . ' output tokens, the model\'s reasoning included).', 'warning');
        }

        $review = $this->reviewAnswers->parse($response);

        $lessons = $review['lessons'];
        $structured = $review['structured'];
        $satisfaction = $review['satisfaction'];
        $satisfactionNote = $review['satisfactionNote'];

        if ($lessons === '') {
            throw new Exception($this->neighbours->recordAnswerFailure($conversationId, $truncated));
        }

        // The quotes of an agent session are the agent's words, and the text should say so
        if (isset($row['persona']) && TraceValues::text($row['persona']) === $this->neighbours->getAgentPersona()) {
            $lessons = \str_replace('(visitor: "', '(agent: "', $lessons);
        }

        if ($truncated) {
            $lessons .= "\n\n[This review is INCOMPLETE - the analysis ran out of output tokens. Re-analyze for a full one.]";
        }

        $this->database->run(
            'UPDATE `#__cbx_chat_conversations` SET
			`lessons_learned` = :lessons,
			`lessons_structured` = :structured,
			`satisfaction` = :satisfaction,
			`satisfaction_note` = :note,
			`lessons_learned_at` = :now,
			`review_attempts` = 0,
			`review_failed_at` = NULL,
			`review_error` = NULL,
			`review_error_detail` = NULL
		WHERE `id` = :id',
            [
                'lessons' => $lessons,
                'structured' => ($structured !== null) ? \json_encode($structured, JSON_UNESCAPED_UNICODE) : null,
                'satisfaction' => $satisfaction,
                'note' => \substr($satisfactionNote, 0, 500),
                'now' => $this->now(),
                'id' => $conversationId,
            ]
        );

        // The stream the analysis agent can also read in the order of time
        KLog::log(
            TraceValues::text($row['reference'] ?? null) . ' | product #' . TraceValues::text($row['product_id'] ?? null)
            . "\nSATISFACTION: " . $satisfaction . ($satisfactionNote !== '' ? ' | ' . $satisfactionNote : '')
            . "\n" . $lessons,
            static::LOG
        );

        return $lessons;
    }

    /**
     * @return string The moment, as the database keeps it (UTC)
     */
    protected function now(): string
    {
        return \gmdate('Y-m-d H:i:s');
    }
}
