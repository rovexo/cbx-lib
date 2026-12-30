<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Assignments;

use ConfigboxDraftVisibility;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which answers a question, a configurator page and a product have, and which question, page and product an
 * answer belongs to.
 *
 * An answer counts only when the request sees the answer, its question, its page AND its product
 * (ConfigboxDraftVisibility). A hidden question has NO answers here, not "its published ones": callers decide with
 * these lists what to show and what to price, and the answers of a hidden question would be back on the page.
 *
 * READ BY PRODUCT, as the questions are (QuestionAssignments): the first question about any answer of a product
 * reads all of the product's answers in one statement, in both directions. A price run over 200 answers sends one
 * statement, not 200. An answer that has no product is remembered as such.
 *
 * Kept for the request only. A store's change through a model drops it (KenedoModel calls
 * AssignmentMemory::forgetForTable()); after a change by a plain statement, call AssignmentMemory::forget().
 *
 * These methods run thousands of times on a configurator page: the common case is one lookup in a list.
 */
class AnswerAssignments
{
    /** @var array<int, int|null> Answer id => its product; null for an answer without one (as the request sees it) */
    protected array $productIds = [];

    /** @var array<int, int|null> Answer id => its question; null for an answer without a product */
    protected array $questionIds = [];

    /** @var array<int, int> Answer id => the page of its question */
    protected array $pageIds = [];

    /** @var array<int, array<int, int>> Question id => its answers, id => id, in the answers' order */
    protected array $idsByQuestion = [];

    /** @var array<int, array<int, int>> Page id => the answers of its questions, id => id */
    protected array $idsByPage = [];

    /** @var array<int, array<int, int>> Product id => its answers, id => id */
    protected array $idsByProduct = [];

    /** @var array<int, true> The products whose answers were read */
    protected array $loadedProducts = [];

    public function __construct(
        protected Database $database,
        protected QuestionAssignments $questions,
        protected PageAssignments $pages
    ) {
    }

    /**
     * @return int|null The product an answer belongs to; null when the answer is not there, is not seen or has no
     *                  question, page or product that is
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getProductIdForAnswer')]
    public function getProductId(int $answerId): ?int
    {
        return $this->productIds[$answerId] ?? $this->findProductId($answerId);
    }

    /**
     * @return int|null The question an answer belongs to; null as for getProductId()
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getQuestionIdForAnswer')]
    public function getQuestionId(int $answerId): ?int
    {
        if (!isset($this->productIds[$answerId])) {
            $this->findProductId($answerId);
        }

        return $this->questionIds[$answerId] ?? null;
    }

    /**
     * @return int|null The configurator page an answer's question is on; null as for getProductId()
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getPageIdForAnswer')]
    public function getPageId(int $answerId): ?int
    {
        if (!isset($this->productIds[$answerId])) {
            $this->findProductId($answerId);
        }

        return $this->pageIds[$answerId] ?? null;
    }

    /**
     * @return array<int, int> Every answer of a question, id => id, in the answers' order; empty for a question
     *                         the request does not see (also because of its page or product)
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getQuestionAnswerIds')]
    public function getIdsOfQuestion(int $questionId): array
    {
        $productId = $this->questions->getProductId($questionId);

        // A question that is not seen has no answers, whatever was read about it before
        if ($productId === null) {
            return $this->idsByQuestion[$questionId] = [];
        }

        if (!isset($this->loadedProducts[$productId])) {
            $this->loadProduct($productId);
        }

        // A question without answers the request sees: kept as "none"
        return $this->idsByQuestion[$questionId] ??= [];
    }

    /**
     * @return array<int, int> Every answer of a product, id => id, in the answers' order; empty for a product
     *                         without answers and for one that is not there or not seen
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getProductAnswerIds')]
    public function getIdsOfProduct(int $productId): array
    {
        if (!isset($this->loadedProducts[$productId])) {
            $this->loadProduct($productId);
        }

        return $this->idsByProduct[$productId] ?? [];
    }

    /**
     * @return array<int, int> Every answer on a page, id => id, in the answers' order; empty for a page the
     *                         request does not see and for a page of a product it does not see
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getPageAnswerIds')]
    public function getIdsOfPage(int $pageId): array
    {
        $productId = $this->pages->getProductId($pageId);

        // A page that is not seen has no answers, whatever was read about it before
        if ($productId === null) {
            return $this->idsByPage[$pageId] = [];
        }

        if (!isset($this->loadedProducts[$productId])) {
            $this->loadProduct($productId);
        }

        return $this->idsByPage[$pageId] ??= [];
    }

    /**
     * Drops what was read. AssignmentMemory::forget() calls this together with the other assignment services.
     */
    public function forget(): void
    {
        $this->productIds = [];
        $this->questionIds = [];
        $this->pageIds = [];
        $this->idsByQuestion = [];
        $this->idsByPage = [];
        $this->idsByProduct = [];
        $this->loadedProducts = [];
    }

