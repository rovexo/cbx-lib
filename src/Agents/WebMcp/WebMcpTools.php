<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\WebMcp;

use ConfigboxCustomToolsHelper;
use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Loose;
use Rovexo\CbxCore\Assistant\Advisor\ToolSet\StoreToolDefinitions;
use stdClass;
use Throwable;

/**
 * The tools the configurator page offers to the assistant in the visitor's browser: ours, then the store's own.
 *
 * There are none for quotes, orders, payment, addresses, account data or uploads, on purpose: the assistant gets as
 * far as the cart.
 *
 * A store changes or removes tools with the event `onCbxWebMcpTools(array &$tools, array $context)`, and adds its own
 * with `onConfigboxGetCustomTools`, where a tool names the surface `webmcp`.
 */
class WebMcpTools
{
    public const GET_CONFIGURATION = 'cbx_get_configuration';
    public const LIST_ANSWERS = 'cbx_list_answers';
    public const CHOOSE_ANSWER = 'cbx_choose_answer';
    public const EXPLAIN_UNAVAILABLE = 'cbx_explain_unavailable';
    public const PREVIEW_CHANGE = 'cbx_preview_change';
    public const ADD_TO_CART = 'cbx_add_to_cart';

    /** What a tool does, in the words of the WebMCP draft (ToolEffect) */
    public const EFFECT_NONE = 'none';
    public const EFFECT_MODIFIES = 'modifies';
    public const EFFECT_CONSEQUENTIAL = 'consequential';

    public const SURFACE = 'webmcp';

    /** A store changes or removes tools: `(array &$tools, array $context)` */
    public const EVENT = 'onCbxWebMcpTools';

    public function __construct(protected WebMcpAccess $access, protected StoreToolDefinitions $storeTools)
    {
    }

    /**
     * @return array<string, array{name: string, title: string, description: string, inputSchema: array<array-key, mixed>, effect: string, own: bool}>
     *         By name. `own`: a store's tool, run by ConfigboxCustomToolsHelper
     */
    public function getOf(int $cartPositionId, int $productId): array
    {
        $context = $this->getContext($cartPositionId, $productId);
        $builtIn = $this->getBuiltIn();
        $tools = $builtIn;

        try {
            KenedoObserver::triggerEvent(self::EVENT, [&$tools, $context]);
        } catch (Throwable $e) {
            // The store may have been about to take a tool away: then rather none than one it does not want
            KLog::logException($e);
            $tools = [];
        }

        $offered = [];

        // An observer changes and removes: a name it adds has nothing behind it
        foreach (Loose::rows($tools) as $name => $tool) {
            if (!isset($builtIn[$name])) {
                KLog::log('WebMCP tool "' . $name . '" was added in onCbxWebMcpTools and is left out. A store\'s own tool is declared with onConfigboxGetCustomTools, for the surface "webmcp".', 'warning');
                continue;
            }

            // What a tool does is not the store's to say: name and effect stay ours
            $offered[$name] = [
                'name' => $name,
                'title' => Loose::text(Loose::at($tool, 'title') ?? $builtIn[$name]['title']),
                'description' => Loose::text(Loose::at($tool, 'description') ?? $builtIn[$name]['description']),
                'inputSchema' => Loose::rows(Loose::at($tool, 'inputSchema')) ?: $builtIn[$name]['inputSchema'],
                'effect' => $builtIn[$name]['effect'],
                'own' => false,
            ];
        }

        foreach ($this->getStoreTools($context) as $name => $tool) {
            $name = (string) $name;

            if (isset($builtIn[$name])) {
                continue;
            }

            $offered[$name] = [
                'name' => $name,
                'title' => Loose::text(Loose::at($tool, 'title')),
                'description' => Loose::text(Loose::at($tool, 'description')),
                'inputSchema' => Loose::rows(Loose::at($tool, 'schema')),
                'effect' => empty(Loose::at($tool, 'writes')) ? self::EFFECT_NONE : self::EFFECT_CONSEQUENTIAL,
                'own' => true,
            ];
        }

        return $offered;
    }

