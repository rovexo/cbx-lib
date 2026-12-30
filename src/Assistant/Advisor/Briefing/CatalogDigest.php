<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Briefing;

use ConfigboxStorefrontCatalogHelper;
use Exception;
use KenedoModel;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationSources;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Catalog\Products\ProductRecords;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Throwable;

/**
 * The CATALOG half of what the model knows about a product, as JSON: pages, questions, answers, prices,
 * descriptions, the store's information sources and how the calculated prices come about - everything that only
 * changes when the shop owner edits the product. It carries NO selections: that is what makes it safe to cache.
 *
 * The JSON is the largest part of the cached prompt: the keys come in the order the old method wrote them. A
 * visitor who is shown no prices gets no `price` key on any answer (the data half of price hiding; the prompt
 * rule is the other half).
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Briefing\CatalogDigest` in
 * `<customization>/src/Assistant/Advisor/Briefing/`.
 */
class CatalogDigest
{
    /** What the digest keeps of a question, in the order the structure has them */
    protected const QUESTION_KEYS = ['id', 'type', 'title', 'description', 'required', 'unit', 'choices', 'constraints', 'selectionFormat', 'selectionSchema', 'availableWhen'];

    /** What the digest keeps of an answer; `price` only for a visitor who sees prices */
    protected const ANSWER_KEYS = ['id', 'title', 'description', 'price', 'isDefault', 'availableWhen'];

    /** What an AI agent is told about the product that the digest takes over where the structure has none */
    protected const SHARED_KEYS = ['url', 'imageUrl', 'imageAlt', 'identifiers', 'orderUnit', 'leadTimeDays', 'baseWeight', 'priceStatus', 'priceNote'];

    public function __construct(
        protected ProductStructure $structure,
        protected PricingDigest $pricingDigest,
        protected InformationSources $sources,
        protected ProductRecords $productRecords,
        protected PriceVisibility $priceVisibility
    ) {
    }

