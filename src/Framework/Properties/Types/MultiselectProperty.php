<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Links\Assignments;
use Rovexo\CbxCore\Framework\Properties\Links\AssignmentTable;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Types\MultiselectProperty as KenedoPropertyMultiselect;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_values;
use function asort;
use function count;
use function defined;
use function get_class;
use function implode;
use function is_array;
use function is_numeric;
use function method_exists;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyMultiselect')]
class MultiselectProperty extends KenedoProperty
{
    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/multiselect.css'];
    }

    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/multiselect::initOnce'];
    }

    /**
     * @var string The model class you connect via multiselect
     */
    protected $modelClass;

    /**
     * @var string The model class' method that gives you the possible records to connect
     */
    protected $modelMethod;

    /**
     * @var string The name of the xref table (using #__ as table prefix placeholder)
     */
    protected $xrefTable;
    /**
     * @var string The foreign key column name in the xref table for the other table's rows (other table = table of the model you connect)
     */
    protected $fkOther;

    /**
     * @var string The foreign key column name in the xref table for the base table's rows (base table = table of that property's model)
     */
    protected $fkOwn;

    /**
     * @var string Primary key column name of the base table
     */
    protected $keyOwn;

    /**
     * @var string The primary key column name of the other table
     */
    protected $keyOther;

    /**
     * @var string The name of the other model's property you want to use for displaying records in the multi-select
     */
    protected $displayColumnOther;

    /**
     * @var string The name of the other table (using #__ as table prefix placeholder)
     */
    protected $tableOther;

    /**
     * @var boolean Indicates if the xref table supports ordering (the xref table needs a column called 'ordering')
     */
    protected $usesOrdering;

    /**
     * @var boolean Indicates if the multi-select edit form shall show checkboxes or an HTML select with multiple choice
     */
    protected $asCheckboxes;

    /**
     * @var boolean Indicates if the activeLanguage hack is needed.
     */
    protected $activeLanguageHack;

    /**
     * The hidden input the template posts next to the inputs, so that nothing chosen is a choice, not "unchanged".
     *
     * @return string
     */
    public function getRequestMarkerName()
    {
        return $this->propertyName.'_submitted';
    }

    /**
     * This method takes in the selected records from the request (the prop's store method will remove it again after
     * storing)
     * @return void
     * @see KenedoPropertyMultiselect::store()
     * @param stdClass $data
     */
    public function getDataFromRequest(&$data)
    {
        $data->{$this->propertyName} = KRequest::getArray($this->propertyName);
    }

    public function getDataKeysForBaseTable($data)
    {
        return [];
    }

    /**
     * Stores the assignments. A field that is not part of the data leaves them as they are; an empty set removes them.
     *
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $values = $this->getSubmittedXrefValues($data);

        if ($values !== null) {
            $table = AssignmentTable::ofProperty($this);
            $recordId = $table->belongsToRecords() ? (int) $data->{Settings::of($this)->getText('keyOwn')} : 0;
            Cbx::get(Assignments::class)->replace($table, $recordId, $this->toKeys($values));
        }

        return true;
    }

    /**
     * Gives the copy of a record the same assignments.
     *
     * @param object $data The record that is copied
     * @param int $newId
     * @param int $oldId
     * @return bool
     * @throws \Exception When the definition does not fit the record, or an assignment has no id
     */
    public function copy($data, $newId, $oldId)
    {
        $values = $this->getSubmittedXrefValues($data);

        // Nothing recorded for this property on the source record - there is nothing to copy.
        if ($values === null) {
            return true;
        }

        $key = Settings::of($this)->getText('keyOwn');

        if (empty($data->{$key})) {
            throw new FrameworkException(sprintf('The multi-select field "%s" of %s cannot be copied: the record has no "%s" (setting keyOwn).', $this->propertyName, get_class($this->model), $key));
        }

        $keys = $this->toKeys($values);

        if (in_array('', $keys, true) || in_array('0', $keys, true)) {
            throw new FrameworkException(sprintf('The multi-select field "%s" of %s cannot be copied: one of its values is empty.', $this->propertyName, get_class($this->model)));
        }

        Cbx::get(Assignments::class)->copy(AssignmentTable::ofProperty($this), (int) $data->{$key}, (int) $newId, $keys);

        return true;
    }

    /**
     * Removes the assignments of a record that is deleted.
     *
     * @param int $id
     * @param string $tableName
     * @return bool
     */
    public function delete($id, $tableName)
    {
        $table = AssignmentTable::ofProperty($this);

        if ($table->name !== '' && $table->belongsToRecords()) {
            Cbx::get(Assignments::class)->deleteOf($table, (int) $id);
        }

        return true;
    }

    /**
     * @param object $data
     * @return bool
     */
    public function check($data)
    {
        return true;
    }

    /**
     * Values for this prop instead come from appendDataForGetRecord
     * @see appendDataForGetRecord
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     *
     * @return string[]
     */
    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        return [];
    }

    /**
     * Records that have one of the values assigned.
     *
     * @param array<string, mixed> $filters
     * @return string[]
     */
    public function getWheres($filters)
    {
        $db = KenedoPlatform::getDb();
        $table = AssignmentTable::ofProperty($this);
        $wheres = [];

        foreach ($filters as $filterName => $searched) {
            if (!$this->filterNameApplies($filterName)) {
                continue;
            }

            $values = array_map(static fn ($value) => is_numeric($value) ? $value : "'".$db->getEscaped($value)."'", is_array($searched) ? $searched : [$searched]);
            $alias = $this->model->getProperties()[$this->model->getTableKey()]->getTableAlias();

            $wheres[] = '`'.$alias.'`.`'.Settings::of($this)->getText('keyOwn').'` IN (SELECT `'.$table->ownColumn.'` FROM `'.$table->name.'` WHERE `'.$table->otherColumn.'` IN ('.($values ? implode(',', $values) : 'NULL').'))';
        }

        return $wheres;
    }

    /**
     * Adds the array of assigned ids to the record, each cast like the referenced key on its own
     * model's read (@see getItemCast()): country, zone, list and customer group ids are numbers, the
     * active languages' tags stay strings.
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        // Safeguard, just in case there is a chance for having the method run twice
        if (empty($data->{$this->propertyName})) {
            $colKey = $this->getPropertyDefinition('keyOwn');
            $recordId = $data->{$colKey};
            $data->{$this->getSelectAlias()} = $this->castItems($this->getAssignments($recordId));
        }
        parent::appendDataForGetRecord($data);
    }

    /**
     * How a read hands each assigned id over: the cast of the referenced key ('keyOther') on the
     * referenced model (KenedoProperty::getReadCast()) - 'int' for an id column, null where the key
     * is text or the model declares no such property.
     *
     * The record's value only. getAssignments() keeps answering what the xref table holds, for the
     * callers that read it directly.
     *
     * @return string|null 'int', 'float' or null
     */
    public function getItemCast()
    {
        $modelClass = Settings::of($this)->getText('modelClass');
        $keyOther = Settings::of($this)->getText('keyOther');

        if (!$modelClass || !$keyOther) {
            return null;
        }

        $props = KenedoModel::getModel($modelClass)->getProperties();

        if (empty($props[$keyOther])) {
            return null;
        }

        return $props[$keyOther]->getReadCast();
    }

    /**
     * @param array<array-key, mixed> $values As getAssignments() returns them
     * @return array<array-key, mixed> The same values, cast per getItemCast()
     */
    protected function castItems($values)
    {
        $cast = $this->getItemCast();

        if ($cast === null || !is_array($values)) {
            return $values;
        }

        $items = [];
        foreach ($values as $key => $value) {
            $items[$key] = is_scalar($value) ? (($cast === 'int') ? (int) $value : (float) $value) : null;
        }

        return $items;
    }

    /**
     * Reports the records this multiselect assigns, for a product transfer.
     *
     * A multiselect holds MANY references where a join holds one, so the descriptor carries `ids` and
     * `isMulti`, and the transfer expands it into one external reference per assignment.
     *
     * These are always EXTERNAL: a multiselect assigns a record to something that already exists on
     * its own terms — a product to its product lists — and an import must never create the other side.
     * Carrying the raw IDs across would put the product in whatever list happens to hold that number
     * on the target, which is silently wrong rather than visibly broken.
     *
     * @param object $record
     * @return array<array-key, mixed>|null
     * @see KenedoProperty::getExportReference
     */
    public function getExportReference($record)
    {
        $value = $record->{$this->propertyName} ?? null;

        if (empty($value) || !is_array($value)) {
            return null;
        }

        $modelClass = Settings::of($this)->getText('modelClass');

        if (!$modelClass) {
            return null;
        }

        return [
            'model'        => $modelClass,
            'modelMethod'  => $this->getPropertyDefinition('modelMethod'),
            'isMulti'      => true,
            'ids'          => array_values($value),
            // Unused for a multi reference - each ID is described separately by the transfer, which
            // looks the display value up itself.
            'id'           => null,
            'keyField'     => $this->getPropertyDefinition('keyOther'),
            'displayKey'   => $this->getPropertyDefinition('propNameDisplay'),
            'displayValue' => null,
            'isPseudo'     => false,
            'required'     => (bool)$this->getPropertyDefinition('required'),
        ];
    }

    /**
     * @return string[]
     */
    public function getJoinsForGetRecord()
    {
        $joins = [];

        // This is for adminconfig.active_languages: in this setup we just have an xref table with a column tag, we join in all of them
        // When it comes to load possible values, they come from a separate method, not dealing with the xref or the (non-existant) other table
        // If this sounds confusing, just pretend this block isn't there - it won't bite you later
        if ($this->getPropertyDefinition('activeLanguageHack', false)) {
            $joins[$this->getTableAlias()] = 'LEFT JOIN `'.Settings::of($this)->getText('xrefTable').'` AS '.$this->getTableAlias().' ON 1 = 1';
            return $joins;
        }

        return $joins;
    }

    /**
     * This one makes a custom table alias. Format is xref_(base model's name)_(joined model's name)
     * @return string
     */
    public function getTableAlias()
    {
        $joinedModel = KenedoModel::getModel(Settings::of($this)->getText('modelClass'), '');
        $joinedModel->languageTag = $this->model->languageTag;

        return 'xref_'.$this->model->getModelName().'_'.$joinedModel->getModelName();
    }

    /**
     * This makes the prop's table column the foreign key field name of the 'other table'. It's used for searching and
     * filtering, this way we get the system to search at the joined xref table's fk other. See getTableAlias to lift
     * some confusion.
     *
     * @return string
     */
    public function getTableColumnName()
    {
        return Settings::of($this)->getText('fkOther');
    }

    /**
     * @return array<array-key, string> Key of the other record => its title
     */
    public function getPossibleFilterValues()
    {
        return ['all' => KenedoProperty::getFilterAllOptionLabel($this->getListLabel())] + $this->getTitles();
    }

    /**
     * What can be assigned, in the order its model or its table gives it.
     *
     * @param string|null $languageTag The language the titles are read in, null for the current one
     * @return array<array-key, string> Key of the other record => its title
     */
    protected function getTitles($languageTag = null)
    {
        $settings = Settings::of($this);
        $key = $settings->getText('keyOther');
        $title = $settings->getText('displayColumnOther');

        if ($settings->getText('modelClass') !== '') {
            $model = KenedoModel::getModel($settings->getText('modelClass'));
            if ($languageTag !== null) {
                $model->languageTag = $languageTag;
            }
            $method = $settings->getText('modelMethod');
            $records = $model->$method();
        } else {
            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT `'.$key.'`, `'.$title.'` FROM `'.$settings->getText('tableOther').'`');
            $records = $db->loadObjectList();
        }

        $titles = [];
        foreach (is_array($records) ? $records : [] as $record) {
            $titles[$record->$key] = $record->$title;
        }

        return $titles;
    }

    /**
     * Returns the assignments for given record
     * @param int $id record ID
     * @return array<array-key, int|string|null>
     */
    public function getAssignments($id)
    {
        $table = AssignmentTable::ofProperty($this);

        return ($table->name === '') ? [] : Cbx::get(Assignments::class)->getOf($table, (int) $id);
    }

    /**
     * Helper function for the admin template. Returns all possible selectable values, formatted for KenedoHtml.
     * @return string[]|int[]
     */
    protected function getSelectableValues()
    {
        $titles = $this->getTitles($this->model->languageTag);
        asort($titles, SORT_NATURAL);

        return $titles;
    }

    /**
     * The titles of the assigned records, typed by employees: escaped text.
     *
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        return $this->getTextCellContent($record);
    }

    /**
     * Gives you a list of titles (up to 2) of assigned records
     * @param object $record
     *
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        $ids = $record->{$this->propertyName} ?? null;

        if (!is_array($ids) || !$ids) {
            return '';
        }

        $model = KenedoModel::getModel(Settings::of($this)->getText('modelClass'));
        if (!method_exists($model, 'getRecord')) {
            return '';
        }

        $title = Settings::of($this)->getText('displayColumnOther');
        $titles = [];
        foreach ($ids as $id) {
            $assigned = $model->getRecord(is_numeric($id) ? (int) $id : 0);

            if (!empty($assigned->$title)) {
                $titles[] = $assigned->$title;
            }
            if (count($titles) === 2) {
                break;
            }
        }

        $more = count($ids) - count($titles);

        return implode(', ', $titles).($more > 0 ? ' '.KText::sprintf('and %s more', $more) : '');
    }

    /**
     * Appears on records but is not a column of the model's own table.
     * @return string
     */
    public function getStorageKind()
    {
        return 'derived';
    }

    /**
     * The submitted set of xref values, normalised - or NULL when the property carries no value at
     * all.
     *
     * The distinction matters because the callers delete before they insert: NULL means the caller
     * was given no instruction and must leave the existing rows alone, while an empty array is a
     * real instruction to clear them.
     *
     * @param object $data
     * @return array<array-key, mixed>|null
     */
    protected function getSubmittedXrefValues($data)
    {
        $values = $data->{$this->propertyName} ?? null;

        if ($values === null || is_array($values)) {
            return $values;
        }

        // A single scalar is a set of one; an empty string is an explicit "none".
        return ($values === '') ? [] : [$values];
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<string> The values as keys of the table; what is no key becomes ''
     */
    protected function toKeys($values)
    {
        return array_values(array_map(static fn ($value): string => is_scalar($value) ? (string) $value : '', $values));
    }
}
