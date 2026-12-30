<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Conversation;

/**
 * What a turn collects about itself for the journal and the diagnostic log: what the model was told, what it
 * did in each round, what it cost and how it ended.
 *
 * An object, because the steps of a turn write to it one after the other and the journal must hold the rounds
 * done so far when a round fails. The journal's services read it as the plain record toArray() gives. It is not
 * the collector the tools write to (that one is a `stdClass`, made by AdvisorTurns).
 *
 * Not a service: AdvisorTurns makes one per turn.
 */
class TurnTrace
{
    /** @var mixed The conversation's reference (CADV-...) */
    public mixed $reference = '';

    public string $pageUrl = '';

    public int $productId = 0;

    public int $cartPositionId = 0;

    /** @var mixed The model, as the settings name it */
    public mixed $model = '';

    /** @var mixed The persona, as the settings name it */
    public mixed $persona = '';

    /** @var mixed The visitor's message, before the notes were added to it */
    public mixed $visitorMessage = '';

    /** @var array<array-key, mixed> The selections before the turn, one line each */
    public array $selectionsBefore = [];

    /** @var list<array<string, mixed>> Each {reasoning, tools: [{name, input, outcome}]}, with planDropped or endedAfterQuickReplies when set */
    public array $rounds = [];

    /** @var array{input: int, output: int} The tokens of all rounds */
    public array $usage = ['input' => 0, 'output' => 0];

    public string $error = '';

    public string $surface = '';

    /** @var string The note of the page that rode with the visitor's message (the cart's without its closing bracket) */
    public string $note = '';

    /** @var list<array{cue: string, cartPositionId: int}> What the server resolved into the note */
    public array $cues = [];

    /**
     * @var string The reply as it stands: the text of the last round that ran, then the reply as far as the
     *             checks have come, at the end the reply the visitor gets
     */
    public string $reply = '';

    /** @var mixed The collector's actions at the end of the turn */
    public mixed $actions = [];

    /** @var mixed The collector's wishes at the end of the turn */
    public mixed $wishes = [];

    /** @var mixed The collector's dropped confirmations at the end of the turn */
    public mixed $droppedConfirmations = [];

    public int $durationMs = 0;

    /** @var array<array-key, mixed> The selections after the turn, one line each */
    public array $selectionsAfter = [];

    /** @var bool Whether the turn has ended: toArray() then gives the six values of the end as well */
    public bool $ended = false;

    /**
     * @return array<string, mixed> The record as the journal's services take it, with its keys in their old order.
     *                              The values of the turn's end (reply, actions, wishes, droppedConfirmations,
     *                              durationMs, selectionsAfter) are in it once the turn has ended.
     */
    public function toArray(): array
    {
        $record = [
            'reference' => $this->reference,
            'pageUrl' => $this->pageUrl,
            'productId' => $this->productId,
            'cartPositionId' => $this->cartPositionId,
            'model' => $this->model,
            'persona' => $this->persona,
            'visitorMessage' => $this->visitorMessage,
            'selectionsBefore' => $this->selectionsBefore,
            'rounds' => $this->rounds,
            'usage' => $this->usage,
            'error' => $this->error,
            'surface' => $this->surface,
            'note' => $this->note,
            'cues' => $this->cues,
        ];

        if ($this->ended) {
            $record['reply'] = $this->reply;
            $record['actions'] = $this->actions;
            $record['wishes'] = $this->wishes;
            $record['droppedConfirmations'] = $this->droppedConfirmations;
            $record['durationMs'] = $this->durationMs;
            $record['selectionsAfter'] = $this->selectionsAfter;
        }

        return $record;
    }
}
