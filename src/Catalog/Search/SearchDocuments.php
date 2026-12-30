<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use Exception;
use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationReader;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Throwable;

/**
 * What one product says to a search, in one language: the text a result shows (title, summary, link, picture) and a list
 * of FIELDS, each with how much it counts. Every search is fed from here: Joomla's Smart Search, the searches of
 * WordPress and Magento, CBX's own. Turning a document into what an engine wants is the host's part.
 *
 * A store adds fields of its own, and changes the weight of the built-in ones or drops them, in the event
 * onConfigboxGetSearchIndexFields($productId, $languageTag), which returns declarations (SearchFields::normalize()).
 *
 * @see docs/customization/com_configbox_site_search.md
 * @phpstan-import-type Field from SearchFields
 * @phpstan-type Document array{productId: int, languageTag: string, title: string, summary: string, body: string, route: string, imageUrl: string, fields: list<Field>}
 */
class SearchDocuments
{
    public const EVENT_FIELDS = 'onConfigboxGetSearchIndexFields';

    public function __construct(
        protected Database $database,
        protected IndexableProducts $products,
        protected VisibleRecords $records,
        protected TranslatedTexts $texts,
        protected ResultLinks $links,
        protected SearchFields $fields,
        protected SearchableProperties $properties,
        protected InformationReader $information,
        protected PlainText $plainText
    ) {
    }

    /**
     * @param string $languageTag e.g. de-DE
     * @param bool $logMissingTitle False for a reader that runs on every search: who fills an index has logged a missing
     *                              translation once already
     * @return Document|null Null for a product a search may not list, and for one without a title in that language.
     *                       `summary` and `body` are plain text, `route` is a plain address (ResultLinks), `imageUrl` a path from the site's root or ''
     * @throws Exception
     */
    #[LegacyName('ConfigboxSearchIndexHelper::getDocument')]
    public function get(int $productId, string $languageTag, bool $logMissingTitle = true): ?array
    {
        if (!$this->products->has($productId)) {
            return null;
        }

        $values = $this->database->getRow('SELECT `sku`, `prod_image`, `product_details_page_type` FROM `#__cbx_products` WHERE `id` = :id', ['id' => $productId]);

        if ($values === null) {
            return null;
        }

        $product = new Row($values);
        $title = \trim($this->texts->get(TranslatedTexts::PRODUCT_TITLE, $productId, $languageTag));

        if ($title === '') {
            // A result without a title is an empty line. Better absent, and logged: the store forgot a translation.
            if ($logMissingTitle) {
                KLog::log('Site search skipped product ' . $productId . ' in ' . $languageTag . ': it has no title in that language.', 'warning');
            }

            return null;
        }

        $description = $this->plainText->of($this->texts->get(TranslatedTexts::PRODUCT_DESCRIPTION, $productId, $languageTag));
        $longDescription = $this->plainText->of($this->texts->get(TranslatedTexts::PRODUCT_LONG_DESCRIPTION, $productId, $languageTag));
        $listIds = $this->records->getListIds($productId);

        $fields = $this->getBuiltInFields($productId, $languageTag, [
            'title' => $title,
            'sku' => $product->string('sku'),
            'description' => $description,
            'longdescription' => $longDescription,
            'lists' => $this->texts->getAll(TranslatedTexts::LIST_TITLE, $listIds, $languageTag),
        ]);
        $fields = \array_replace($fields, $this->properties->getFields($productId, $languageTag));

        return [
            'productId' => $productId,
            'languageTag' => $languageTag,
            'title' => $title,
            'summary' => $description,
            'body' => $longDescription,
            'route' => $this->links->getRoute($productId, $product->string('product_details_page_type'), $listIds, $languageTag),
            'imageUrl' => $this->links->getImagePath($product->string('prod_image')),
            'fields' => $this->askObservers($fields, $productId, $languageTag),
        ];
    }

    /**
     * How the built-in fields count. A field without a value stays in here: the store's observers come after.
     *
     * @return array<string, array{context: string, boost?: int, taxonomy?: string}> Field id => its declaration
     */
    protected function getBuiltInDeclarations(): array
    {
        return [
            'title' => ['context' => SearchFields::CONTEXT_TITLE],
            'sku' => ['context' => SearchFields::CONTEXT_META, 'boost' => 2],
            'description' => ['context' => SearchFields::CONTEXT_TEXT],
            'longdescription' => ['context' => SearchFields::CONTEXT_TEXT],
            // The store's own categories are the words a visitor types first ("pendants"), and a filter of the advanced search
            'lists' => ['context' => SearchFields::CONTEXT_META, 'taxonomy' => 'Product list'],
            // What the configurator offers. Who searches for "oak" wants the table that comes in oak, but a choice is not what
            // the product IS, so it counts least.
            'questions' => ['context' => SearchFields::CONTEXT_MISC],
            'answers' => ['context' => SearchFields::CONTEXT_MISC],
            // The store's line that tells products apart ("Linear · Suspended · 3000K/4000K"), from its information sources
            'information_summary' => ['context' => SearchFields::CONTEXT_TEXT],
        ];
    }

    /**
     * @param array<string, string|array<int, string>> $values The values that are read already, by the field's id
     * @return array<string, Field> By their ids
     * @throws Exception
     */
    protected function getBuiltInFields(int $productId, string $languageTag, array $values): array
    {
        $values += [
            'questions' => $this->texts->getAll(TranslatedTexts::QUESTION_TITLE, $this->records->getQuestionIds($productId), $languageTag),
            'answers' => $this->texts->getAll(TranslatedTexts::ANSWER_TITLE, $this->records->getAnswerIds($productId), $languageTag),
            'information_summary' => $this->information->getSummaryLine($productId, $languageTag),
        ];

        $fields = [];

        foreach ($this->getBuiltInDeclarations() as $id => $declaration) {
            $field = $this->fields->normalize(['id' => $id, 'values' => $values[$id] ?? []] + $declaration, 'core');

            if ($field !== null) {
                $fields[$field['id']] = $field;
            }
        }

        return $fields;
    }

    /**
     * An observer that throws costs its fields and never the product's place in the search.
     *
     * @param array<string, Field> $fields By their ids
     * @return list<Field> With those of the store, without the empty ones
     */
    protected function askObservers(array $fields, int $productId, string $languageTag): array
    {
        try {
            $answers = KenedoObserver::triggerEvent(static::EVENT_FIELDS, [$productId, $languageTag]);
        } catch (Throwable $e) {
            KLog::log('Site search: an observer threw in ' . static::EVENT_FIELDS . ' for product ' . $productId . ' (' . $languageTag . '), so the product is indexed with its built-in fields only: ' . $e->getMessage(), 'error');
            $answers = [];
        }

        foreach (\is_array($answers) ? $answers : [] as $observer => $declarations) {
            foreach (\is_array($declarations) ? $declarations : [] as $declaration) {
                $field = $this->fields->normalize($declaration, (string) $observer);

                // An empty one replaces too: that is how a store drops a built-in field
                if ($field !== null) {
                    $fields[$field['id']] = $field;
                }
            }
        }

        return \array_values(\array_filter($fields, static fn (array $field): bool => $field['values'] !== []));
    }
}
