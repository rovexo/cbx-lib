<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Finder;

use ConfigboxStorefrontCatalogHelper;
use Exception;
use KenedoModel;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\PriceVisibility;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\ProductStructure;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\RuleSentences;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationSources;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\PromptText;
use Rovexo\CbxCore\Catalog\Products\ProductRecords;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Throwable;

/**
 * The long form of one product for the product finder (get_product_details): its index entry, what an AI agent
 * is told about it (picture, identifiers, lead time, the store's advice, detail panes), its descriptions in
 * full, what its configurator asks (questions, choices, what the store writes about them and each rule in
 * words) and the names of its information sources.
 *
 * The index holds every product in a line; this is the depth, fetched for the two or three candidates.
 * The order of the keys is the order the model is given them in.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Finder\ProductDetails` in
 * `<customization>/src/Assistant/Advisor/Finder/`.
 */
class ProductDetails
{
    /** A product's questions past this many are left out */
    protected const MAX_QUESTIONS = 60;

    /** A question's choices past this many are counted, not listed */
    protected const MAX_CHOICES = 25;

    public function __construct(
        protected CatalogIndex $index,
        protected InformationSources $sources,
        protected ProductStructure $structure,
        protected RuleSentences $rules,
        protected PromptText $promptText,
        protected ProductRecords $productRecords,
        protected PriceVisibility $priceVisibility
    ) {
    }

    /**
     * @return array{ok: true, product: array<array-key, mixed>} A product outside the visitor's catalog comes
     *         without its index entry
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::buildProductDetails')]
    public function build(int $productId): array
    {
        $index = $this->index->get();
        $entry = $index[$productId] ?? [];

        $details = $entry;

        try {
            $product = $this->readProduct($productId);
        } catch (Exception $e) {
            $product = null;
        }

        // THE SAME PRODUCT INFORMATION AN AI AGENT GETS, from the same builder
        try {
            $cached = $this->productRecords->get($productId);

            if ($cached) {
                $shared = $this->projectDetails($cached);

                foreach (['imageUrl', 'imageAlt', 'identifiers', 'orderUnit', 'leadTimeDays', 'baseWeight', 'aiAdvice', 'priceStatus', 'priceNote', 'detailPanes'] as $key) {
                    if (isset($shared[$key])) {
                        $details[$key] = $shared[$key];
                    }
                }

                if (!$this->priceVisibility->canSee()) {
                    $details['priceStatus'] = ConfigboxStorefrontCatalogHelper::PRICE_ON_REQUEST;
                }
            }
        } catch (Throwable $e) {
            KLog::log('Chat advisor could not read the shared product details of product ' . $productId . ': ' . $e->getMessage(), 'warning');
        }

        if ($product) {
            $record = \is_object($product) ? \get_object_vars($product) : [];
            $description = $this->promptText->shorten(LooseValue::text($record['description'] ?? null), 0);
            $longDescription = $this->promptText->shorten(LooseValue::text($record['longdescription'] ?? null), 0);

            if ($description !== '') {
                $details['description'] = $description;
            }

            if ($longDescription !== '' && $longDescription !== $description) {
                $details['longDescription'] = $longDescription;
            }
        }

        $asks = [];

        try {
            $structure = $this->structure->read($productId, 0);
            $productRules = $this->rules->ofProduct($productId);

            foreach (LooseValue::items($structure['pages'] ?? null) as $page) {
                foreach (LooseValue::items(LooseValue::items($page)['questions'] ?? null) as $question) {
                    $question = LooseValue::items($question);
                    $questionTitle = LooseValue::text($question['title'] ?? null);
                    $choices = [];
                    $choiceNotes = [];
                    $ruled = $productRules[LooseValue::number($question['id'] ?? null)] ?? null;

                    foreach (LooseValue::items($question['answers'] ?? null) as $answer) {
                        $answer = LooseValue::items($answer);
                        $answerTitle = LooseValue::text($answer['title'] ?? null);
                        $choices[] = $answerTitle;

                        $note = [];
                        $says = $this->promptText->shorten(isset($answer['description']) ? LooseValue::text($answer['description']) : '', 300);

                        if ($says !== '') {
                            $note['says'] = $says;
                        }

                        $answerId = LooseValue::number($answer['id'] ?? null);
                        $when = ($ruled && isset($ruled['answers'][$answerId])) ? $this->rules->inWords(LooseValue::items($ruled['answers'][$answerId]), $answerTitle) : '';

                        if ($when !== '') {
                            $note['availableWhen'] = $when;
                        }

                        if ($note) {
                            $choiceNotes[] = ['choice' => $answerTitle] + $note;
                        }
                    }

                    $ask = ['question' => $questionTitle];

                    $questionRule = $ruled ? LooseValue::items($ruled['rule']) : [];
                    $questionWhen = !empty($questionRule['hasRule']) ? $this->rules->inWords($questionRule, $questionTitle) : '';

                    if ($questionWhen !== '') {
                        $ask['availableWhen'] = $questionWhen;
                    }

                    $guide = $this->promptText->shorten(isset($question['description']) ? LooseValue::text($question['description']) : '', 500);

                    if ($guide !== '') {
                        $ask['guide'] = $guide;
                    }

                    if (\count($choices)) {
                        $ask['choices'] = \array_slice($choices, 0, static::MAX_CHOICES);

                        if (\count($choices) > static::MAX_CHOICES) {
                            $ask['moreChoices'] = \count($choices) - static::MAX_CHOICES;
                        }
                    }

                    if ($choiceNotes) {
                        $ask['choiceNotes'] = \array_slice($choiceNotes, 0, static::MAX_CHOICES);
                    }

                    $asks[] = $ask;

                    if (\count($asks) >= static::MAX_QUESTIONS) {
                        break 2;
                    }
                }
            }
        } catch (Exception $e) {
            KLog::log('Chat advisor could not read the structure of product ' . $productId . ' for the product finder: ' . $e->getMessage(), 'warning');
        }

        if (\count($asks)) {
            $details['configuratorAsks'] = $asks;
        }

        $sources = [];

        foreach ($this->sources->getOfProduct($productId) as $source) {
            $sources[] = [
                'id' => $source['id'],
                'title' => $source['title'],
                'description' => $source['description'],
                'readable' => ($source['mode'] === 'fetch'),
            ];
        }

        if (\count($sources)) {
            $details['informationSources'] = $sources;
        }

        return ['ok' => true, 'product' => $details];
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
     * @param object $cached The product's record as the cache keeps it
     * @return array<array-key, mixed> What an AI agent is told about the product in full
     */
    protected function projectDetails(object $cached): array
    {
        return LooseValue::items(ConfigboxStorefrontCatalogHelper::getProductDetails($cached));
    }
}
