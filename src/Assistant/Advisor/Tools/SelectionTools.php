<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxStorefrontCatalogHelper;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Journal\PendingQuestions;
use stdClass;

/**
 * The tools that read and change the configuration in hand: get_configuration, set_selection, explain_question.
 */
class SelectionTools
{
    public function __construct(
        protected RuntimeApi $runtimeApi,
        protected ConfigurationSkus $configurationSkus,
        protected StatedSizes $statedSizes,
        protected UnneededExtras $unneededExtras,
        protected SelectionPreviews $selectionPreviews,
        protected AnswerFacts $answerFacts,
        protected PendingQuestions $pendingQuestions
    ) {
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function getConfiguration(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $response = $this->runtimeApi->run('getConfiguration', [
            'cartPositionId' => $cartPositionId,
        ]);

        $state = $this->configurationSkus->add(Loose::rows($this->runtimeApi->project($response)), $cartPositionId);

        // The picture of the configuration, when asked for - the same one an AI agent gets.
        if (!empty($input['include_image'])) {
            $image = $this->getConfigurationImage($cartPositionId);
            if ($image) {
                $state['image'] = $image;
            } else {
                $state['imageNote'] = 'This product has no picture that follows the configuration.';
            }
        }

        return $state;
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function setSelection(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $questionId = isset($input['question_id']) ? Loose::int($input['question_id']) : 0;
        $selection = isset($input['selection']) ? Loose::text($input['selection']) : '';

        $params = [
            'cartPositionId' => $cartPositionId,
            'questionId' => $questionId,
            'selection' => $selection,
        ];

        // THE CONFIRMATION GUARD. A question set to "Let the customer confirm the change"
        // (behavior_on_changes = confirm) must be confirmed BY THE CUSTOMER before the system
        // applies it. The engine enforces that through needsConfirmation, but the flag that
        // lifts it travels in the tool input - so an over-eager assistant could set it in the
        // SAME turn it was told to, and the customer would never have been asked. The flag is
        // therefore only forwarded when this exact question+selection was presented for
        // confirmation in an EARLIER turn of this conversation, which is the only way the
        // visitor can have seen the question and answered it.
        if (!empty($input['confirmed'])) {
            if ($this->pendingQuestions->hasPendingConfirmation(Loose::int($turn->conversationId ?? null), $questionId, $selection)) {
                $params['confirmed'] = 1;
            } else {
                Collector::add(Collector::need($turn), 'droppedConfirmations', [
                    'tool' => 'set_selection',
                    'questionId' => $questionId,
                    'selection' => $selection,
                ]);
                KLog::log('Chat advisor tried to confirm a change the visitor was never asked about (question '
                    . $questionId . ', selection "' . $selection . '"). The flag was dropped.', 'warning');
            }
        }

        // THE SIZE THE VISITOR NAMED. "Etwa 1 m breit" became 800 mm in a live take (the finder had
        // offered "800 or 1,000 mm"). When the visitor named a size and the question's answers are
        // sizes, a choice that is not the nearest answer to any size they named is held, with the
        // nearest and the ones at or above - the model can still choose it with size_checked.
        if (empty($input['size_checked'])) {
            $sizeCheck = $this->statedSizes->check(Collector::rows($turn, 'visitorTexts'), $questionId, $selection);

            if ($sizeCheck) {
                Collector::add(Collector::need($turn), 'actions', [
                    'action' => 'set_selection', 'questionId' => $questionId, 'selection' => $selection,
                    'previous' => null, 'accepted' => false, 'outcome' => 'not-the-size-named',
                ]);

                return [
                    'ok' => false,
                    'selected' => false,
                    'sizeCheck' => $sizeCheck,
                    'note' => 'NOT SELECTED. The visitor named a size, and this answer is not the nearest one to it (see'
                        . ' sizeCheck). Select the nearest answer, or the smallest at or above when the size is a minimum.'
                        . ' Only when the visitor asked for this very answer, or the size they named was for another'
                        . ' dimension (a height, not this width), call again with size_checked: true.',
                ];
            }
        }

        // NOT NEEDED FOR A RULE THAT IS MET. A paid answer that is one way to meet another answer's rule
        // (the double-lip door for IP66, "stainless steel OR the double-lip door") is held back when the
        // rule is met already and the visitor did not ask for the answer itself - with the reason, so the
        // model can say it or ask. Seen in every live take of the advisor film: asked for a cabinet for a
        // food plant, it chose stainless, IP66 AND the door "required for IP66 with stainless steel".
        if (empty($input['wanted_for_itself'])) {
            $unneeded = $this->unneededExtras->getUnneeded($cartPositionId, $questionId, $selection, false, Collector::rows($turn, 'paidExtras'));

            if ($unneeded) {
                Collector::add(Collector::need($turn), 'actions', [
                    'action' => 'set_selection', 'questionId' => $questionId, 'selection' => $selection,
                    'previous' => null, 'accepted' => false, 'outcome' => 'not-needed',
                ]);

                return [
                    'ok' => false,
                    'selected' => false,
                    'notNeeded' => $unneeded,
                    'note' => 'NOT SELECTED. This answer costs extra and is only one of the ways to meet the rule named in'
                        . ' notNeeded, which the configuration meets already (metBy). Do not tell the visitor it is needed'
                        . ' or required for that. Select it only if the visitor named this answer, or its own description'
                        . ' names the use the visitor stated - then call set_selection again with wanted_for_itself: true.'
                        . ' Otherwise leave it out, or offer it as an option.',
                ];
            }
        }

        $response = $this->runtimeApi->run('setSelection', $params);
        $data = Loose::rows($response['data'] ?? $response);
        $accepted = !empty($data['accepted']);

        if ($accepted) {
            $turn = Collector::need($turn);
            $turn->stateChanged = true;
            $turn->lastChangedQuestionId = $questionId;
        }

        // THE SAME HOLD, WHATEVER THE ORDER. Planned in one round, the door may come before the
        // stainless steel: then the door was still one way to IP66 when it was chosen, and only the
        // stainless steel makes it redundant. So after each selection, this turn's earlier paid
        // extras (chosen without wanted_for_itself) are checked again, and one that a met rule no
        // longer needs is put back to what it was before - and the result says so.
        $undone = [];

        if ($accepted && $turn !== null) {
            $undone = $this->unneededExtras->undo($turn, $cartPositionId, $questionId);

            if (empty($input['wanted_for_itself']) && isset($data['previous']) && \is_array($data['previous'])
                && $this->unneededExtras->isPaidAnswer($questionId, $selection)) {
                if (!isset($turn->paidExtras) || !\is_array($turn->paidExtras)) {
                    $turn->paidExtras = [];
                }

                Collector::add($turn, 'paidExtras', [
                    'questionId' => $questionId,
                    'selection' => $selection,
                    'previous' => isset($data['previous']['selection']) ? Loose::text($data['previous']['selection']) : '',
                ]);
            }
        }

        // WRITE, THEN READ BACK - the tool verifies instead of trusting its own success flag.
        // The advisor's worst failure mode was announcing a change that had not survived the
        // rules pass ("nothing changed man!!"), and no amount of prompt wording fixed it
        // reliably. So the tool result carries the CONFIRMED state: what the question holds
        // now, and what else moved. The assistant cannot claim more than this says. This is
        // the atomic set-and-verify its own journal analysis asked for.
        if ($accepted && $turn !== null) {
            $verified = $this->runtimeApi->run('getConfiguration', ['cartPositionId' => $cartPositionId]);
            $verifiedData = Loose::rows($verified['data'] ?? $verified);

            $confirmedSelection = null;
            $confirmedOutput = '';

            foreach (Loose::rows($verifiedData['selections'] ?? []) as $stored) {
                if (Loose::int(Loose::at($stored, 'questionId')) === $questionId) {
                    $confirmedSelection = Loose::text(Loose::at($stored, 'selection'));
                    $confirmedOutput = Loose::text(Loose::at($stored, 'outputValue'));
                }
            }

            // Matched through the question type, never with === on the raw strings: a
            // type that normalizes on store (canonical JSON) would otherwise read back
            // a different byte sequence and this flag would call a SUCCESSFUL change
            // failed - the exact lie the read-back exists to prevent.
            $stuck = ($confirmedSelection !== null && $this->runtimeApi->selectionsMatch($questionId, $selection, $confirmedSelection));

            $data['verified'] = [
                'selectionNow' => $confirmedSelection,
                'valueNow' => $confirmedOutput,
                'stuck' => $stuck,
                'openQuestions' => $verifiedData['openQuestions'] ?? [],
                'complete' => !empty($verifiedData['complete']),
                'total' => Loose::at($verifiedData, 'price', 'total', 'formatted'),
                // WHAT THE CASCADE OPENED. A choice that unlocks another question is useless to
                // the visitor if nobody says what is now on offer - the journal caught the
                // advisor asking "which horsepower would you like?" without ever listing the
                // options, leaving the customer stuck mid-configuration. So the tool hands the
                // live options over with the confirmation.
                'nowAvailable' => $this->selectionPreviews->getNewlyAvailableOptions($productId, $cartPositionId, $questionId),
                // THE STORE'S OWN WORDS on what was chosen - what to say about it, verbatim. A reply that
                // described stainless 1.4301 with 1.4404's six weeks had the right facts in the catalog,
                // one answer away; here they are next to the choice.
                'storeSays' => $this->answerFacts->get($questionId, $selection),
            ];

            // A selection that did not survive is a FAILED selection, whatever the engine said.
            if (!$stuck) {
                $data['warning'] = 'The value did not stick - re-read the configuration and tell the '
                    . 'visitor what it actually holds. Do NOT report this as done.';
                Collector::add($turn, 'actions', [
                    'action' => 'set_selection', 'questionId' => $questionId,
                    'selection' => $selection, 'previous' => null, 'accepted' => false,
                    'outcome' => 'did-not-stick',
                ]);
            }

            if ($undone) {
                $data['undone'] = $undone;
                $data['undoneNote'] = 'PUT BACK: an extra you selected earlier in this turn is not needed any more, because'
                    . ' this selection meets the rule it was for (see undone). It holds its previous answer again. Do'
                    . ' not say it was selected; offer it as an option at most.';
            }

            $response = isset($response['data']) ? ['data' => $data] : $data;
        }

        $previousSelection = Loose::at($data, 'previous', 'selection');
        $previousOutput = Loose::at($data, 'previous', 'outputValue');
        $questionOutput = Loose::at($data, 'question', 'outputValue');

        // The structured record of what was (attempted to be) selected, for the log.
        Collector::add(Collector::need($turn), 'actions', [
            'action' => 'set_selection',
            'questionId' => $questionId,
            'selection' => $selection,
            'previous' => $previousSelection,
            'previousOutputValue' => ($previousOutput !== null) ? Loose::text($previousOutput) : '',
            'accepted' => $accepted,
            'outcome' => $accepted
                ? (($questionOutput !== null) ? Loose::text($questionOutput) : '')
                : (isset($response['code']) ? Loose::text($response['code']) : (empty($data['needsConfirmation']) ? 'refused' : 'needs-confirmation')),
        ]);

        return Loose::rows($this->runtimeApi->project($response));
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function explainQuestion(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $response = $this->runtimeApi->run('explainQuestion', [
            'cartPositionId' => $cartPositionId,
            'questionId' => isset($input['question_id']) ? Loose::int($input['question_id']) : 0,
        ]);

        return Loose::rows($this->runtimeApi->project($response));
    }

    /**
     * @return mixed The picture that follows the configuration; what is empty for a product without one
     */
    protected function getConfigurationImage(int $cartPositionId): mixed
    {
        return ConfigboxStorefrontCatalogHelper::getConfigurationImage($cartPositionId);
    }
}
