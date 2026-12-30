<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

use Exception;
use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Runs a tool of the screen in front of the administrator and gives what the model reads and what the journal
 * keeps of it.
 *
 * CUSTOMIZING. A name that is none of the component's tools goes to a store's observers:
 * `onConfigboxAssistantScreenTool (string $name, array $input, array|null &$outcome)` - set $outcome to
 * array{text, isError, event?} to answer. What an observer throws as an Exception is the refusal the model reads.
 * The component's own tools never ask the store.
 *
 * A store replaces this class with `CbxCustom\Assistant\BackOffice\Screens\ScreenToolRunner`.
 *
 * @see ScreenToolDefinitions the tools and the event that adds one
 * @see docs/customization/com_configbox_back_office_assistant.md
 */
class ScreenToolRunner
{
    /** The event that runs a tool of the store's own */
    public const EVENT = 'onConfigboxAssistantScreenTool';

    public function __construct(
        protected ScreenPointing $pointing,
        protected ValueProposals $proposals,
        protected StoreWebsite $website,
        protected LegalBasis $legalBasis,
        protected LegalDrafts $legalDrafts
    ) {
    }

    /**
     * @param array<array-key, mixed> $input The tool call's input, as the model sent it
     * @return array{text: string, isError: bool, event: mixed} `event`: the journal row's event_type, detail and
     *               payload (the panel acts on point, propose, scroll, refresh and draft), null for none; from a
     *               store's tool whatever its observer left
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::runTool')]
    public function run(string $name, array $input): array
    {
        try {
            switch ($name) {
                case 'point_at':
                    return $this->pointing->pointAt($input);
                case 'propose_values':
                    return $this->proposals->propose($input);
                case 'read_store_website':
                    return $this->website->read($input);
                case 'read_legal_basis':
                    return $this->legalBasis->read($input);
                case 'draft_text':
                    return $this->legalDrafts->draft($input);
                case 'scroll_screen':
                    return $this->pointing->scroll($input);
                case 'refresh_screen':
                    return $this->refresh();
            }

            $outcome = $this->askStore($name, $input);

            if (\is_array($outcome) && isset($outcome['text'])) {
                return ['text' => LooseInput::text($outcome['text']), 'isError' => !empty($outcome['isError']), 'event' => $outcome['event'] ?? null];
            }

            return ToolOutcomes::refuse('There is no tool "' . $name . '".');
        } catch (Exception $e) {
            return ToolOutcomes::refuse($e->getMessage());
        }
    }

    /**
     * Fires the event that runs a tool of the store's own.
     *
     * @param array<array-key, mixed> $input
     * @return mixed What the observers left as the outcome; null when none answered
     */
    protected function askStore(string $name, array $input): mixed
    {
        $outcome = null;
        KenedoObserver::triggerEvent(self::EVENT, [$name, $input, &$outcome]);

        return $outcome;
    }

    /**
     * refresh_screen: the panel draws what the administrator is looking at again.
     *
     * @return array{text: string, isError: bool, event: array<string, mixed>}
     */
    protected function refresh(): array
    {
        return [
            'text' => 'Their screen shows what is stored now.',
            'isError' => false,
            'event' => [
                'event_type' => 'refresh',
                'detail' => 'Screen drawn again',
                'payload' => ['label' => 'Screen drawn again'],
            ],
        ];
    }
}