    /**
     * @return array<string, mixed> What a store's tool and the event are told: surface, userId, productId, cartPositionId
     */
    public function getContext(int $cartPositionId, int $productId): array
    {
        return $this->storeTools->getContext(self::SURFACE, $cartPositionId, $productId);
    }

    /**
     * Texts for a program, not for a visitor: English, and short (browsers show an assistant 500 characters per tool
     * and 150 per input).
     *
     * @return array<string, array{name: string, title: string, description: string, inputSchema: array<array-key, mixed>, effect: string, own: bool}>
     */
    protected function getBuiltIn(): array
    {
        $question = ['type' => 'integer', 'description' => 'The question\'s id, from cbx_get_configuration.'];
        $value = ['type' => 'string', 'description' => 'An answer\'s id, or a value in the format cbx_list_answers names. Empty clears the answer.'];

        $tools = [
            $this->describe(
                self::GET_CONFIGURATION,
                'Read the configuration',
                'Reads the product configuration on this page: its questions with their ids and current answers, which required questions are still open, and the price if the visitor may see it. Start here.',
                ['offset' => ['type' => 'integer', 'description' => 'Skip this many questions; only when the last answer said there are more.']],
                [],
                self::EFFECT_NONE
            ),
            $this->describe(
                self::LIST_ANSWERS,
                'List the answers of a question',
                'Lists what a question accepts: its answers with ids, surcharges and whether each can be chosen now, or the format of a value to enter.',
                ['question_id' => $question, 'offset' => ['type' => 'integer', 'description' => 'Skip this many answers; only when the last answer said there are more.']],
                ['question_id'],
                self::EFFECT_NONE
            ),
            $this->describe(
                self::CHOOSE_ANSWER,
                'Choose or clear an answer',
                'Answers one question on the page; the visitor sees it at once. If it would change or clear other answers, the page asks the visitor first and nothing changes when they decline. Returns what is chosen now, what else changed and the new price.',
                ['question_id' => $question, 'answer' => $value],
                ['question_id', 'answer'],
                self::EFFECT_MODIFIES
            ),
            $this->describe(
                self::EXPLAIN_UNAVAILABLE,
                'Explain why something cannot be chosen',
                'Says why a question is not asked or an answer cannot be chosen right now, and which other answers would have to change.',
                ['question_id' => $question, 'answer_id' => ['type' => 'integer', 'description' => 'One answer\'s id; leave out for the whole question.']],
                ['question_id'],
                self::EFFECT_NONE
            ),
            $this->describe(
                self::PREVIEW_CHANGE,
                'Preview a change',
                'Says what one or several answers together would do, without changing anything: the new price, and which other answers would be cleared or replaced.',
                ['changes' => [
                    'type' => 'array',
                    'description' => 'The answers to try together, 10 at most.',
                    'maxItems' => 10,
                    'items' => ['type' => 'object', 'properties' => ['question_id' => $question, 'answer' => $value], 'required' => ['question_id', 'answer']],
                ]],
                ['changes'],
                self::EFFECT_NONE
            ),
        ];

        if ($this->access->mayUseCart()) {
            $tools[] = $this->describe(
                self::ADD_TO_CART,
                'Add to the cart',
                'Puts the finished configuration into the cart. The page asks the visitor first, then shows the cart. It does not order or pay. Required questions must be answered.',
                [],
                [],
                self::EFFECT_CONSEQUENTIAL
            );
        }

        return \array_column($tools, null, 'name');
    }

    /**
     * @param array<string, mixed> $properties
     * @param list<string>         $required
     * @return array{name: string, title: string, description: string, inputSchema: array<array-key, mixed>, effect: string, own: bool}
     */
    protected function describe(string $name, string $title, string $description, array $properties, array $required, string $effect): array
    {
        $schema = ['type' => 'object', 'properties' => $properties ?: new stdClass()];

        if ($required) {
            $schema['required'] = $required;
        }

        return ['name' => $name, 'title' => $title, 'description' => $description, 'inputSchema' => $schema, 'effect' => $effect, 'own' => false];
    }

    /**
     * @param array<string, mixed> $context
     * @return array<array-key, mixed> The store's tools for this surface and this visitor, by name
     */
    protected function getStoreTools(array $context): array
    {
        return ConfigboxCustomToolsHelper::getToolsForSurface($context);
    }
}
