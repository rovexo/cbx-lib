<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\WebMcp;

use ConfigboxCustomToolsHelper;
use ConfigboxStorefrontMcpHelper;
use Exception;
use KText;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\ProductStructure;
use Rovexo\CbxCore\Assistant\Advisor\Tools\CartAccess;
use Rovexo\CbxCore\Assistant\Advisor\Tools\CartEntryTools;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Collector;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Loose;
use Rovexo\CbxCore\Assistant\Advisor\Tools\RuntimeApi;
use Rovexo\CbxCore\Assistant\Advisor\Tools\SelectionPreviews;
use stdClass;

/**
 * Runs one call of the assistant in the visitor's browser.
 *
 * Everything goes through the tasks and tools the page's own clicks, the chat advisor and the storefront MCP server
 * use: they check whose configuration it is, the sign-in, the rules, the prices and the cart. Added here is what is
 * special to this assistant: the visitor is asked before other answers are changed and before the cart.
 *
 * The caller has checked that the configuration is the visitor's (WebMcpController).
 */
class WebMcpRunner
{
    protected const CHANGES_AT_ONCE = 10;

    public function __construct(
        protected WebMcpTools $tools,
        protected ShortAnswers $answers,
        protected VisitorConfirmations $confirmations,
        protected RuntimeApi $runtimeApi,
        protected ProductStructure $structure,
        protected SelectionPreviews $previews,
        protected CartAccess $cartAccess,
        protected CartEntryTools $cartEntry
    ) {
    }

    /**
     * @param array<array-key, mixed> $input           What the assistant sent
     * @param string                  $confirmationKey From the page, after the visitor agreed
     * @throws Exception What a tool throws; the caller logs it and does not pass it on
     */
    public function run(string $name, array $input, int $cartPositionId, int $productId, string $confirmationKey = ''): WebMcpResult
    {
        $tool = $this->tools->getOf($cartPositionId, $productId)[$name] ?? null;

        // By the list of this moment: a tool the store took out since the page was opened is refused, not only hidden
        if ($tool === null) {
            return $this->refuse('This tool is not available.');
        }

        $call = (string) \json_encode([$name, $input, $cartPositionId]);

        if ($tool['own']) {
            return $this->runStoreTool($tool, $input, $cartPositionId, $productId, $call, $confirmationKey);
        }

        return match ($name) {
            WebMcpTools::GET_CONFIGURATION => $this->getConfiguration($input, $cartPositionId, $productId),
            WebMcpTools::LIST_ANSWERS => $this->listAnswers($input, $cartPositionId, $productId),
            WebMcpTools::CHOOSE_ANSWER => $this->chooseAnswer($input, $cartPositionId, $productId, $call, $confirmationKey),
            WebMcpTools::EXPLAIN_UNAVAILABLE => $this->explain($input, $cartPositionId),
            WebMcpTools::PREVIEW_CHANGE => $this->previewChange($input, $cartPositionId),
            WebMcpTools::ADD_TO_CART => $this->addToCart($cartPositionId, $productId, $call, $confirmationKey),
            default => $this->refuse('This tool is not available.'),
        };
    }

    /**
     * @param array<array-key, mixed> $input
     */
    protected function getConfiguration(array $input, int $cartPositionId, int $productId): WebMcpResult
    {
        $configuration = $this->runtimeApi->run('getConfiguration', ['cartPositionId' => $cartPositionId]);

        if (!isset($configuration['data'])) {
            return new WebMcpResult($this->answers->refusal($configuration));
        }

        return new WebMcpResult($this->answers->configuration(
            $this->structure->read($productId, $cartPositionId),
            Loose::rows($configuration['data']),
            Loose::int($input['offset'] ?? 0)
        ));
    }

    /**
     * @param array<array-key, mixed> $input
     */
    protected function listAnswers(array $input, int $cartPositionId, int $productId): WebMcpResult
    {
        $structure = $this->structure->read($productId, $cartPositionId);

        if (!isset($structure['pages'])) {
            return new WebMcpResult($this->answers->refusal($structure));
        }

        $question = $this->answers->findQuestion($structure, Loose::int($input['question_id'] ?? 0));

        return ($question === null)
            ? $this->refuse('This product has no question with that id. ' . WebMcpTools::GET_CONFIGURATION . ' lists the ids.')
            : new WebMcpResult($this->answers->answers($question, Loose::int($input['offset'] ?? 0)));
    }

