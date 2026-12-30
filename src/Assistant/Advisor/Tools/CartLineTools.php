<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxConfiguratorApiHelper;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Journal\PendingQuestions;
use Rovexo\CbxCore\Framework\Database\Database;
use stdClass;

/**
 * The cart operations: list_cart_lines, ask_which_cart_line, set_cart_quantity, remove_cart_line,
 * copy_cart_line, edit_configuration.
 *
 * Every one of them goes through the CART CONTROLLER's runtime task, never the position
 * model, because that is where the two guards live: the task resolves the position
 * as the visitor's own and refuses a cart whose order has moved on with a 409
 * CART_NOT_EDITABLE. The tools are only advertised when both would pass, so a 409 here
 * means the answer changed under the conversation - which is exactly when the model must
 * be told rather than allowed to claim success.
 *
 * WHICH line they act on is resolved by CartLines::resolveTarget(): the conversation's own
 * unless the model names one, and a named one has to be a line of the SAME cart. So the
 * model can serve "remove the other one" - which is most of why a visitor talks to the
 * assistant on the cart page at all - without being able to reach a line the visitor is
 * not looking at. It learns the ids from list_cart_lines and nowhere else.
 */
class CartLineTools
{
    public function __construct(
        protected RuntimeApi $runtimeApi,
        protected CartLines $cartLines,
        protected CartLineChooser $cartLineChooser,
        protected Database $database,
        protected PendingQuestions $pendingQuestions
    ) {
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function listCartLines(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $lines = $this->cartLines->get($cartPositionId);

        foreach ($lines as $index => $line) {
            // The one thing the projection cannot know: which of these the panel is grounded
            // in. Without it the model cannot tell "this one" from "the other one".
            $line = Loose::rows($line);
            $line['isThisConversation'] = (Loose::int($line['cartPositionId'] ?? null) === $cartPositionId);
            $lines[$index] = $line;
        }

        return ['lines' => \array_values($lines), 'count' => \count($lines)];
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function askWhichCartLine(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $wanted = (isset($input['cart_position_ids']) && \is_array($input['cart_position_ids']))
            ? \array_map(static fn (mixed $id): int => Loose::int($id), $input['cart_position_ids'])
            : [];

        $allLines = $this->cartLines->get($cartPositionId);

        // ASKING HAS TO COST SOMETHING TOO, or it is always the safest move. Naming no line
        // at all used to mean "offer them everything", which made the question free: no
        // thought, no commitment, and the whole cart on screen. Measured against an
        // instruction that pointed at exactly one line, the model took that road anyway -
        // listed the quantities back correctly, then asked which one. Requiring it to name
        // the lines it believes fit is the smallest possible mechanism that makes it look:
        // a model that cannot name two has, by its own reckoning, only found one, and the
        // answer says so and hands it back.
        if (\count($wanted) < 2) {
            return [
                'ok' => false,
                'error' => 'Say which lines you are choosing between: cart_position_ids needs at least two of them. '
                    . 'If only ONE line fits what the visitor said, that is not a question - it is the answer, so act '
                    . 'on that line instead of asking them to repeat themselves. Call list_cart_lines if you need to '
                    . 'see what is there.',
            ];
        }

        $offerable = 0;
        foreach ($allLines as $line) {
            if (\in_array(Loose::int(Loose::at($line, 'cartPositionId')), $wanted, true)) {
                $offerable++;
            }
        }

        if ($offerable < 2) {
            return [
                'ok' => false,
                'error' => 'There is nothing to choose between - fewer than two of those lines are in the cart. '
                    . 'Act on the line this conversation is about, or call list_cart_lines to see what there is.',
            ];
        }

        $offer = $this->cartLineChooser->offer($allLines, $wanted, $turn, 'asked');

        // Asked ON PURPOSE rather than refused: same buttons, but the model chose to ask, so
        // the answer says so instead of explaining that nothing happened.
        $offer['ok'] = true;
        $offer['note'] = 'The visitor sees one button per line and their tap arrives as that exact label, so '
            . 'match their answer to a label above and use its cartPositionId. Ask the question in your reply '
            . 'as well - the buttons are a shortcut, not the message. Refer to the lines the way the buttons do '
            . '(and by their cartRow if you need to number them) - never by cartPositionId.';

        return $offer;
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function setCartQuantity(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $resolved = $this->cartLineChooser->requireUnambiguousLine($input, $cartPositionId, $turn);

        if ($resolved['response'] !== null) {
            return $resolved['response'];
        }

        $targetPositionId = $resolved['positionId'];
        $quantity = isset($input['quantity']) ? Loose::int($input['quantity']) : 0;

        $response = $this->runtimeApi->run('setCartPositionQuantity', [
            'cartPositionId' => $targetPositionId,
            'quantity' => $quantity,
        ], 'cart');

        $accepted = isset($response['data']);

        $turn = Collector::need($turn);

        if ($accepted) {
            $turn->cartChanged = true;
        }

        Collector::add($turn, 'actions', [
            'action' => 'set_cart_quantity',
            'accepted' => $accepted,
            'outcome' => $accepted ? 'quantity ' . $quantity : $this->runtimeApi->problemOutcome($response),
            'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
        ]);

        return Loose::rows($this->runtimeApi->project($response));
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function removeCartLine(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $resolved = $this->cartLineChooser->requireUnambiguousLine($input, $cartPositionId, $turn);

        if ($resolved['response'] !== null) {
            return $resolved['response'];
        }

        $targetPositionId = $resolved['positionId'];

        // SAME SHAPE AS THE SELECTION CONFIRMATION GUARD, for the same reason. Removing is
        // the one tool here with no undo - the selections go with the line - so the visitor
        // has to have been asked, and "asked" means in an EARLIER turn. A confirmed flag
        // arriving in the turn the model was first told to remove something proves nothing:
        // the visitor cannot have answered a question that had not been put to them yet.
        //
        // THE CONFIRMATION IS PER LINE. Now that the model can name one, a yes about the
        // racing bike must not authorise deleting the touring bike: the pending confirmation
        // is looked up for THIS position, so each line is asked about on its own.
        $confirmed = false;

        if (!empty($input['confirmed'])) {
            if ($this->pendingQuestions->hasPendingActionConfirmation(Loose::int($turn->conversationId ?? null), 'remove_cart_line', (string) $targetPositionId)) {
                $confirmed = true;
            } else {
                Collector::add(Collector::need($turn), 'droppedConfirmations', ['tool' => 'remove_cart_line', 'selection' => $targetPositionId]);
                KLog::log('Chat advisor tried to confirm removal of cart position ' . $targetPositionId
                    . ', which the visitor was never asked about. The flag was dropped.', 'warning');
            }
        }

        $turn = Collector::need($turn);

        if (!$confirmed) {
            Collector::add($turn, 'actions', [
                'action' => 'remove_cart_line',
                'selection' => $targetPositionId,
                'accepted' => false,
                'outcome' => 'needs-confirmation',
                'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
            ]);

            // THE NOTE IS THE FIX FOR WHAT THE JOURNAL CAUGHT. The model asked the visitor in
            // prose, got a yes, called with confirmed=true - and, since the asking had never
            // gone through the tool, was told "not yet". It read that as a malfunction:
            // apologised twice, retried, and filed a bug-report wishlist item against its own
            // working guard. So the answer now says what has just happened, that it is normal,
            // and exactly what the next move is. The handshake then converges on the visitor's
            // next yes instead of dead-ending.
            // AND THE QUESTION HAS TO NAME THE LINE. Watched on a cart of three lookalikes:
            // the model named one of them (a named id is acted on as given - the ambiguity
            // guard only catches an OMITTED one) and asked "removing this line will
            // permanently delete the configuration. Are you sure?". The visitor's yes would
            // then have deleted a row they never picked and could not have identified from
            // the question. So the answer carries the line's own label, worded exactly as
            // the chooser's buttons would have worded it, and says to use it.
            $linesNow = $this->cartLines->get($cartPositionId);
            $named = (\count($linesNow) > 1)
                ? $this->cartLineChooser->describe($linesNow, $targetPositionId)
                : '';

            return [
                'removed' => false,
                'needsConfirmation' => true,
                'line' => $named,
                'note' => 'Nothing has been removed - THIS CALL IS THE ASKING. Put the question to the '
                    . 'visitor now (say that the configuration goes with the line and cannot be recovered), even if '
                    . 'you already asked in your own words: only a question that went through this tool counts. '
                    . ($named !== ''
                        ? 'THEIR CART HOLDS MORE THAN ONE LINE, so name the one you are asking about - "' . $named . '" - '
                            . 'in the question. "This line" over a cart of several asks them to agree to something '
                            . 'they cannot see, and a yes then deletes a line they never picked. '
                        : '')
                    . 'Call again with confirmed=true on their next yes and it will go through. Nothing is broken - '
                    . 'do not apologise for this and do not file it as a fault.',
            ];
        }

        $response = $this->runtimeApi->run('removePosition', [
            'cartPositionId' => $targetPositionId,
        ], 'cart');

        $accepted = isset($response['data']);

        if ($accepted) {
            $turn->cartChanged = true;
            // Only when the line the CONVERSATION is grounded in is the one that went: the
            // panel drops its transcript on this flag, and it should not do that for a line
            // the visitor merely asked about.
            $turn->positionRemoved = ($targetPositionId === $cartPositionId);
        }

        Collector::add($turn, 'actions', [
            'action' => 'remove_cart_line',
            'selection' => $targetPositionId,
            'accepted' => $accepted,
            'outcome' => $accepted ? 'removed' : $this->runtimeApi->problemOutcome($response),
            'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
        ]);

        return Loose::rows($this->runtimeApi->project($response));
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function copyCartLine(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $resolved = $this->cartLineChooser->requireUnambiguousLine($input, $cartPositionId, $turn);

        if ($resolved['response'] !== null) {
            return $resolved['response'];
        }

        $targetPositionId = $resolved['positionId'];

        $response = $this->runtimeApi->run('copyPosition', [
            'cartPositionId' => $targetPositionId,
        ], 'cart');

        $accepted = isset($response['data']);
        $copyId = Loose::int(Loose::at($response, 'data', 'cartPositionId'));

        $turn = Collector::need($turn);
        Collector::add($turn, 'actions', [
            'action' => 'copy_cart_line',
            'selection' => $targetPositionId,
            'accepted' => $accepted,
            'outcome' => $accepted ? 'copied to position ' . $copyId : $this->runtimeApi->problemOutcome($response),
            'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
        ]);

        if (!$accepted) {
            return Loose::rows($this->runtimeApi->project($response));
        }

        // The copy is UNFINISHED and not in the cart, so leaving the visitor on the cart page
        // would strand it: they would see the line they already had and nothing else. The
        // task hands over where configuring happens; the panel navigates there, exactly as
        // the cart's own Copy button does.
        $turn->openedForEditing = true;
        $turn->scrollQuestionId = 0;
        $turn->redirectUrl = Loose::text(Loose::at($response, 'data', 'configuratorUrl'));

        // AND THE CONVERSATION MOVES WITH IT. This is the one tool that changes which
        // position the conversation is about, and the panel's stored transcript names the
        // old one - which the configurator-side init compares against the page it lands on
        // and, finding a mismatch, throws the transcript away. The visitor would arrive at
        // the copy with no panel and no sign of the hand-over sentence the model was just
        // told to write. Rebinding it here is the same trick as the pending scroll: the
        // stored conversation is the only thing that survives the navigation.
        $turn->rebindCartPositionId = $copyId;

        return [
            'ok' => true,
            'cartPositionId' => $copyId,
            'note' => 'The copy was made and the visitor is taken into the configurator with it right '
                . 'after your reply - the original stays in the cart untouched. Phrase the reply as the hand-over '
                . 'it is, naming what they can now change.',
        ];
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function editConfiguration(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $resolved = $this->cartLineChooser->requireUnambiguousLine($input, $cartPositionId, $turn);

        if ($resolved['response'] !== null) {
            return $resolved['response'];
        }

        $targetPositionId = $resolved['positionId'];
        $questionId = isset($input['question_id']) ? Loose::int($input['question_id']) : 0;
        $pageId = 0;

        if ($questionId) {
            // AGAINST THE TARGET LINE'S PRODUCT, not the conversation's. They are the same
            // line in the ordinary case, but "go back and change the rims on the OTHER bike"
            // is a different product as often as not, and validating the question against the
            // product the visitor happens to be talking about would refuse a perfectly good
            // request (or, worse, accept an id that means something else over there).
            $targetProductId = $productId;

            if ($targetPositionId !== $cartPositionId) {
                $targetProductId = $this->getProductOfPosition($targetPositionId);
            }

            if (!$this->questionBelongsToProduct($questionId, $targetProductId)) {
                return ['error' => 'Question ' . $questionId . ' is not part of that cart line\'s product.'];
            }

            $pageId = (int) $this->database->getValue('SELECT `page_id` FROM `#__cbx_questions` WHERE `id` = :question', ['question' => $questionId]);
        }

        // REOPENS HERE, NOT ON LANDING. This used to send the visitor at the legacy
        // link task, which reopened the line as a side effect of the page
        // it redirected to - so the guards fired after the assistant had already promised the
        // change, and every use logged a legacy call. Going through the task means a refusal
        // arrives while the model can still say so, and the answer carries the URL to go to.
        $params = ['cartPositionId' => $targetPositionId];

        if ($pageId) {
            $params['page_id'] = $pageId;
        }

        $response = $this->runtimeApi->run('editPosition', $params, 'cart');
        $accepted = isset($response['data']);

        $turn = Collector::need($turn);
        Collector::add($turn, 'actions', [
            'action' => 'edit_configuration',
            'questionId' => $questionId ?: null,
            'selection' => $targetPositionId,
            'accepted' => $accepted,
            'outcome' => $accepted ? 'reopened' : $this->runtimeApi->problemOutcome($response),
            'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
        ]);

        if (!$accepted) {
            return Loose::rows($this->runtimeApi->project($response));
        }

        $turn->cartChanged = true;
        $turn->openedForEditing = true;
        $turn->scrollQuestionId = $questionId;
        $turn->redirectUrl = Loose::text(Loose::at($response, 'data', 'configuratorUrl'));

        // Reopening ANOTHER line moves the conversation to it, exactly as a copy does: the
        // visitor lands on that line's configurator, and a transcript still naming the old
        // position is thrown away there. Same line, no rebind needed.
        if ($targetPositionId !== $cartPositionId) {
            $turn->rebindCartPositionId = $targetPositionId;
        }

        return ['ok' => true, 'note' => 'The line is out of the cart and open for configuring. The visitor '
            . 'will be taken back into the configurator right after your reply'
            . ($questionId ? ', landing at that question' : '') . '. Phrase the reply accordingly.'];
    }

    /**
     * @return int The product of a position the visitor may work on; 0 without such a position
     */
    protected function getProductOfPosition(int $cartPositionId): int
    {
        $position = ConfigboxConfiguratorApiHelper::bindPosition($cartPositionId);

        return $position ? Loose::int($position->prod_id ?? null) : 0;
    }

    protected function questionBelongsToProduct(int $questionId, int $productId): bool
    {
        return (ConfigboxConfiguratorApiHelper::questionBelongsToProduct($questionId, $productId) != false);
    }
}
