<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxChatCheckoutHelper;
use ConfigboxConfiguratorApiHelper;
use Rovexo\CbxCore\Framework\Database\Database;
use stdClass;

/**
 * The tools that move the visitor's page: show_page and scroll_to_question. The command is queued on the turn;
 * the panel carries it out after the reply.
 */
class PageTools
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function showPage(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $pageId = isset($input['page_id']) ? Loose::int($input['page_id']) : 0;

        $pageProductId = (int) $this->database->getValue('SELECT `product_id` FROM `#__cbx_pages` WHERE `id` = :page', ['page' => $pageId]);

        if ($pageProductId !== $productId) {
            return ['error' => 'Page ' . $pageId . ' is not a page of this product.'];
        }

        $turn = Collector::need($turn);
        Collector::add($turn, 'uiCommands', ['command' => 'showPage', 'pageId' => $pageId]);
        Collector::add($turn, 'actions', [
            'action' => 'show_page', 'pageId' => $pageId, 'accepted' => true, 'outcome' => 'queued',
            'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
        ]);

        return ['ok' => true, 'note' => 'The page will be shown right after your reply.'];
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function scrollToQuestion(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $questionId = isset($input['question_id']) ? Loose::int($input['question_id']) : 0;

        if (!$this->questionBelongsToProduct($questionId, $productId)) {
            return ['error' => 'Question ' . $questionId . ' is not part of this product.'];
        }

        $questionPageId = (int) $this->database->getValue('SELECT `page_id` FROM `#__cbx_questions` WHERE `id` = :question', ['question' => $questionId]);

        $turn = Collector::need($turn);
        Collector::add($turn, 'uiCommands', ['command' => 'scrollToQuestion', 'questionId' => $questionId, 'pageId' => $questionPageId]);
        Collector::add($turn, 'actions', [
            'action' => 'scroll_to_question', 'questionId' => $questionId, 'accepted' => true, 'outcome' => 'queued',
            'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
        ]);

        return ['ok' => true, 'note' => 'The question will be brought into view right after your reply.'];
    }

    /**
     * open_checkout: sends the visitor from the cart on one of the ways out that are open to them.
     *
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     */
    public function openCheckout(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $waysOut = ($surface === 'cart') ? $this->getWaysOut() : [];
        $way = isset($input['way']) ? Loose::text($input['way']) : '';

        if (!isset($waysOut[$way])) {
            return ['ok' => false, 'error' => $waysOut ? 'Pass one of: ' . \implode(', ', \array_keys($waysOut)) . '.' : 'Not open to this visitor.'];
        }

        $turn = Collector::need($turn);
        Collector::add($turn, 'uiCommands', ['command' => 'openUrl', 'url' => $waysOut[$way]]);
        Collector::add($turn, 'actions', ['action' => 'open_checkout', 'accepted' => true, 'outcome' => 'done', 'reason' => $way]);

        return ['ok' => true, 'note' => 'The page opens right after your reply. Say in one sentence where they are going and that you help them there.'];
    }

    /**
     * @return array<array-key, mixed> The ways out of the cart that are open to this visitor: name => address
     */
    protected function getWaysOut(): array
    {
        $waysOut = ConfigboxChatCheckoutHelper::getWaysOut();

        return \is_array($waysOut) ? $waysOut : [];
    }

    protected function questionBelongsToProduct(int $questionId, int $productId): bool
    {
        return (ConfigboxConfiguratorApiHelper::questionBelongsToProduct($questionId, $productId) != false);
    }
}
