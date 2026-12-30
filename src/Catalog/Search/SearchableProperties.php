<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use Exception;
use KenedoModel;
use KenedoObserver;
use KenedoProperty;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Throwable;

/**
 * The properties of a product and of its pages, questions and answers that a search reads. None is read because it is
 * there: a store declares it, in one of two ways.
 *
 * 1. In the property's definition, with the key `siteSearch`: the place for a property the store adds itself
 *    (model_property_customization).
 *        'siteSearch' => ['context' => 'meta', 'boost' => 2]    or 'siteSearch' => true
 * 2. In the event onConfigboxGetSearchIndexProperties, with a list of declarations that name model and property: for a
 *    property of CBX, whose definition a store cannot add to without replacing it.
 *        ['model' => 'answers', 'property' => 'sku', 'context' => 'meta', 'boost' => 2]
 *    It wins over the definition; 'siteSearch' => false in it switches one off.
 *
 * Every declared property is ONE field, `<model>_<property>` (answers_sku), with the values of all the product's records
 * of that model. A store can change its weight or drop it by that id in onConfigboxGetSearchIndexFields.
 *
 * @phpstan-type Declaration array{id: string, context: mixed, boost: mixed, taxonomy: mixed}
 * @phpstan-import-type Field from SearchFields
 */
class SearchableProperties
{
    public const EVENT = 'onConfigboxGetSearchIndexProperties';

    /** @var array<string, string> Model name => class: the product and its child entries */
    public const MODELS = [
        'products' => 'ConfigboxModelProducts',
        'pages' => 'ConfigboxModelPages',
        'questions' => 'ConfigboxModelQuestions',
        'answers' => 'ConfigboxModelAnswers',
    ];

    /**
     * The property types that store a text a visitor could type. A join stores an id, a boolean a flag, a file a path.
     * Dropdowns and radios store a key whose label is in the language of whoever fills the index: every language would
     * get the same one.
     */
    public const TYPES = ['string', 'translatable', 'number'];

    /** @var array<string, array<string, Declaration>>|null */
    protected ?array $declarations = null;

    public function __construct(protected VisibleRecords $records, protected SearchFields $fields, protected PlainText $plainText)
    {
    }

    /**
     * @return array<string, array<string, Declaration>> Model name => property name => how it is searched
     */
    #[LegacyName('ConfigboxSearchIndexHelper::getSearchableProperties')]
    public function getAll(): array
    {
        return $this->declarations ??= $this->check($this->askObservers($this->readDefinitions()));
    }

    /**
     * A field per searchable property that has a value. Without a declaration no model is loaded.
     *
     * @return array<string, Field> By their ids
     * @throws Exception
     */
    public function getFields(int $productId, string $languageTag): array
    {
        $fields = [];

        foreach ($this->getAll() as $modelName => $declarations) {
            $values = $this->readValues($modelName, \array_keys($declarations), $productId, $languageTag);

            foreach ($declarations as $propertyName => $declaration) {
                $field = $this->fields->normalize($declaration + ['values' => $values[$propertyName] ?? []], 'property ' . $modelName . '.' . $propertyName);

                if ($field !== null && $field['values'] !== []) {
                    $fields[$field['id']] = $field;
                }
            }
        }

        return $fields;
    }

    /**
     * @return array<array-key, array<array-key, array<array-key, mixed>>> Model name => property name => declaration
     */
    protected function readDefinitions(): array
    {
        $declared = [];

        foreach (static::MODELS as $modelName => $className) {
            foreach ($this->getPropertiesOf($className) as $propertyName => $property) {
                $search = $property->getPropertyDefinition('siteSearch', null);

                if ($search !== null && $search !== false) {
                    $declared[$modelName][$propertyName] = \is_array($search) ? $search : [];
                }
            }
        }

        return $declared;
    }

