<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Conversation;

use Exception;
use KLog;
use KText;
use Rovexo\CbxCore\Assistant\Advisor\Replies\ChangeClaimChecks;
use Rovexo\CbxCore\Assistant\Advisor\Replies\ChoiceListChecks;
use Rovexo\CbxCore\Assistant\Advisor\Replies\CodeChecks;
use Rovexo\CbxCore\Assistant\Advisor\Replies\MoneyFigureChecks;
use Rovexo\CbxCore\Assistant\Advisor\Replies\ReplyAssembly;
use Rovexo\CbxCore\Assistant\Advisor\Replies\RuleClaimChecks;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Collector;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Loose;
use Rovexo\CbxCore\Assistant\Advisor\Tools\RuntimeApi;
use Rovexo\CbxCore\Framework\Database\Database;
use stdClass;

/**
 * The reply the visitor gets, made of what the model said in the rounds of a turn: joined, cleaned, and checked
 * against what the turn really did and what the store's data really holds.
 *
 * The checks run in a fixed order (finish()): each takes the reply the one before it left.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Conversation\ReplyFinishing`, or one of the
 * checks under `CbxCustom\Assistant\Advisor\Replies\`.
 */
class ReplyFinishing
{
    public function __construct(
        protected ReplyAssembly $assembly,
        protected ChangeClaimChecks $changeClaims,
        protected CodeChecks $codes,
        protected MoneyFigureChecks $moneyFigures,
        protected ChoiceListChecks $choiceLists,
        protected RuleClaimChecks $ruleClaims,
        protected SelectionSnapshots $snapshots,
        protected RuntimeApi $runtimeApi,
        protected Database $database
    ) {
    }

    /**
     * Makes the reply. It stands in the trace's `reply` after every step, so that the journal has it as far as it
     * came when a check fails.
     *
     * @param list<string>            $spoken         What the model said, one entry per round that produced text
     * @param array<string, mixed>    $payload        The request as it stands after the rounds (system, messages)
     * @param array<array-key, mixed> $toolResults    Every tool result of the turn, as the model got it
     * @param int                     $cartPositionId The configuration in hand; 0 where there is none
     * @param int                     $productId      The product in hand; 0 where there is none
     * @param bool                    $isCatalog      Whether this is the product finder
     * @param stdClass                $turn           The turn's collector
     * @param array<array-key, mixed> $selectedBefore Question id => its selection before the turn
     * @param TurnTrace               $trace          Gets the reply
     * @return string The reply
     * @throws Exception What a check throws
     */
    public function finish(array $spoken, array $payload, array $toolResults, int $cartPositionId, int $productId, bool $isCatalog, stdClass $turn, array $selectedBefore, TurnTrace $trace): string
    {
        // The reply is everything spoken, not the last thing spoken: a part that a later part repeats word for
        // word is dropped by the assembly
        $trace->reply = $this->assembly->plain($this->assembly->sanitizeLinks($this->assembly->normalizeLinks($this->assembly->assemble($spoken))));

        foreach (Collector::rows($turn, 'actions') as $action) {
            if (Loose::at($action, 'action') === 'open_configurator') {
                $trace->reply = $this->assembly->dropOpenOffer($trace->reply);

                break;
            }
        }

        $positionAfter = $turn->rebindCartPositionId ? Loose::int($turn->rebindCartPositionId) : $cartPositionId;

        // What the reply says was done is what was done: a claimed change the configuration does not have is
        // corrected, and a question offering what the turn already did goes
        if (!$isCatalog && $cartPositionId && $productId) {
            $selectedAfter = ($turn->stateChanged || $positionAfter !== $cartPositionId) ? $this->snapshots->getSelectedAnswers($positionAfter) : $selectedBefore;
            $trace->reply = $this->changeClaims->check($trace->reply, $productId, $selectedAfter);
            $trace->reply = $this->changeClaims->dropAskedAndDone($trace->reply, $productId, $selectedBefore, $selectedAfter);
        }

        // The products the reply can speak of: the configurator's, or those the finder's turn read or opened
        $replyProducts = $productId ? [$productId] : \array_slice(Collector::rows($turn, 'productsDiscussed'), 0, 3);

        // A grade or class the store's data does not have is not said
        $trace->reply = $this->codes->dropInvented($trace->reply, $replyProducts, Collector::rows($turn, 'visitorTexts'));

        // A code given another answer's meaning ("IP66 - Spritzwasserschutz", IP54's) gets its own back
        foreach ($replyProducts as $replyProductId) {
            $trace->reply = $this->codes->correctLabels($trace->reply, Loose::int($replyProductId));
        }

        // An amount of money the turn's data does not hold is not said; the configuration after the turn counts
        $figureContext = Loose::text(\json_encode([$payload['system'] ?? null, $payload['messages'] ?? null], JSON_UNESCAPED_UNICODE));

        if (!$isCatalog && $cartPositionId) {
            try {
                $figureContext .= Loose::text(\json_encode($this->runtimeApi->run('getConfiguration', ['cartPositionId' => $positionAfter]), JSON_UNESCAPED_UNICODE));
            } catch (Exception $e) {
                KLog::log('Chat advisor: the configuration after the turn could not be read for the figures check: '.$e->getMessage(), 'warning');
            }
        }

        $trace->reply = $this->moneyFigures->dropUnfoundFigures($trace->reply, \array_map(Loose::text(...), $toolResults), $figureContext);

        // A list of a question's answers that leaves out one no rule restricts gets it
        foreach ($replyProducts as $replyProductId) {
            $trace->reply = $this->choiceLists->complete($trace->reply, Loose::int($replyProductId));
        }

        // A restriction said with some of its alternatives left out gets them all
        foreach ($replyProducts as $replyProductId) {
            $trace->reply = $this->ruleClaims->complete($trace->reply, Loose::int($replyProductId));
        }

        if (\trim($trace->reply) === '') {
            $trace->reply = KText::_('The advisor could not produce an answer this time. Please try again.');
        }

        return $trace->reply;
    }

    /**
     * A selection the visitor cannot SEE is a selection they do not believe (the changed question sat on another
     * page while the refresh only showed the one on screen). When the assistant asked for no navigation itself,
     * the panel is pointed at what it changed.
     *
     * @param stdClass $turn The turn's collector: gets the command
     */
    public function pointAtTheChange(stdClass $turn): void
    {
        if (!$turn->lastChangedQuestionId || \count(Collector::rows($turn, 'uiCommands'))) {
            return;
        }

        $questionId = Loose::int($turn->lastChangedQuestionId);

        Collector::add($turn, 'uiCommands', [
            'command' => 'scrollToQuestion',
            'questionId' => $questionId,
            'pageId' => (int) $this->database->getValue('SELECT `page_id` FROM `#__cbx_questions` WHERE `id` = '.$questionId),
        ]);
    }
}