    /**
     * @param array<array-key, mixed> $input
     */
    protected function explain(array $input, int $cartPositionId): WebMcpResult
    {
        $explanation = $this->runtimeApi->run('explainQuestion', [
            'cartPositionId' => $cartPositionId,
            'questionId' => Loose::int($input['question_id'] ?? 0),
        ]);

        return new WebMcpResult(isset($explanation['data'])
            ? $this->answers->explanation(Loose::rows($explanation['data']), Loose::int($input['answer_id'] ?? 0))
            : $this->answers->refusal($explanation));
    }

    /**
     * @param array<array-key, mixed> $input
     */
    protected function previewChange(array $input, int $cartPositionId): WebMcpResult
    {
        $changes = [];

        foreach (\array_slice(Loose::rows($input['changes'] ?? null), 0, self::CHANGES_AT_ONCE) as $change) {
            $changes[] = ['question_id' => Loose::int(Loose::at($change, 'question_id')), 'selection' => $this->getAnswer(Loose::rows($change))];
        }

        if (!$changes) {
            return $this->refuse('Name at least one change: {"changes": [{"question_id": 1, "answer": "2"}]}.');
        }

        foreach ($changes as $change) {
            $problem = $this->getFormProblem($change['question_id'], $change['selection']);

            if ($problem !== '') {
                return $this->refuse($problem);
            }
        }

        $preview = $this->previews->preview(['changes' => $changes], $cartPositionId);

        return new WebMcpResult(isset($preview['effects']) ? $this->answers->preview($preview) : $this->answers->refusal($preview));
    }

    /**
     * @param array<array-key, mixed> $input
     */
    protected function chooseAnswer(array $input, int $cartPositionId, int $productId, string $call, string $confirmationKey): WebMcpResult
    {
        $questionId = Loose::int($input['question_id'] ?? 0);
        $selection = $this->getAnswer($input);
        $structure = $this->structure->read($productId, $cartPositionId);

        if (!isset($structure['pages'])) {
            return new WebMcpResult($this->answers->refusal($structure));
        }

        $question = $this->answers->findQuestion($structure, $questionId);
        $problem = $this->getQuestionProblem($question) ?: $this->getFormProblem($questionId, $selection);

        if ($problem !== '') {
            return $this->refuse($problem);
        }

        // What it would do to the other answers. The engine asks by itself only where the product is set to; an
        // assistant is not to change what the visitor chose without them knowing, whatever the product says.
        $preview = $this->previews->preview(['question_id' => $questionId, 'selection' => $selection], $cartPositionId);

        if (!isset($preview['effects'])) {
            return new WebMcpResult($this->answers->refusal($preview));
        }

        // A choice the rules forbid is refused before anybody is asked: nobody can agree to it
        $refused = Loose::at($this->answers->preview($preview), 'refused', 0, 'reason');

        if ($refused !== null) {
            return $this->refuse(Loose::text($refused) . ' ' . WebMcpTools::EXPLAIN_UNAVAILABLE . ' says why.');
        }

        $consequences = $this->getConsequences(Loose::rows($preview['effects']), $questionId);
        $params = ['cartPositionId' => $cartPositionId, 'questionId' => $questionId, 'selection' => $selection];

        if ($consequences) {
            $text = $this->getChangeText($question ?? [], $preview, $consequences);

            if (!$this->confirmations->take($confirmationKey, $call, $text)) {
                return $this->ask($call, $text);
            }

            $params['confirmed'] = 1;
        }

        $response = $this->runtimeApi->run('setSelection', $params);
        $data = Loose::rows($response['data'] ?? null);

        // The engine wants the visitor's word although the preview saw nothing
        if (!empty($data['needsConfirmation'])) {
            $text = $this->answers->text($data['confirmationText'] ?? '');

            if (!$this->confirmations->take($confirmationKey, $call, $text)) {
                return $this->ask($call, $text);
            }

            $response = $this->runtimeApi->run('setSelection', $params + ['confirmed' => 1]);
            $data = Loose::rows($response['data'] ?? null);
        }

        if (empty($data['accepted'])) {
            return new WebMcpResult($this->answers->refusal($response));
        }

        return new WebMcpResult($this->getChangeAnswer($structure, $questionId, $data), page: ['refresh' => true]);
    }

