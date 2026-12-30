<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Briefing;

use Exception;
use Rovexo\CbxCore\Assistant\Advisor\Conversation\SelectionSnapshots;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The configuration half of a turn's payload on the configurator and the cart: the selections of the position
 * as lines, the note that is put beside the visitor's message, and the system blocks.
 *
 * The selections are read ONCE per turn and go into both the note and the live block, so the two cannot
 * disagree. get() is the seam the tests and the test automation read a turn's briefing through.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Briefing\TurnBriefing` in
 * `<customization>/src/Assistant/Advisor/Briefing/`.
 */
class TurnBriefing
{
    public function __construct(
        protected ConfiguratorBriefing $briefing,
        protected SelectionSnapshots $snapshots
    ) {
    }

    /**
     * What a turn tells the model about the configuration, as texts.
     *
     * @return array{selections: array<array-key, mixed>, messageNote: string, system: list<string>}
     * @throws Exception When the runtime API refuses the product's structure
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getTurnBriefing')]
    public function get(int $productId, int $cartPositionId): array
    {
        $context = $this->buildContext($productId, $cartPositionId);

        $system = [];

        foreach ($context['systemBlocks'] as $block) {
            $system[] = LooseValue::text($block['text'] ?? null);
        }

        return [
            'selections' => $context['selections'],
            'messageNote' => $context['messageNote'],
            'system' => $system,
        ];
    }

    /**
     * @return array{selections: array<array-key, mixed>, messageNote: string, systemBlocks: list<array<string, mixed>>}
     * @throws Exception When the runtime API refuses the product's structure
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::buildTurnContext')]
    public function buildContext(int $productId, int $cartPositionId): array
    {
        $selections = $this->snapshots->getSummary($cartPositionId);

        return [
            'selections' => $selections,
            'messageNote' => $this->buildConfigurationNote($selections),
            'systemBlocks' => $this->briefing->build($productId, $cartPositionId, $selections),
        ];
    }

    /**
     * @param array<array-key, mixed> $selectionLines The selections of the position, one line each
     * @return string The note that follows the visitor's message: what is selected at this moment
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::buildConfigurationNote')]
    public function buildConfigurationNote(array $selectionLines): string
    {
        return "\n\n[CURRENT CONFIGURATION at the moment of this message - the visitor may have clicked in "
            ."the page since anything said earlier. THIS is what is selected now:\n"
            .(count($selectionLines) ? \implode("\n", \array_map(LooseValue::text(...), $selectionLines)) : '(nothing selected)')
            .']';
    }
}
