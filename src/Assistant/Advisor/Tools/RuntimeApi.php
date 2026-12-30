<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxCliHelper;
use ConfigboxQuestion;
use Exception;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\WholePlatform;
use Throwable;

/**
 * The advisor's way to the runtime API: a task runs in-process, in the visitor's own request and session.
 *
 * Going through the tasks rather than the models is the whole point - ownership, the order's status and the
 * validation all sit in the task, so a tool cannot be a way around them.
 */
class RuntimeApi
{
    public function __construct(protected WholePlatform $platform)
    {
    }

    /**
     * Runs one runtime API task in-process and decodes its answer.
     *
     * Defaults to `configuratorpage` because most tools live there; the cart tools pass `cart`.
     *
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed> Decoded response document (both success and problem+json shapes)
     * @throws Exception when the output is not JSON
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::runApiTask')]
    public function run(string $task, array $params, string $controller = 'configuratorpage'): array
    {
        $raw = $this->runTask($controller, $task, $params);

        // THE NESTED TASK'S STATUS IS NOT THIS RESPONSE'S STATUS. ConfigboxApiResponse::send() sets
        // the host response status, and the task runs INSIDE the advisor's own request - so a task
        // that refuses (409 CART_NOT_EDITABLE, 400 INVALID_QUANTITY, 422 UNKNOWN_ANSWER) would send
        // the assistant's perfectly good reply out under that status. jQuery reads it as a failed
        // request and the panel shows "the advisor is unreachable" instead of the answer, with the
        // refusal the model was told about nowhere to be seen. The endpoint always answers 200 and
        // reports outcomes in the body, so the status goes back to that after every nested call.
        $this->platform->run('setResponseStatus', 200);

        $decoded = \json_decode($raw, true);

        if (!\is_array($decoded)) {
            KLog::log('Chat advisor got non-JSON from ' . $controller . '::' . $task . ': ' . \substr($raw, 0, 500), 'error');
            throw new Exception('Unexpected response from the configurator API.');
        }

        return $decoded;
    }

    /**
     * Trims an API response document to what the model needs - the data on success, the problem
     * fields on error - so tool results do not spend tokens on envelope repetition.
     *
     * @param array<array-key, mixed> $response Decoded response document
     * @return mixed The task's data (an array for every task the advisor runs); the problem's fields; else the document
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::projectForModel')]
    public function project(array $response): mixed
    {
        if (isset($response['data'])) {
            return $response['data'];
        }

        // Problem shape: keep the parts that tell the model what to fix.
        $keep = ['code', 'detail', 'issues', 'title'];
        $out = \array_intersect_key($response, \array_flip($keep));

        return \count($out) ? $out : $response;
    }

    /**
     * The journal line for a task that refused, from its problem document.
     *
     * The code is what an operator reading the journal needs (CART_NOT_EDITABLE says something
     * quite different from INVALID_QUANTITY), so it leads; the detail follows when there is one.
     *
     * @param array<array-key, mixed> $response Decoded response document
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::problemOutcome')]
    public function problemOutcome(array $response): string
    {
        $code = isset($response['code']) ? Loose::text($response['code']) : 'refused';
        $detail = isset($response['detail']) ? Loose::text($response['detail']) : '';

        return ($detail !== '') ? $code . ': ' . $detail : $code;
    }

    /**
     * Whether two selections denote the same value for a question - candidate forms, stored forms or a mix;
     * both sides are normalized through the question type.
     *
     * The advisor must never compare selection strings with ===: a custom type may normalize
     * on store (canonical JSON key order, trimming), and byte comparison then reports a
     * successful change as failed (the `stuck` flag), drops legitimate confirmations, or
     * misses the preset-default match. Falls back to plain string equality when the question
     * cannot be loaded.
     *
     * @param mixed $candidate A selection in the form a client sent it
     * @param mixed $stored    A selection as stored (or another candidate; normalizing both sides is safe)
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::selectionsMatch')]
    public function selectionsMatch(int $questionId, mixed $candidate, mixed $stored): bool
    {
        try {
            return $this->isSameSelection($questionId, $candidate, $stored);
        } catch (Throwable) {
            return (Loose::text($candidate) === Loose::text($stored));
        }
    }

    /**
     * @param array<array-key, mixed> $params
     * @return string What the task printed
     */
    protected function runTask(string $controller, string $task, array $params): string
    {
        return Loose::text(ConfigboxCliHelper::runTask($controller, $task, $params));
    }

    protected function isSameSelection(int $questionId, mixed $candidate, mixed $stored): bool
    {
        $question = ConfigboxQuestion::getQuestion($questionId);

        // The question type takes a text or NULL: a number is handed over as its text, and what is neither is
        // compared as the built-in types would compare it
        if ($candidate !== null && !\is_string($candidate)) {
            if (!\is_scalar($candidate)) {
                return (Loose::text($candidate) === $question->getStorableValue($stored));
            }

            $candidate = (string) $candidate;
        }

        return $question->isSameSelection($candidate, $question->getStorableValue($stored));
    }
}