    /**
     * @param array<array-key, array<array-key, array<array-key, mixed>>> $declared
     * @return array<array-key, array<array-key, array<array-key, mixed>>>
     */
    protected function askObservers(array $declared): array
    {
        try {
            $answers = KenedoObserver::triggerEvent(static::EVENT, []);
        } catch (Throwable $e) {
            KLog::log('Site search: an observer threw in ' . static::EVENT . ', so only properties declared in their definitions are indexed: ' . $e->getMessage(), 'error');

            return $declared;
        }

        foreach (\is_array($answers) ? $answers : [] as $observer => $declarations) {
            foreach (\is_array($declarations) ? $declarations : [] as $declaration) {
                $declaration = \is_array($declaration) ? $declaration : [];
                $modelName = $this->nameOf($declaration, 'model');
                $propertyName = $this->nameOf($declaration, 'property');

                if ($modelName === '' || $propertyName === '') {
                    KLog::log('Site search: a property declaration from ' . $observer . ' does not name both model and property, and is ignored.', 'warning');
                    continue;
                }

                // 'search' is the name the switch had at first
                if (($declaration['siteSearch'] ?? $declaration['search'] ?? null) === false) {
                    unset($declared[$modelName][$propertyName]);
                    continue;
                }

                $declared[$modelName][$propertyName] = $declaration;
            }
        }

        return $declared;
    }

    /**
     * @param array<array-key, array<array-key, array<array-key, mixed>>> $declared
     * @return array<string, array<string, Declaration>> Those a search can read; the others are logged
     */
    protected function check(array $declared): array
    {
        $searchable = [];

        foreach ($declared as $modelName => $declarations) {
            if (!isset(static::MODELS[$modelName])) {
                KLog::log('Site search: properties of model "' . $modelName . '" were declared searchable, but only ' . \implode(', ', \array_keys(static::MODELS)) . ' can be.', 'warning');
                continue;
            }

            $properties = $this->getPropertiesOf(static::MODELS[$modelName]);

            foreach ($declarations as $propertyName => $declaration) {
                if (!isset($properties[$propertyName])) {
                    KLog::log('Site search: property "' . $propertyName . '" was declared searchable, but model "' . $modelName . '" has no such property.', 'warning');
                    continue;
                }

                $type = $properties[$propertyName]->getType();

                if (!\in_array($type, static::TYPES, true)) {
                    KLog::log('Site search: property "' . $modelName . '.' . $propertyName . '" was declared searchable, but its type "' . $type . '" stores no searchable text (only ' . \implode(', ', static::TYPES) . ' do). Supply its text through onConfigboxGetSearchIndexFields instead.', 'warning');
                    continue;
                }

                $searchable[$modelName][(string) $propertyName] = [
                    'id' => $modelName . '_' . \strtolower((string) $propertyName),
                    'context' => $declaration['context'] ?? SearchFields::CONTEXT_META,
                    'boost' => $declaration['boost'] ?? 1,
                    'taxonomy' => $declaration['taxonomy'] ?? '',
                ];
            }
        }

        return $searchable;
    }

    /**
     * Through the model and not from its table: a store's property may be in a table of its own or among the
     * translated texts, and the model knows where.
     *
     * @param list<string> $propertyNames
     * @return array<string, list<string>> Property name => the values of the product's records, without the empty ones
     * @throws Exception
     */
    protected function readValues(string $modelName, array $propertyNames, int $productId, string $languageTag): array
    {
        $recordIds = $this->records->getIds($modelName, $productId);

        if ($recordIds === []) {
            return [];
        }

        $records = KenedoModel::getModel(static::MODELS[$modelName])->getRecords([$modelName . '.id' => $recordIds], [], [], $languageTag);
        $values = [];

        foreach (\is_array($records) ? $records : [] as $record) {
            foreach ($propertyNames as $propertyName) {
                $value = $record->{$propertyName} ?? null;
                $text = \is_scalar($value) ? $this->plainText->of((string) $value) : '';

                if ($text !== '') {
                    $values[$propertyName][] = $text;
                }
            }
        }

        return $values;
    }

    /**
     * @return array<string, KenedoProperty>
     */
    protected function getPropertiesOf(string $className): array
    {
        return KenedoModel::getModel($className)->getProperties();
    }

    /**
     * @param array<array-key, mixed> $declaration
     */
    protected function nameOf(array $declaration, string $key): string
    {
        $name = $declaration[$key] ?? '';

        return \is_scalar($name) ? (string) $name : '';
    }
}