    /**
     * @param array<array-key, mixed> $structure What ProductStructure::read() answered, with availableWhen
     * @return string JSON: product, pages[, pricing]
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::buildCatalogDigest')]
    public function build(array $structure): string
    {
        $answerKeys = static::ANSWER_KEYS;

        if (!$this->priceVisibility->canSee()) {
            $answerKeys = \array_values(\array_diff($answerKeys, ['price']));
        }

        $product = $structure['product'] ?? null;

        if (\is_array($product) && !empty($product['id'])) {
            $productId = LooseValue::number($product['id']);
            $product = \array_merge($product, $this->getProductKnowledge($productId));

            // THE SAME PRODUCT INFORMATION AN AI AGENT GETS, from the same builder
            try {
                $cached = $this->productRecords->get($productId);
                $shared = $cached ? $this->projectShared($cached) : [];

                foreach (static::SHARED_KEYS as $key) {
                    if (isset($shared[$key]) && !isset($product[$key])) {
                        $product[$key] = $shared[$key];
                    }
                }

                if (isset($shared['priceStatus'], $product['basePrice']) && $shared['priceStatus'] === ConfigboxStorefrontCatalogHelper::PRICE_NOT_AVAILABLE) {
                    $product['basePrice'] = $shared['basePrice'] ?? null;
                }
            } catch (Throwable $e) {
                KLog::log('Chat advisor could not read the shared product information: ' . $e->getMessage(), 'warning');
            }

            $inline = [];
            $fetchable = [];

            foreach ($this->sources->getOfProduct($productId) as $source) {
                if ($source['mode'] === 'inline') {
                    $inline[] = [
                        'title' => $source['title'],
                        'description' => $source['description'],
                        'content' => $source['content'],
                    ];

                    continue;
                }

                $fetchable[] = [
                    'id' => $source['id'],
                    'title' => $source['title'],
                    'description' => $source['description'],
                    'query' => $source['query'],
                ];
            }

            if (\count($inline)) {
                $product['additionalInformation'] = $inline;
            }

            if (\count($fetchable)) {
                $product['fetchableInformation'] = [
                    'note' => 'Read any of these with the get_product_information tool, passing the `source` id. '
                        .'They are NOT included above - fetch one when the conversation turns to what it covers, and '
                        .'do not answer from memory about these topics without fetching first.',
                    'sources' => $fetchable,
                ];
            }
        }

        $digest = [
            'product' => $product,
            'pages' => [],
        ];

        foreach (LooseValue::items($structure['pages'] ?? null) as $page) {
            $page = LooseValue::items($page);
            $pageOut = ['id' => $page['id'] ?? null, 'title' => $page['title'] ?? null, 'questions' => []];

            foreach (LooseValue::items($page['questions'] ?? null) as $question) {
                $question = LooseValue::items($question);
                $questionOut = \array_intersect_key($question, \array_flip(static::QUESTION_KEYS));

                if (isset($question['answers'])) {
                    $questionOut['answers'] = [];

                    foreach (LooseValue::items($question['answers']) as $answer) {
                        $questionOut['answers'][] = \array_intersect_key(LooseValue::items($answer), \array_flip($answerKeys));
                    }
                }

                $pageOut['questions'][] = $questionOut;
            }

            $digest['pages'][] = $pageOut;
        }

        $pricing = $this->pricingDigest->build($structure);

        if ($pricing !== null) {
            $digest['pricing'] = $pricing;
        }

        return (string) \json_encode($digest, JSON_UNESCAPED_UNICODE);
    }

    /**
     * The catalog digest as an array: for tests and tooling that want to see exactly what the model is told
     * about a product.
     *
     * @param int $cartPositionId 0 for the bare structure; a position folds the live state in, which the digest
     *                            then drops again - it never carries selections
     * @return array<array-key, mixed>|null
     * @throws Exception When the runtime API refuses the read
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getCatalogDigest')]
    public function getAsArray(int $productId, int $cartPositionId = 0): ?array
    {
        $digest = \json_decode($this->build($this->structure->read($productId, $cartPositionId)), true);

        return \is_array($digest) ? $digest : null;
    }

    /**
     * What the store writes about the product beyond its questions: the descriptions and the detail panes, as
     * plain text.
     *
     * @return array<string, mixed> description, longDescription, detailPanes: each only when there is some
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getProductKnowledge')]
    public function getProductKnowledge(int $productId): array
    {
        $out = [];

        try {
            $product = $this->readProduct($productId);
            $record = \is_object($product) ? \get_object_vars($product) : [];

            if (!empty($record['description']) && \trim(\strip_tags(LooseValue::text($record['description']))) !== '') {
                $out['description'] = \trim(\strip_tags(LooseValue::text($record['description'])));
            }

            if (!empty($record['longdescription']) && \trim(\strip_tags(LooseValue::text($record['longdescription']))) !== '') {
                $out['longDescription'] = \trim(\strip_tags(LooseValue::text($record['longdescription'])));
            }

            foreach (LooseValue::items($this->readDetailPanes($productId)) as $pane) {
                $pane = \is_object($pane) ? \get_object_vars($pane) : [];
                $heading = \trim(\strip_tags(LooseValue::text($pane['heading'] ?? null)));
                $content = \trim(\strip_tags(LooseValue::text($pane['content'] ?? null)));

                if ($content === '' && $heading === '') {
                    continue;
                }

                $out['detailPanes'][] = ['heading' => $heading, 'content' => $content];
            }
        } catch (Exception $e) {
            KLog::log('Chat advisor product knowledge lookup failed: ' . $e->getMessage(), 'warning');
        }

        return $out;
    }

    /**
     * @param object $cached The product's record as the cache keeps it
     * @return array<array-key, mixed> What an AI agent is told about the product
     */
    protected function projectShared(object $cached): array
    {
        return LooseValue::items(ConfigboxStorefrontCatalogHelper::projectProduct($cached));
    }

    /**
     * @return mixed The product as the storefront reads it (description, longdescription ...)
     * @throws Exception
     */
    protected function readProduct(int $productId): mixed
    {
        $model = KenedoModel::getModel('ConfigboxModelProduct');

        return \method_exists($model, 'getProduct') ? $model->getProduct($productId) : null;
    }

    /**
     * @return mixed The product's detail panes (heading, content), in their order
     * @throws Exception
     */
    protected function readDetailPanes(int $productId): mixed
    {
        $model = $this->getDetailPanesModel();

        if (!\method_exists($model, 'getRecords')) {
            return [];
        }

        return $model->getRecords(
            ['productdetailpanes.product_id' => $productId],
            [],
            ['propertyName' => 'productdetailpanes.ordering', 'direction' => 'ASC']
        );
    }

    /**
     * @return object The model of the products' detail panes
     * @throws Exception
     */
    protected function getDetailPanesModel(): object
    {
        return KenedoModel::getModel('ConfigboxModelProductDetailPanes');
    }
}
