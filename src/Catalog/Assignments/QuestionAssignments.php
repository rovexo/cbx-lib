<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Assignments;

use ConfigboxDraftVisibility;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which questions a product and a configurator page have, and which product and page a question belongs to.
 *
 * A question counts only when the request sees the question, its page AND its product (ConfigboxDraftVisibility:
 * published for a visitor, drafts too in the builder). A question of a hidden page or product belongs to nothing
 * here, and a hidden page has no questions: callers decide with these answers what to show and what to price.
 *
 * READ BY PRODUCT. Nearly every request works on one product, and it asks about that product's questions hundreds
 * of times (every price, every rule). So the first question about any question of a product reads the whole
 * product in one statement, in both directions: question => product and page, product => questions, page =>
 * questions. The next lookups for the product's other questions ask nothing. A question that has no product is
 * remembered as such, so that it is asked for once.
 *
 * Kept for the request only. A store's change through a model drops it (KenedoModel calls
 * AssignmentMemory::forgetForTable()); after a change by a plain statement, call AssignmentMemory::forget().
 *
 * These methods run thousands of times on a configurator page: the common case is one lookup in a list.
 */
class QuestionAssignments
{
    /** @var array<int, int|null> Question id => its product; null for a question without one (as the request sees it) */
    protected array $productIds = [];

    /** @var array<int, int|null> Question id => its page; null for a question without a product */
    protected array $pageIds = [];

    /** @var array<int, array<int, int>> Product id => its questions, id => id, by page and then in the page's order */
    protected array $idsByProduct = [];

    /** @var array<int, array<int, int>> Page id => its questions, id => id, in the page's order */
    protected array $idsByPage = [];

    /** @var array<int, true> The products whose questions were read */
    protected array $loadedProducts = [];

    public function __construct(protected Database $database, protected PageAssignments $pages)
    {
    }

    /**
     * @return int|null The product a question belongs to; null when the question is not there, is not seen or
     *                  has no page or product that is
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getProductIdForQuestion')]
    public function getProductId(int $questionId): ?int
    {
        return $this->productIds[$questionId] ?? $this->findProductId($questionId);
    }

    /**
     * @return int|null The configurator page a question is on; null as for getProductId()
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getPageIdForQuestion')]
    public function getPageId(int $questionId): ?int
    {
        if (!isset($this->productIds[$questionId])) {
            $this->findProductId($questionId);
        }

        return $this->pageIds[$questionId] ?? null;
    }

    /**
     * @return array<int, int> Every question of a product, id => id, by page and then in the page's order; empty
     *                         for a product without questions and for one that is not there or not seen. Keyed by
     *                         id, so that a caller can ask isset($ids[$questionId])
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getProductQuestionIds')]
    public function getIdsOfProduct(int $productId): array
    {
        if (!isset($this->loadedProducts[$productId])) {
            $this->loadProduct($productId);
        }

        return $this->idsByProduct[$productId] ?? [];
    }

    /**
     * @return array<int, int> Every question on a page, id => id, in the page's order; empty for a page the
     *                         request does not see and for a page of a product it does not see
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getPageQuestionIds')]
    public function getIdsOfPage(int $pageId): array
    {
        $productId = $this->pages->getProductId($pageId);

        // A page that is not seen has no questions, whatever was read about it before
        if ($productId === null) {
            return $this->idsByPage[$pageId] = [];
        }

        if (!isset($this->loadedProducts[$productId])) {
            $this->loadProduct($productId);
        }

        // A page without questions, or of a product that is not seen: kept as "none"
        return $this->idsByPage[$pageId] ??= [];
    }

    /**
     * Drops what was read. AssignmentMemory::forget() calls this together with the other assignment services.
     */
    public function forget(): void
    {
        $this->productIds = [];
        $this->pageIds = [];
        $this->idsByProduct = [];
        $this->idsByPage = [];
        $this->loadedProducts = [];
    }

    /**
     * @return list<string> The tables these answers are read from. A change of one of them makes
     *                      AssignmentMemory::forgetForTable() drop what all assignment services remember
     */
    public function getSourceTables(): array
    {
        return ['#__cbx_products', '#__cbx_pages', '#__cbx_questions'];
    }

    /**
     * Finds the product of one question and reads that product's questions: two statements for the first question
     * of a product, none for the others.
     */
    protected function findProductId(int $questionId): ?int
    {
        // No id, or asked before with the answer "none"
        if ($questionId <= 0 || \array_key_exists($questionId, $this->productIds)) {
            return null;
        }

        $productId = $this->database->getValue(
            'SELECT p.`product_id`'
            . ' FROM `#__cbx_questions` AS q'
            . ' INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`'
            . ' INNER JOIN `#__cbx_products` AS prod ON prod.`id` = p.`product_id`'
            . ' WHERE q.`id` = :questionId'
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('question', 'q')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('page', 'p')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product', 'prod'),
            ['questionId' => $questionId]
        );

        if ($productId === null || $productId === '') {
            // Kept, so that a question without a product is not asked for on every call
            $this->productIds[$questionId] = null;
            $this->pageIds[$questionId] = null;

            return null;
        }

        $this->loadProduct((int) $productId);

        // Not there when the product's questions were read before this question could be seen (the request
        // changed what it sees and nobody forgot): the question is then asked for again next time, as it always was
        return $this->productIds[$questionId] ?? null;
    }

    /**
     * Reads a product's questions with their pages, once.
     */
    protected function loadProduct(int $productId): void
    {
        if ($productId <= 0 || isset($this->loadedProducts[$productId])) {
            return;
        }

        $this->loadedProducts[$productId] = true;

        // STRAIGHT_JOIN: from the product on, whatever the database's statistics say (see Questions\ProductQuestionIds)
        $rows = $this->database->getRows(
            'SELECT STRAIGHT_JOIN q.`id` AS question_id, q.`page_id`, p.`product_id`'
            . ' FROM `#__cbx_products` AS prod'
            . ' INNER JOIN `#__cbx_pages` AS p ON p.`product_id` = prod.`id`'
            . ' INNER JOIN `#__cbx_questions` AS q ON q.`page_id` = p.`id`'
            . ' WHERE p.`product_id` = :productId'
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('question', 'q')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('page', 'p')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product', 'prod')
            . ' ORDER BY p.`ordering` ASC, q.`ordering` ASC',
            ['productId' => $productId]
        );

        $ids = [];
        $notedPageId = null;

        foreach ($rows as $row) {
            $questionId = (int) ($row['question_id'] ?? 0);
            $pageId = (int) ($row['page_id'] ?? 0);

            $ids[$questionId] = $questionId;
            $this->productIds[$questionId] = $productId;
            $this->pageIds[$questionId] = $pageId;
            $this->idsByPage[$pageId][$questionId] = $questionId;

            // The rows come page by page: a page's product is told when the page changes, not for every question
            if ($pageId !== $notedPageId) {
                $this->pages->noteProduct($pageId, $productId);
                $notedPageId = $pageId;
            }
        }

        $this->idsByProduct[$productId] = $ids;
    }
}
