<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use KenedoModel;
use KenedoObserver;
use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Api\Tokens\EntityAreas;
use Rovexo\CbxCore\Framework\Compat\OldNames;
use Rovexo\CbxCore\Framework\Mvc\ClassLocator;
use Rovexo\CbxCore\Framework\Mvc\ClassNames;
use Rovexo\CbxCore\Framework\Properties\Types\TranslatableProperty;
use Throwable;

/**
 * Every field of the store whose texts are kept per language, the store's own among them. Nothing is listed by hand:
 * the models say it through getProperties(), so these are found without a word:
 *
 * - fields a store adds to CBX's models (model_property_customization/<model>.php),
 * - the fields of a store's own models (models/),
 * - fields with a property type of the store that extends the translatable one, whatever it is called.
 *
 * In a property's definition a store may say `'translationGroup'` (a group of TranslationGroups, or 'none' to keep
 * the field out) and `'translationHint'` (a sentence for the translator).
 *
 * Event: onConfigboxGetTranslatableFields(&$fields) - TranslatableField objects by type; an observer adds, replaces
 * or removes one, for texts that are stored by code of its own.
 */
class TranslatableFields
{
    /** @var array<int, TranslatableField>|null */
    protected ?array $fields = null;

    /** @var array<int, list<string>> */
    protected array $shared = [];

    public function __construct(protected ClassLocator $locator, protected TranslationGroups $groups, protected EntityAreas $areas)
    {
    }

    /**
     * @return array<int, TranslatableField> By type, in the order of the groups
     */
    public function getAll(): array
    {
        if ($this->fields !== null) {
            return $this->fields;
        }

        $fields = [];

        foreach ($this->getModels() as $model) {
            foreach ($this->readModel($model) as $field) {
                $first = $fields[$field->type] ?? null;

                if ($first === null) {
                    $fields[$field->type] = $field;
                } elseif ($first->table !== $field->table || $first->property !== $field->property) {
                    // Two fields with one type write into the same rows: the text is translated once, for both
                    $this->shared[$field->type] = [...($this->shared[$field->type] ?? [$this->nameOf($first)]), $this->nameOf($field)];
                }
            }
        }

        KenedoObserver::triggerEvent('onConfigboxGetTranslatableFields', [&$fields]);

        $order = \array_flip(\array_keys($this->groups->getAll()));
        \uasort($fields, static fn (TranslatableField $a, TranslatableField $b): int => [$order[$a->group] ?? 99, $a->type] <=> [$order[$b->group] ?? 99, $b->type]);

        return $this->fields = $fields;
    }

    /**
     * @param list<string> $groups
     * @return array<int, TranslatableField>
     */
    public function getOfGroups(array $groups): array
    {
        return \array_filter($this->getAll(), static fn (TranslatableField $field): bool => \in_array($field->group, $groups, true));
    }

    public function get(int $type): ?TranslatableField
    {
        return $this->getAll()[$type] ?? null;
    }

    /**
     * @return array<int, list<string>> Types more than one field uses (a mistake of a store's code: saving one field
     *                                  overwrites the other), with the fields as model.property
     */
    public function getShared(): array
    {
        $this->getAll();

        return $this->shared;
    }

    /**
     * @return list<TranslatableField>
     */
    protected function readModel(KenedoModel $model): array
    {
        try {
            $slug = ClassNames::slugOf(OldNames::of($model), ClassNames::MODEL);
            $table = (string) $model->getTableName();
            $entity = (string) $model->getEntityName();
            $properties = $model->getProperties();
            $key = (string) $model->getTableKey();
        } catch (Throwable $e) {
            KLog::log('Translation: the fields of ' . \get_class($model) . ' could not be read: ' . $e->getMessage(), 'error');

            return [];
        }

        $fields = [];

        foreach ($properties as $property) {
            // By class: a store's own type extends it under another name
            if (!$property instanceof TranslatableProperty) {
                continue;
            }

            $type = $this->readNumber($property->getPropertyDefinition('langType', 0));
            $name = (string) $property->propertyName;
            $group = $this->groups->getOf($slug, $name, $this->readText($property->getPropertyDefinition('translationGroup', '')));

            if ($type === 0 || $table === '' || $group === TranslationGroups::NONE) {
                continue;
            }

            $label = \trim(\strip_tags($this->readText($property->getPropertyDefinition('label', ''))));
            $fields[] = new TranslatableField(
                $type,
                $slug,
                $table,
                $key,
                $name,
                ($label === '') ? $name : $label,
                $group,
                $this->areas->getOf($entity, $model),
                $this->readText($property->getPropertyDefinition('translationHint', '')),
                $this->getInput($property)
            );
        }

        return $fields;
    }

    /**
     * @return iterable<KenedoModel> CBX's models and the store's, each once
     */
    protected function getModels(): iterable
    {
        $names = $this->locator->getCoreShortNames('model');
        $files = \glob(KenedoPlatform::p()->getDirCustomization() . '/models/*.php');

        foreach (\is_array($files) ? $files : [] as $file) {
            $names[] = \basename($file, '.php');
        }

        $seen = [];

        foreach ($names as $name) {
            try {
                $model = KenedoModel::getModel('ConfigboxModel' . $name);
            } catch (Throwable $e) {
                KLog::log('Translation: the model "' . $name . '" could not be loaded: ' . $e->getMessage(), 'error');
                continue;
            }

            if ($model instanceof KenedoModel && !isset($seen[\get_class($model)])) {
                $seen[\get_class($model)] = true;
                yield $model;
            }
        }
    }

    /**
     * @return string TranslatableField::PLAIN, HTML or RAW: what the form of the record lets people write
     */
    protected function getInput(TranslatableProperty $property): string
    {
        $options = $property->getPropertyDefinition('optionTags', []);
        $options = \is_array($options) ? $options : [];

        return isset($options['ALLOW_RAW']) ? TranslatableField::RAW : (isset($options['ALLOW_HTML']) ? TranslatableField::HTML : TranslatableField::PLAIN);
    }

    protected function nameOf(TranslatableField $field): string
    {
        return $field->model . '.' . $field->property;
    }

    protected function readText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    protected function readNumber(mixed $value): int
    {
        return \is_numeric($value) ? (int) $value : 0;
    }
}
