<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Questions;

use ConfigboxDraftVisibility;
use KenedoModel;
use Rovexo\CbxCore\Catalog\Assignments\QuestionAssignments;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Question records as the configurator reads them: the records of the questions' model, with what the
 * model's properties add after the cache (texts in the reader's language, addresses of files).
 *
 * A product's questions are one cache entry (`elements.product_<id>` - the key is from when a question was
 * called an element, and stays, because stores' caches hold entries under it). The first question asked for
 * reads all of its product; the others are a lookup. Only questions the request sees are in it: published
 * ones on published pages of a published product, and the builder's drafts in a request of the builder.
 *
 * WITHOUT A PRODUCT (null) getOfProduct() gives the questions of EVERY product, as it always did: the model's
 * filter then matches all. Under a key of its own (`elements.product_`); nothing in the component asks for it.
 *
 * A record is given out as the same object to every caller of a request.
 */
class QuestionRecords implements Forgettable
{
    /** @var array<int|string, array<int|string, object>> Product id ('' for no product) => its questions by id, by page and then in the page's order */
    protected array $records = [];

    public function __construct(
        protected CacheEntries $entries,
        protected QuestionAssignments $assignments,
        protected ProductQuestionIds $questionIds,
        ProcessMemory $memory
    ) {
        $memory->add($this);
    }

    /**
     * @return object|null The question; null for one that is not there, or that the request does not see
     */
    #[LegacyName('ConfigboxCacheHelper::getQuestionData')]
    public function get(int $questionId): ?object
    {
        $productId = $this->assignments->getProductId($questionId);

        if (!$productId) {
            return null;
        }

        // While a cache entry is built, always by way of the product's questions: that is where the entry
        // being built learns that it was made from them
        if (!isset($this->records[$productId][$questionId]) || Cache::$building !== 0) {
            $this->getOfProduct($productId);
        }

        return $this->records[$productId][$questionId] ?? null;
    }

    /**
     * A question under the name from when it was called an element.
     *
     * @deprecated Use get()
     */
    #[LegacyName('ConfigboxCacheHelper::getElementData')]
    public function getElement(int $questionId): ?object
    {
        return $this->get($questionId);
    }

    /**
     * @param int|null $productId Null for the questions of every product (see the class's note)
     * @return array<int|string, object> A product's questions by id, by page and then in the page's order;
     *                                   empty for a product without any and for one the request does not see
     */
    #[LegacyName('ConfigboxCacheHelper::getElementsForProduct')]
    public function getOfProduct(?int $productId): array
    {
        $memoryKey = $productId ?? '';

        if (!isset($this->records[$memoryKey])) {
            $records = $this->entries->remember('elements.product_' . $productId, fn (): array => $this->build($productId));

            // What the properties add after the cache: it depends on the reader's language
            $properties = KenedoModel::getModel('ConfigboxModelQuestions')->getProperties();

            foreach ($records as $record) {
                foreach ($properties as $property) {
                    $property->appendDataForPostCaching($record);
                }
            }

            $this->records[$memoryKey] = $records;
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('elements.product_' . $productId);
        }

        return $this->records[$memoryKey];
    }

    /**
     * A product's questions as the cache keeps them. Reads the model; getOfProduct() is the way to the
     * records. Also what the cache's check mode builds to compare an entry with.
     *
     * @return array<int|string, object>
     */
    public function build(?int $productId): array
    {
        $model = KenedoModel::getModel('ConfigboxModelQuestions');

        // The builder's drafts are not published: such a request reads all, and keeps what the assignments name
        $isWithDrafts = (bool) ConfigboxDraftVisibility::isOn();

        $filters = $isWithDrafts ? ['products.id' => (string) $productId] : [
            'products.id' => (string) $productId,
            'products.published' => '1',
            'pages.published' => '1',
            'questions.published' => '1',
        ];

        // Says the same once more, by ids: see ProductQuestionIds
        if ($productId !== null) {
            $filters['questions.id'] = $this->questionIds->getOfProduct($productId);
        }

        $ordering = [
            ['propertyName' => 'pages.ordering', 'direction' => 'ASC'],
            ['propertyName' => 'questions.ordering', 'direction' => 'ASC'],
        ];

        $found = $model->getRecords($filters, [], $ordering);
        $found = \is_array($found) ? $found : [];

        if ($isWithDrafts) {
            $visibleIds = $this->assignments->getIdsOfProduct((int) $productId);
            $found = \array_filter(
                ConfigboxDraftVisibility::filterVisible('question', $found),
                static fn (object $record): bool => isset($visibleIds[(int) (\is_scalar($record->id ?? null) ? $record->id : 0)])
            );
        }

        $records = [];

        foreach ($found as $record) {
            $id = $record->id ?? null;

            if (\is_int($id) || \is_string($id)) {
                $records[$id] = $record;
            }
        }

        // Written here as well, as the loader always did (see RecordTexts::build())
        $this->entries->set('elements.product_' . $productId, $records);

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