    /**
     * @return list<string> The tables these answers are read from. A change of one of them makes
     *                      AssignmentMemory::forgetForTable() drop what all assignment services remember
     */
    public function getSourceTables(): array
    {
        return ['#__cbx_products', '#__cbx_pages', '#__cbx_questions', '#__cbx_answers'];
    }

    /**
     * Finds the product of one answer and reads that product's answers: two statements for the first answer of a
     * product, none for the others.
     */
    protected function findProductId(int $answerId): ?int
    {
        // No id, or asked before with the answer "none"
        if ($answerId <= 0 || \array_key_exists($answerId, $this->productIds)) {
            return null;
        }

        $productId = $this->database->getValue(
            'SELECT p.`product_id`'
            . ' FROM `#__cbx_answers` AS a'
            . ' INNER JOIN `#__cbx_questions` AS q ON q.`id` = a.`question_id`'
            . ' INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`'
            . ' INNER JOIN `#__cbx_products` AS prod ON prod.`id` = p.`product_id`'
            . ' WHERE a.`id` = :answerId'
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('answer', 'a')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('question', 'q')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('page', 'p')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product', 'prod'),
            ['answerId' => $answerId]
        );

        if ($productId === null || $productId === '') {
            // Kept, so that an answer without a product is not asked for on every call
            $this->productIds[$answerId] = null;
            $this->questionIds[$answerId] = null;

            return null;
        }

        $this->loadProduct((int) $productId);

        // Not there when the product's answers were read before this answer could be seen (the request changed
        // what it sees and nobody forgot): the answer is then asked for again next time, as it always was
        return $this->productIds[$answerId] ?? null;
    }

    /**
     * Reads a product's answers with their questions and pages, once.
     */
    protected function loadProduct(int $productId): void
    {
        if ($productId <= 0 || isset($this->loadedProducts[$productId])) {
            return;
        }

        $this->loadedProducts[$productId] = true;

        // STRAIGHT_JOIN: from the product on, whatever the database's statistics say (see Questions\ProductQuestionIds)
        $rows = $this->database->getRows(
            'SELECT STRAIGHT_JOIN a.`id` AS answer_id, a.`question_id`, q.`page_id`'
            . ' FROM `#__cbx_products` AS prod'
            . ' INNER JOIN `#__cbx_pages` AS p ON p.`product_id` = prod.`id`'
            . ' INNER JOIN `#__cbx_questions` AS q ON q.`page_id` = p.`id`'
            . ' INNER JOIN `#__cbx_answers` AS a ON a.`question_id` = q.`id`'
            . ' WHERE p.`product_id` = :productId'
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('answer', 'a')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('question', 'q')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('page', 'p')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product', 'prod')
            . ' ORDER BY a.`ordering` ASC',
            ['productId' => $productId]
        );

        foreach ($rows as $row) {
            $answerId = (int) ($row['answer_id'] ?? 0);
            $questionId = (int) ($row['question_id'] ?? 0);
            $pageId = (int) ($row['page_id'] ?? 0);

            $this->productIds[$answerId] = $productId;
            $this->questionIds[$answerId] = $questionId;
            $this->pageIds[$answerId] = $pageId;
            $this->idsByQuestion[$questionId][$answerId] = $answerId;
            $this->idsByPage[$pageId][$answerId] = $answerId;
            $this->idsByProduct[$productId][$answerId] = $answerId;
        }

        // A product without answers counts as read too: its list is "none", not "not asked yet"
        $this->idsByProduct[$productId] ??= [];
    }
}