    protected function addToCart(int $cartPositionId, int $productId, string $call, string $confirmationKey): WebMcpResult
    {
        $configuration = $this->runtimeApi->run('getConfiguration', ['cartPositionId' => $cartPositionId]);

        if (!isset($configuration['data'])) {
            return new WebMcpResult($this->answers->refusal($configuration));
        }

        // Before the visitor is asked: nobody should agree to something that then does not work
        if (!$this->cartAccess->isOpen($productId)) {
            return $this->refuse($this->cartAccess->getRefusal($productId));
        }

        $state = $this->answers->state(Loose::rows($configuration['data']));

        if (!$state['complete']) {
            return new WebMcpResult(['error' => 'Not added: required questions are still open.', 'open' => $state['open'] ?? []]);
        }

        $title = $this->answers->text(Loose::at($this->structure->read($productId, $cartPositionId), 'product', 'title'));
        $price = Loose::text($state['price'] ?? '');
        $text = ($price !== '')
            ? $this->sentence('WEBMCP_CONFIRM_CART_PRICE', 'The assistant in your browser wants to put “%1$s” into your cart as it is configured now, for %2$s.', $title, $price)
            : $this->sentence('WEBMCP_CONFIRM_CART', 'The assistant in your browser wants to put “%1$s” into your cart as it is configured now.', $title);

        if (!$this->confirmations->take($confirmationKey, $call, $text)) {
            return $this->ask($call, $text);
        }

        $turn = new stdClass();
        $result = $this->cartEntry->addToCart([], $cartPositionId, $productId, $turn, 'configurator');

        if (empty($result['success'])) {
            return $this->refuse($this->answers->text($result['error'] ?? 'Not added.'));
        }

        $page = [];

        foreach (Collector::rows($turn, 'uiCommands') as $command) {
            if (Loose::at($command, 'command') === 'submitHostCart') {
                $page['hostCartFields'] = \is_array($command) ? ($command['fields'] ?? new stdClass()) : new stdClass();
            }
        }

        if (!$page) {
            $page['redirectUrl'] = Loose::text($turn->redirectUrl ?? '');
        }

        return new WebMcpResult(['done' => true, 'note' => 'The page now opens the cart. Nothing is ordered; the visitor goes on from there.'], page: $page);
    }

    /**
     * A tool of the store. One that changes something asks the visitor first, like ours.
     *
     * @param array{name: string, title: string, description: string, inputSchema: array<array-key, mixed>, effect: string, own: bool} $tool
     * @param array<array-key, mixed>                                                                                                  $input
     */
    protected function runStoreTool(array $tool, array $input, int $cartPositionId, int $productId, string $call, string $confirmationKey): WebMcpResult
    {
        if ($tool['effect'] !== WebMcpTools::EFFECT_NONE) {
            $text = $this->sentence('WEBMCP_CONFIRM_STORE_TOOL', 'The assistant in your browser wants to do this for you: %1$s.', $this->answers->text($tool['title']));

            if (!$this->confirmations->take($confirmationKey, $call, $text)) {
                return $this->ask($call, $text);
            }
        }

        $result = $this->callStoreTool($tool['name'], $input, $this->tools->getContext($cartPositionId, $productId));
        $page = [];

        if (!empty($result['refreshConfiguration'])) {
            $page['refresh'] = true;
        }

        if (Loose::text($result['openUrl'] ?? '') !== '') {
            $page['redirectUrl'] = Loose::text($result['openUrl'] ?? '');
        }

        unset($result['refreshConfiguration'], $result['openUrl'], $result['configurationGone']);

        return new WebMcpResult($result, page: $page);
    }

    /**
     * @param array<array-key, mixed>|null $question
     * @return string Why the assistant cannot answer this question; '' when it can
     */
    protected function getQuestionProblem(?array $question): string
    {
        if ($question === null) {
            return 'This product has no question with that id. ' . WebMcpTools::GET_CONFIGURATION . ' lists the ids.';
        }

        if (($question['applies'] ?? true) === false) {
            return 'This question is not asked with the current answers. ' . WebMcpTools::EXPLAIN_UNAVAILABLE . ' says why.';
        }

        if (($question['takesSelection'] ?? true) === false) {
            return 'This question only shows something. There is nothing to answer.';
        }

        return (Loose::text($question['type'] ?? null) === 'upload') ? 'This question takes a file. Only the visitor can add it, on the page.' : '';
    }

