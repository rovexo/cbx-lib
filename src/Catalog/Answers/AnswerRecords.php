<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Answers;

use ConfigboxDraftVisibility;
use KenedoModel;
use Rovexo\CbxCore\Catalog\Assignments\AnswerAssignments;
use Rovexo\CbxCore\Catalog\Assignments\QuestionAssignments;
use Rovexo\CbxCore\Catalog\Questions\ProductQuestionIds;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Answer records as the configurator reads them: the records of the answers' model, with what the model's
 * properties add after the cache (title and description in the reader's language, addresses of images).
 *
 * A product's answers are one cache entry (`answers.product_<id>`): the first answer asked for reads all of
 * its product, the others are a lookup. Answers of unpublished pages and questions are left out; unpublished
 * answers of published questions are in (the configurator decides what to show).
 *
 * AN ANSWER WITHOUT A PRODUCT (one that is gone, or whose question, page or product the request does not see)
 * makes get() read "the answers of no product", as it always did: the entry `answers.product_`, built with a
 * product filter of NULL. Such an answer is null in the end; the read is kept as it was, because stores'
 * caches hold that entry.
 *
 * A record is given out as the same object to every caller of a request.
 */
class AnswerRecords implements Forgettable
{
    /** @var array<int|string, array<int|string, object>> Product id ('' for no product) => its answers by id */
    protected array $records = [];

    public function __construct(
        protected CacheEntries $entries,
        protected AnswerAssignments $assignments,
        protected QuestionAssignments $questionAssignments,
        protected ProductQuestionIds $questionIds,
        ProcessMemory $memory
    ) {
        $memory->add($this);
    }

    /**
     * @return object|null The answer; null for one that is not there or that the request does not see
     */
    #[LegacyName('ConfigboxCacheHelper::getAnswerData')]
    public function get(int $answerId): ?object
    {
        $productId = $this->assignments->getProductId($answerId);
        $memoryKey = $productId ?? '';

        // While a cache entry is built, always by way of the product's answers (see QuestionRecords::get())
        if (!isset($this->records[$memoryKey][$answerId]) || Cache::$building !== 0) {
            $this->getOfProduct($productId);
        }

        return $this->records[$memoryKey][$answerId] ?? null;
    }

    /**
     * A product's answers by id. By reference, as before: a caller that binds the list by reference and
     * changes it changes what later callers get.
     *
     * @param int|null $productId Null for the answers of no product (see the class's note)
     * @return array<int|string, object>
     */
    #[LegacyName('ConfigboxCacheHelper::getAnswersForProduct')]
    public function &getOfProduct(?int $productId): array
    {
        $memoryKey = $productId ?? '';

        if (!isset($this->records[$memoryKey])) {
            $records = $this->entries->remember('answers.product_' . $productId, fn (): array => $this->build($productId));

            // What the properties add after the cache: it depends on the reader's language
            $properties = KenedoModel::getModel('ConfigboxModelAnswers')->getProperties();

            foreach ($records as $record) {
                foreach ($properties as $property) {
                    $property->appendDataForPostCaching($record);
                }
            }

            $this->records[$memoryKey] = $records;
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('answers.product_' . $productId);
        }

        return $this->records[$memoryKey];
    }

    /**
     * A product's answers as the cache keeps them. Reads the model; getOfProduct() is the way to the records.
     * Also what the cache's check mode builds to compare an entry with.
     *
     * @return array<int|string, object>
     */
    public function build(?int $productId): array
    {
        // The builder's drafts are not published: such a request reads all, and keeps the answers of the
        // questions it sees
        $isWithDrafts = (bool) ConfigboxDraftVisibility::isOn();

        // A product of null makes the filter match every product (the class's note)
        $filters = $isWithDrafts ? ['products.id' => (string) $productId] : [
            'products.id' => (string) $productId,
            'pages.published' => '1',
            'questions.published' => '1',
        ];

        // Says the same once more, by ids: see ProductQuestionIds
        if ($productId !== null) {
            $filters['answers.question_id'] = $this->questionIds->getOfProduct($productId);
        }

        $found = KenedoModel::getModel('ConfigboxModelAnswers')->getRecords($filters, [], [['propertyName' => 'ordering', 'direction' => 'ASC']]);

        $records = [];

        foreach (\is_array($found) ? $found : [] as $record) {
            $questionId = $record->question_id ?? null;

            if ($isWithDrafts && $this->questionAssignments->getProductId(\is_scalar($questionId) ? (int) $questionId : 0) === null) {
                continue;
            }

            $id = $record->id ?? null;

            $shown = ConfigboxDraftVisibility::present('answer', $record);

            if ($shown !== null && (\is_int($id) || \is_string($id))) {
                $records[$id] = $shown;
            }
        }

        // Written here as well, as the loader always did (see RecordTexts::build())
        $this->entries->set('answers.product_' . $productId, $records);

        return $records;
    }

    /**
     * Drops the records read so far. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->records = [];
    }
}
