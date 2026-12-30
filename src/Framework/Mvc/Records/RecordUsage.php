<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

use KLink;
use KText;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Mvc\Model;

/**
 * Where a record is in use: what an edit form lists, and what keeps the record from being deleted.
 */
class RecordUsage
{
    public function __construct(protected Database $database, protected DeletionScope $scope)
    {
    }

    /**
     * @param array<string, array<string, array<int, array<string, mixed>>>> $places As `KenedoModel::getRecordUsageInfo()` says them:
     *                                                                              component => model name => places
     * @return array<string, list<object>> Name of the place => the records there, each with id, title and link. Without
     *                                     those that a cascading delete under way takes down as well
     */
    public function get(int $recordId, array $places): array
    {
        $usage = [];

        if ($recordId === 0) {
            return [];
        }

        foreach ($places as $component => $models) {
            foreach ($models as $modelName => $placesOfModel) {
                foreach ($placesOfModel as $place) {
                    $records = $this->getRecords($recordId, (string) $component, (string) $modelName, $place);

                    if ($records !== []) {
                        $usage[$this->text($place, 'name')] = $records;
                    }
                }
            }
        }

        return $usage;
    }

    /**
     * @param array<string, mixed> $place
     * @return list<object>
     */
    protected function getRecords(int $recordId, string $component, string $modelName, array $place): array
    {
        $model = Model::getModel($modelName);
        [$title, $join, $values] = $this->getTitle($model, $place);

        $sql = 'SELECT a.id, ' . $title . ' AS title FROM `' . $model->getTableName() . '` AS a ' . $join
            . ' WHERE `' . $this->text($place, 'fkField') . '` = :recordId';
        $values['recordId'] = $recordId;

        if ($this->text($place, 'filterField') !== '') {
            $sql .= ' AND `' . $this->text($place, 'filterField') . '` = :filterValue';
            $values['filterValue'] = $this->text($place, 'filterValue');
        }

        $records = [];

        foreach ($this->database->getRows($sql, $values) as $row) {
            $id = (string) $row['id'];

            if ($this->scope->has($modelName, (int) $id)) {
                continue;
            }

            $row['title'] = \trim((string) $row['title']) === '' ? 'ID ' . $id : $row['title'];
            $row['link'] = KLink::getRoute('index.php?option=' . $component . '&controller=' . $this->text($place, 'controller') . '&id=' . $id . '&task=edit', false);
            $records[] = (object) $row;
        }

        return $records;
    }

    /**
     * A record without a title of its own (an answer is named by its question and itself) brings the expression for
     * one and the joins it needs.
     *
     * @param array<string, mixed> $place
     * @return array{0: string, 1: string, 2: array<string, int|string>} The title's expression, the join it needs, the values of the join
     */
    protected function getTitle(Model $model, array $place): array
    {
        if ($this->text($place, 'titleSelect') !== '') {
            return [$this->text($place, 'titleSelect'), $this->text($place, 'titleJoin'), []];
        }

        $field = $this->text($place, 'titleField');
        $definition = $model->getEffectivePropertyDefinitions()[$field] ?? [];

        if (($definition['type'] ?? '') !== 'translatable') {
            return ['a.' . $field, '', []];
        }

        return [
            'str_title.text',
            'LEFT JOIN `#__cbx_strings` AS str_title ON str_title.key = a.id AND str_title.type = :textType AND str_title.language_tag = :languageTag',
            ['textType' => (int) $this->text($definition, 'langType'), 'languageTag' => KText::getLanguageTag()],
        ];
    }

    /**
     * @param array<array-key, mixed> $values
     */
    protected function text(array $values, string $key): string
    {
        $value = $values[$key] ?? '';

        return \is_scalar($value) ? (string) $value : '';
    }
}
