<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use stdClass;

/**
 * The chooser of cart lines: one button per line, with labels that tell the lines apart.
 */
class CartLineChooser
{
    public function __construct(protected CartLines $cartLines)
    {
    }

    /**
     * The line a mutating cart tool should act on - or the chooser, when that is not decided.
     *
     * AMBIGUITY IS REFUSED BY THE SERVER, NOT DISCOURAGED IN THE PROMPT. Telling the model to ask
     * when an instruction fits two lines does not hold: measured on a two-line cart, "take the
     * fixture product out of my basket" went straight to remove_cart_line on the bound line about
     * half the time, even with the lines listed in the message and the rule stated next to them. It
     * is the same finding the confirmation guard rests on - wording moves the odds, a mechanism
     * settles them - and here the cost of guessing is a line the visitor never pointed at, deleted
     * with its configuration.
     *
     * So: in a cart with more than one line, a mutating tool that does NOT name a line does not act.
     * It answers with the choices and puts the buttons on screen, and the visitor decides. A model
     * that genuinely knows which line is meant says so explicitly - the id of the conversation's own
     * line is in the message it was given - and is not slowed down at all.
     *
     * @param array<array-key, mixed> $input          Tool input
     * @param int                     $cartPositionId The conversation's own line
     * @param stdClass|null           $turn           The turn's collector (asked for only when the chooser is offered)
     * @return array{positionId: int, response: array<array-key, mixed>|null} response non-null means: do not act
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::requireUnambiguousLine')]
    public function requireUnambiguousLine(array $input, int $cartPositionId, ?stdClass $turn): array
    {
        $named = isset($input['cart_position_id']) && Loose::int($input['cart_position_id']);

        if (!$named) {
            $lines = $this->cartLines->get($cartPositionId);

            if (\count($lines) > 1) {
                return [
                    'positionId' => 0,
                    'response' => $this->offer($lines, [], $turn, 'ambiguous-line'),
                ];
            }

            return ['positionId' => $cartPositionId, 'response' => null];
        }

        $target = $this->cartLines->resolveTarget($input, $cartPositionId);

        if (!$target) {
            return ['positionId' => 0, 'response' => $this->cartLines->unknownLine(Loose::int($input['cart_position_id'] ?? null))];
        }

        return ['positionId' => $target, 'response' => null];
    }

    /**
     * Puts one button per cart line on screen and hands the model the label => id mapping.
     *
     * Shared by `ask_which_cart_line` (the model asking on purpose) and the ambiguity refusal above
     * (the server asking on its behalf), so the visitor sees the same thing either way.
     *
     * @param array<array-key, mixed> $allLines Projected cart positions
     * @param array<array-key, mixed> $onlyIds  The lines to offer (whole numbers); all when empty
     * @param stdClass|null           $turn     The turn's collector
     * @param string                  $outcome  What to journal this as
     * @return array<string, mixed> The tool result
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::offerCartLineChoice')]
    public function offer(array $allLines, array $onlyIds, ?stdClass $turn, string $outcome): array
    {
        // The ordinal is the line's row on the CART PAGE, so it is taken before any filtering: if the
        // model asks about two of five lines, "line 4" still means the fourth row the visitor can see.
        $ordinals = [];
        $position = 0;
        foreach ($allLines as $line) {
            $ordinals[Loose::int(Loose::at($line, 'cartPositionId'))] = ++$position;
        }

        $candidates = [];
        foreach ($allLines as $line) {
            if (!\count($onlyIds) || \in_array(Loose::int(Loose::at($line, 'cartPositionId')), $onlyIds, true)) {
                $candidates[] = $line;
            }
        }

        // The panel is 360px wide and these are pills; past five the row is a wall.
        $candidates = \array_slice($candidates, 0, 5);

        $labels = $this->qualifyLabels($candidates, $ordinals);

        $choices = [];
        foreach ($candidates as $index => $line) {
            $lineId = Loose::int(Loose::at($line, 'cartPositionId'));
            $choices[] = [
                'cartPositionId' => $lineId,
                'label' => $labels[$index],
                'cartRow' => $ordinals[$lineId],
            ];
        }

        $turn = Collector::need($turn);
        $turn->quickReplies = $labels;
        Collector::add($turn, 'actions', [
            'action' => 'ask_which_cart_line',
            'accepted' => true,
            'outcome' => $outcome . ' (' . \count($labels) . ' offered)',
            // WHAT WAS OFFERED, kept for the NEXT turn. A turn is rebuilt from the visible transcript
            // alone - the tool results of earlier turns are not replayed - so without this the
            // label => id mapping is gone by the time the visitor answers, and the model asks the
            // same question again. Watched it do exactly that: offered two lines, the visitor tapped
            // one, and it offered the same two again.
            'payload' => ['choices' => $choices],
        ]);

        return [
            'ok' => false,
            'needsLineChoice' => true,
            'choices' => $choices,
            'note' => 'NOTHING WAS CHANGED. The cart holds more than one line and the call did not say '
                . 'which, so the visitor has been offered one button per line. Ask them which one in your reply too - '
                . 'the buttons are a shortcut, not the message. Refer to the lines the way the buttons do (and by their '
                . 'cartRow if you need to number them) - never by cartPositionId, which means nothing to them. When they '
                . 'answer, match it to a label above and call again with that cartPositionId. This is not a fault; do '
                . 'not apologise for it or file it.',
        ];
    }

    /**
     * Labels for a set of cart lines, each one distinguishable from the others.
     *
     * TWO LINES OF THE SAME PRODUCT READ IDENTICALLY, and two identical buttons are worse than none:
     * the visitor cannot tell them apart, and neither can the model when the answer comes back. So a
     * colliding label is qualified - BOTH sides of it, because "Bike" next to "Bike — € 119.00"
     * still leaves the first one unexplained.
     *
     * Price first: it is what the cart page shows and what a visitor recognises. When the prices
     * match too, the qualifier becomes the ROW NUMBER instead - not the cart position id. The id is
     * a database key; it means nothing to a shopper, and the cart page in front of them is a numbered
     * list, which is the thing they can actually look at.
     *
     * Shared with the removal handshake, which has to name the line it is about to delete in the
     * same words the buttons would have used - a confirmation reading "this line" over a cart of
     * lookalikes asks the visitor to agree to something they cannot see.
     *
     * @param array<array-key, mixed> $candidates Projected cart positions, in cart order
     * @param array<array-key, mixed> $ordinals   cartPositionId => row number on the cart page
     * @return array<array-key, string> Indexed like $candidates
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::qualifyCartLineLabels')]
    public function qualifyLabels(array $candidates, array $ordinals): array
    {
        $labels = [];
        foreach ($candidates as $line) {
            $labels[] = $this->label(Loose::rows($line));
        }

        $counts = \array_count_values($labels);

        $withPrice = [];
        foreach ($candidates as $index => $line) {
            $formatted = Loose::at($line, 'lineTotal', 'formatted');
            $withPrice[$index] = ($counts[$labels[$index]] > 1 && $formatted !== null)
                ? $labels[$index] . ' — ' . Loose::text($formatted)
                : $labels[$index];
        }

        $priceCounts = \array_count_values($withPrice);

        foreach ($candidates as $index => $line) {
            $labels[$index] = ($priceCounts[$withPrice[$index]] > 1)
                ? $labels[$index] . ' (' . KText::sprintf('line %s', $ordinals[Loose::int(Loose::at($line, 'cartPositionId'))] ?? null) . ')'
                : $withPrice[$index];
        }

        return $labels;
    }

    /**
     * How to refer to ONE line so the visitor knows which of theirs it is.
     *
     * @param array<array-key, mixed> $allLines Every line in the cart, in cart order
     * @return string Empty when the line is not in this cart
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::describeCartLine')]
    public function describe(array $allLines, int $positionId): string
    {
        $ordinals = [];
        $position = 0;
        foreach ($allLines as $line) {
            $ordinals[Loose::int(Loose::at($line, 'cartPositionId'))] = ++$position;
        }

        $labels = $this->qualifyLabels($allLines, $ordinals);

        foreach ($allLines as $index => $line) {
            if (Loose::int(Loose::at($line, 'cartPositionId')) === $positionId) {
                return $labels[$index];
            }
        }

        return '';
    }

    /**
     * One short button label for a cart line: what it is, and how many.
     *
     * Built from the line's OWN title rather than from anything the model wrote - a chooser whose
     * buttons the assistant could word itself is a chooser that can offer a line the cart does not
     * have. Kept short because these render as pills in a 360px panel.
     *
     * @param array<array-key, mixed> $line A projected cart position
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::cartLineLabel')]
    public function label(array $line): string
    {
        $title = isset($line['title']) ? \trim(Loose::text($line['title'])) : '';

        if ($title === '') {
            $title = 'Line ' . Loose::int($line['cartPositionId'] ?? null);
        }

        if (\mb_strlen($title) > 34) {
            $title = \mb_substr($title, 0, 33) . '…';
        }

        $quantity = isset($line['quantity']) ? Loose::int($line['quantity']) : 1;

        return ($quantity > 1) ? $title . ' (' . $quantity . '×)' : $title;
    }
}