    /**
     * @param array<array-key, mixed> $effects
     * @param int                     $questionId The question being answered: what happens to it is no consequence
     * @return list<string> What would happen to other answers, in the visitor's language
     */
    protected function getConsequences(array $effects, int $questionId): array
    {
        $sentences = [];

        foreach (Loose::rows($effects['wouldClear'] ?? null) as $effect) {
            if (Loose::int(Loose::at($effect, 'questionId')) === $questionId) {
                continue;
            }

            $sentences[] = $this->sentence(
                'WEBMCP_CONFIRM_CLEARED',
                '“%1$s”: “%2$s” is removed.',
                $this->answers->text(Loose::at($effect, 'questionTitle')),
                $this->answers->text(Loose::at($effect, 'currentValue'))
            );
        }

        foreach (Loose::rows($effects['wouldReplace'] ?? null) as $effect) {
            if (Loose::int(Loose::at($effect, 'questionId')) === $questionId) {
                continue;
            }

            $sentences[] = $this->sentence(
                'WEBMCP_CONFIRM_REPLACED',
                '“%1$s”: “%2$s” becomes “%3$s”.',
                $this->answers->text(Loose::at($effect, 'questionTitle')),
                $this->answers->text(Loose::at($effect, 'currentValue')),
                $this->answers->text(Loose::at($effect, 'newValue'))
            );
        }

        return $sentences;
    }

    /**
     * @param array<array-key, mixed> $question
     * @param array<array-key, mixed> $preview
     * @param list<string>            $consequences
     */
    protected function getChangeText(array $question, array $preview, array $consequences): string
    {
        $change = Loose::rows(Loose::at($preview, 'changes', 0) ?? $preview);
        $title = $this->answers->text($question['title'] ?? null);
        $value = $this->answers->text($change['outputValue'] ?? null);

        $lead = ($value !== '')
            ? $this->sentence('WEBMCP_CONFIRM_CHOOSE', 'The assistant in your browser wants to choose “%1$s” for “%2$s”. This changes other answers too:', $value, $title)
            : $this->sentence('WEBMCP_CONFIRM_CLEAR', 'The assistant in your browser wants to clear your answer for “%1$s”. This changes other answers too:', $title);

        return $lead . ' ' . \implode(' ', $consequences);
    }

    /**
     * @param array<array-key, mixed> $structure The product before the change
     * @param array<array-key, mixed> $data      setSelection's answer
     * @return array<string, mixed>
     */
    protected function getChangeAnswer(array $structure, int $questionId, array $data): array
    {
        $also = [];

        foreach (['applied', 'cleared'] as $kind) {
            foreach (Loose::rows(Loose::at($data, 'autoChanges', $kind)) as $change) {
                $id = Loose::int(Loose::at($change, 'questionId'));

                if ($id !== $questionId) {
                    $also[] = [
                        'question_id' => $id,
                        'question' => $this->answers->text($this->answers->findQuestion($structure, $id)['title'] ?? null),
                        'answer' => ($kind === 'applied') ? $this->answers->text(Loose::at($change, 'outputValue')) : null,
                    ];
                }
            }
        }

        $value = $this->answers->text(Loose::at($data, 'question', 'outputValue'));

        return ['done' => true, 'question_id' => $questionId, 'answer' => ($value !== '') ? $value : null]
            + ($also ? ['also_changed' => $also] : [])
            + $this->answers->state($data);
    }

    protected function ask(string $call, string $text): WebMcpResult
    {
        return new WebMcpResult([], $text, $this->confirmations->ask($call, $text));
    }

    protected function refuse(string $why): WebMcpResult
    {
        return new WebMcpResult(['error' => $why]);
    }

    /**
     * @param array<array-key, mixed> $input
     */
    protected function getAnswer(array $input): string
    {
        $answer = $input['answer'] ?? '';

        return \is_scalar($answer) ? \trim(Loose::text($answer)) : (string) \json_encode($answer);
    }

    protected function getFormProblem(int $questionId, string $selection): string
    {
        return Loose::text(ConfigboxStorefrontMcpHelper::getSelectionProblem($questionId, $selection));
    }

    /**
     * @param array<array-key, mixed> $input
     * @param array<string, mixed>    $context
     * @return array<array-key, mixed>
     */
    protected function callStoreTool(string $name, array $input, array $context): array
    {
        return Loose::rows(ConfigboxCustomToolsHelper::run($name, $input, $context));
    }

    protected function sentence(string $key, string $default, string ...$values): string
    {
        return \vsprintf(Loose::text(KText::_($key, $default)), $values);
    }
}
