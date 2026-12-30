<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

use ConfigboxQuestionUpload;
use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Opens a link's configuration for the visitor.
 *
 * Opening never changes a configuration the visitor has: it makes a new cart position, and the session points at
 * it from then on. What no longer exists or no longer applies is left out, and the answer names it.
 *
 * Events:
 * - onConfigboxBeforeOpenConfigurationLink (&$selections, $productId)          question id => selection, e.g. to map
 *                                                                              retired answers to their successors
 * - onConfigboxAfterOpenConfigurationLink ($positionId, $productId, $leftOut)  $leftOut: ids of the questions left out
 * - onConfigboxAfterRestoreConfiguration ($positionId, $productId, $leftOut)   after restore(), the same arguments
 */
class LinkOpening
{
    public function __construct(
        protected LinkCodec $codec,
        protected ShortLinks $shortLinks,
        protected LinkPayloads $payloads,
        protected LinkSelections $selections,
        protected LinkCartPositions $positions,
        protected ProductQuestions $questions
    ) {
    }

    /**
     * Opens a link's configuration as a new cart position the session then points at.
     *
     * @param int $productId The product of the page the link was opened on: a link of another product opens nothing
     * @param string $code What stands after #cfg-
     */
    #[LegacyName('ConfigboxConfigurationLinks::open')]
    public function open(int $productId, string $code): OpenedLink
    {
        if ($this->codec->isShort($code)) {
            $link = $this->shortLinks->find(\substr($code, 1));

            if ($link !== null && $link->selections === null) {
                return new OpenedLink(OpenedLink::STATUS_EXPIRED);
            }

            $payload = ($link !== null && $link->selections !== null) ? $this->codec->fromJson($link->selections) : null;
        } else {
            $payload = $this->codec->decode($code);
        }

        if ($payload === null || $payload->productId !== $productId) {
            return new OpenedLink(OpenedLink::STATUS_INVALID);
        }

        $currentId = $this->positions->getCurrentId($productId);

        // The visitor has exactly this configuration already (a reload of the page with the link): no second one
        if ($this->codec->toJson($this->payloads->get($currentId)) === $this->codec->toJson($payload)) {
            return new OpenedLink(OpenedLink::STATUS_UNCHANGED, $currentId);
        }

        $cartId = $this->positions->getCartId($currentId);

        $selections = $payload->selections;
        KenedoObserver::triggerEvent('onConfigboxBeforeOpenConfigurationLink', [&$selections, $productId]);

        return $this->openAsNewPosition($cartId, $productId, $selections, 'onConfigboxAfterOpenConfigurationLink');
    }

    /**
     * Starts a configurator page's configuration anew under the visitor's session, with the selections of a restore
     * code (LinkPayloads::getRestoreCode()): ALWAYS as a new cart position the session then points at, never one the
     * session has for the same product. That one may be another tab's.
     *
     * For the configurator page that was drawn before the visitor had a session, and for one whose configuration the
     * session does not have any more (the script configbox/configurationsession). Nothing of the old position is
     * read: the code is what the page holds, untrusted, and every selection is checked as if the customer made it
     * (LinkSelections::apply()). An empty code starts with the starting answers.
     *
     * @param string $code What LinkPayloads::getRestoreCode() made, '' for none
     * @return OpenedLink Status opened, or invalid for a code that is not one of this product
     */
    #[LegacyName('ConfigboxConfigurationLinks::restore')]
    public function restore(int $productId, string $code): OpenedLink
    {
        $payload = ($code === '') ? new LinkPayload($productId, []) : $this->codec->decode($code);

        if ($payload === null || $payload->productId !== $productId) {
            return new OpenedLink(OpenedLink::STATUS_INVALID);
        }

        $cartId = $this->positions->getVisitorsCartId();

        return $this->openAsNewPosition($cartId, $productId, $payload->selections, 'onConfigboxAfterRestoreConfiguration');
    }

    /**
     * Makes a new position in a cart with the selections that are possible now, and says which were left out.
     *
     * @param array<int, string|null> $selections Question id => selection
     * @param string $afterEvent The event to fire with ($positionId, $productId, $leftOutIds)
     */
    protected function openAsNewPosition(int $cartId, int $productId, array $selections, string $afterEvent): OpenedLink
    {
        $positionId = $this->positions->create($cartId, $productId);
        $leftOutIds = $this->selections->apply($positionId, $productId, $selections);

        // A question the product no longer has is counted, and cannot be named
        $questionIds = $this->questions->getIdsOfProduct($productId);
        $leftOutQuestions = [];

        foreach ($leftOutIds as $questionId) {
            if (isset($questionIds[$questionId])) {
                $leftOutQuestions[] = $this->describeLeftOut($questionId, (string) ($selections[$questionId] ?? ''));
            }
        }

        KenedoObserver::triggerEvent($afterEvent, [$positionId, $productId, $leftOutIds]);

        return new OpenedLink(OpenedLink::STATUS_OPENED, $positionId, $leftOutQuestions, \count($leftOutIds));
    }

    /**
     * What to tell about a question whose selection was left out.
     *
     * @param string $selection What the link carries for it
     */
    protected function describeLeftOut(int $questionId, string $selection): LeftOutQuestion
    {
        $question = $this->questions->get($questionId);
        $answer = $question->answers[$selection] ?? null;
        $answerTitle = \is_object($answer) ? ($answer->title ?? null) : null;
        $title = $question->title ?? null;

        return new LeftOutQuestion(
            $questionId,
            \is_scalar($title) ? (string) $title : '',
            \is_scalar($answerTitle) ? (string) $answerTitle : '',
            $this->questions->getPageId($questionId),
            (bool) $question->applies(),
            $question instanceof ConfigboxQuestionUpload
        );
    }
}
