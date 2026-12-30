<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Html\Html as KenedoHtml;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Links\Link;
use Rovexo\CbxCore\Framework\Properties\Links\LinkChoices;
use Rovexo\CbxCore\Framework\Properties\Links\LinkExport;
use Rovexo\CbxCore\Framework\Properties\Links\LinkPicker;
use Rovexo\CbxCore\Framework\Properties\Links\LinkQuery;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\LinkedRecordTexts;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_merge;
use function defined;
use function is_array;
use function is_callable;
use function is_numeric;
use function is_object;
use function is_scalar;
use function strnatcmp;
use function trim;
use function usort;

defined('CB_VALID_ENTRY') or die();

/**
 * A link to a record of another model: the field holds its key, a list and a form show its name.
 */
#[LegacyName('KenedoPropertyJoin')]
class JoinProperty extends KenedoProperty
{
    /**
     * @var list<array{alias: string, key: string, langType: int}>|null What getLinkedTexts() answered, see appendDataForPostCaching()
     */
    protected $linkedTexts;

    /**
     * No selection is stored as NULL. A "please choose" option sends '0'; an empty select sends '', which is a value
     * of its own only where the field is not nullable (a product's `layoutname`) - on a number's column strict MySQL
     * refuses it.
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $sent = KRequest::getString($this->propertyName, null);

        $data->{$this->propertyName} = ($sent === '0' || ($sent === '' && $this->getNullable())) ? null : $sent;
    }

    /**
     * @param object $data
     * @return bool
     * @throws KenedoValidationException
     */
    public function check($data)
    {
        if ($this->isRequired() && $this->applies($data) && empty($data->{$this->propertyName})) {
            throw KenedoValidationException::forProperty($this, KText::sprintf('Field %s cannot be empty.', $this->getPropertyDefinition('label')));
        }

        return true;
    }

    /**
     * A join reference is nullable unless declared otherwise: "no selection" comes in as 0 and is
     * stored as NULL (see getDataFromRequest()), and these columns carry real FK constraints that
     * refuse a 0. A required join never reaches storage empty - check() throws first.
     *
     * @return bool
     */
    public function getDefaultNullable()
    {
        return true;
    }

    /**
     * @return Link
     */
    protected function getLink()
    {
        return Link::of($this, $this->model);
    }

    /**
     * The `pickerSearch` declaration, normalised: fields (searched and shown), threshold (records
     * in the joined table above which the select stops rendering them all and searches on the
     * server instead), limit (matches per answer), minChars (typed before the first search).
     *
     * @return array{fields: list<mixed>, threshold: int, limit: int, minChars: int}|null null when the join is a plain select
     */
    public function getPickerSearch()
    {
        return Cbx::get(LinkPicker::class)->getSettings($this->getPropertyDefinition('pickerSearch'), $this->getPropertyDefinition('propNameDisplay'));
    }

    /**
     * Whether the select searches on the server: declared with `pickerSearch`, and the joined table
     * holds more records than the threshold. Below it a searchable select of every record is the
     * better tool (it needs no round trip); above it, rendering them all is what made a 50,000-part
     * catalogue's row form take seconds to open.
     *
     * @return bool
     */
    public function usesRemotePicker()
    {
        $search = $this->getPickerSearch();

        return $search !== null && Cbx::get(LinkPicker::class)->isTooLargeForAList($this->getLink(), $search['threshold']);
    }

    /**
     * The URL the picker searches at: the adminpicker endpoint, naming this model and property.
     * The endpoint answers only for joins that declare `pickerSearch` - it is not a generic read.
     *
     * @return string
     */
    public function getPickerSearchUrl()
    {
        return Cbx::get(LinkPicker::class)->getUrl($this->model, (string) $this->propertyName);
    }

    /**
     * The label an option shows: the picker's fields joined, or the display property alone.
     *
     * @param object $record
     * @return string
     */
    public function getOptionLabel($record)
    {
        $search = $this->getPickerSearch();

        return ($search === null)
            ? (string) $record->{Settings::of($this)->getText('propNameDisplay')}
            : Cbx::get(LinkPicker::class)->joinFields($record, $search['fields']);
    }

    /**
     * The options matching a typed term, for the remote picker: the joined model's own
     * searchForPicker() when it has one (a prepared query with a LIMIT, the way a large table wants
     * to be asked), else the picker's records filtered here.
     *
     * @param string $term
     * @return list<array{value: string, text: string}>
     */
    public function searchPickerOptions($term)
    {
        $search = $this->getPickerSearch();

        if ($search === null) {
            return [];
        }

        $link = $this->getLink();
        $getLabel = fn (object $record): string => $this->getOptionLabel($record);
        $options = [];

        foreach (Cbx::get(LinkPicker::class)->search($link, trim((string) $term), $search['limit'], $search['fields'], $getLabel) as $record) {
            $options[] = ['value' => (string) $record->{$link->key}, 'text' => $this->getOptionLabel($record)];
        }

        return $options;
    }

    /**
     * The one record the remote picker renders: the stored selection, so the form shows what is
     * saved without loading the rest.
     *
     * @param mixed $selected
     * @return object[]
     */
    public function getSelectedRecordOnly($selected)
    {
        $id = is_scalar($selected) ? (int) $selected : 0;
        $record = ($id === 0) ? null : $this->getLink()->target->getRecord($id);

        return ($record === null) ? [] : [$record];
    }

    /**
     * `formChoices` (a callable) names the form dropdown's options instead of every record of the
     * joined model - the form-side sibling of `filterChoices`. For a dropdown that is about ONE parent
     * (the questions of this calculation's product, not of every product), that wants its own order
     * or groups, or that shows choices which exist but do not apply here.
     *
     * It is called with the record being edited and the property's name, and returns options the way
     * KenedoHtml::getSelectOptionTags() takes them (groups, `disabled`, `hint`). The `defaultlabel`
     * option and a stored value that is not among the choices are added by the template.
     *
     * @return array<array-key, mixed>|null null when the property declares no `formChoices`
     * @see KenedoHtml::getSelectOptionTags
     */
    public function getFormChoices()
    {
        $callback = $this->getPropertyDefinition('formChoices');

        return is_callable($callback) ? StoreCall::call($callback, $this->data, $this->propertyName) : null;
    }

    /**
     * Whether $value is the value of one of the options (groups are searched too).
     *
     * @param iterable<mixed> $choices as getFormChoices() returns them
     * @param mixed $value
     * @return bool
     */
    public function formChoicesContain($choices, $value)
    {
        return Cbx::get(LinkChoices::class)->contain($choices, is_scalar($value) ? (string) $value : '');
    }

    /**
     * @return object[]|false The records to choose from, sorted; false where the linked model has no such method
     */
    public function getParentModelRecords()
    {
        $items = Cbx::get(LinkChoices::class)->getRecords($this->getLink());

        if ($items === null) {
            return false;
        }

        $settings = Settings::of($this);
        usort($items, $this->getSorter($settings->getText('dropdownOrdering') ?: $settings->getText('propNameDisplay')));

        return $items;
    }

    /**
     * @param string $key
     * @return \Closure(object, object): int
     */
    protected function getSorter($key)
    {
        return static fn (object $a, object $b): int => strnatcmp((string) ($a->$key ?? ''), (string) ($b->$key ?? ''));
    }

    /**
     * @param array<array-key, object> $items
     * @param string $groupKey
     * @return array<array-key, list<object>>
     */
    public function groupItems(&$items, $groupKey)
    {
        $groupedItems = [];

        foreach ($items as $item) {
            $groupedItems[$item->$groupKey][] = $item;
        }

        return $groupedItems;
    }

    /**
     * Reports where this join points, for a product transfer. @see KenedoProperty::getExportReference
     *
     * @param object $record
     * @return array<string, mixed>|null
     */
    public function getExportReference($record)
    {
        if (!$this->getPropertyDefinition('modelClass')) {
            return null;
        }

        return Cbx::get(LinkExport::class)->describe(
            $this->getLink(),
            (array) $this->getPropertyDefinition(),
            $record->{$this->propertyName} ?? null,
            $record->{$this->propertyName . '_display_value'} ?? null
        );
    }

    /**
     * The stored text, escaped (see KenedoProperty::getTextCellContent()).
     *
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        return $this->getTextCellContent($record);
    }

    /**
     * The linked record's name, else the stored key, else what the form calls "nothing chosen".
     *
     * @param object $record
     * @return mixed
     */
    public function getOutputValueFromRecordData($record)
    {
        // `listValue` (a callable) names the record's value itself - for a pseudo join, which has no
        // joined display column to read.
        $callback = $this->getPropertyDefinition('listValue');

        if (is_callable($callback)) {
            return StoreCall::call($callback, $record);
        }

        return $record->{$this->propertyName . '_display_value'}
            ?? (($record->{$this->propertyName} ?? '') ?: ($this->getPropertyDefinition('defaultlabel') ?: KText::_('LIST_CELL_NONE')));
    }

    /**
     * A record out of the cache has the names of its linked records (`<name>_display_value`, the joined titles
     * further up) in the language of whoever filled the cache entry: they are set anew here, in the reader's
     * language, as a translatable property does it for the record's own texts.
     *
     * @param object $data
     * @return void
     * @see LinkedRecordTexts
     */
    public function appendDataForPostCaching(&$data)
    {
        parent::appendDataForPostCaching($data);

        $this->linkedTexts ??= $this->getLinkedTexts();

        if ($this->linkedTexts && is_object($data)) {
            Cbx::get(LinkedRecordTexts::class)->setInCurrentLanguage($data, $this->linkedTexts);
        }
    }

    /**
     * The translatable texts of linked records that getSelectsForGetRecord() selects along, with the field that
     * holds the linked record's id: the display value, the additional properties and what the joins of parent
     * models add in turn. It follows getSelectsForGetRecord() step by step - change the two together.
     *
     * @param string $selectAliasPrefix As for getSelectsForGetRecord()
     * @return list<array{alias: string, key: string, langType: int}> Per text: 'alias' (the record's field with the text), 'key' (the field with
     *                                    the linked record's id) and 'langType' (the kind of text)
     */
    public function getLinkedTexts($selectAliasPrefix = '')
    {
        if ($this->getPropertyDefinition('isPseudoJoin')) {
            return [];
        }

        return Cbx::get(LinkQuery::class)->getTexts($this->getLink(), (string) $this->getSelectAlias(), (string) $selectAliasPrefix);
    }

    /**
     * The join property adds its column to the selects and in case the 'parent' def is 1, it does more:
     *
     * 1) Any join has a def called 'propNameDisplay' which is the joined table's property that names the record
     * (e.g. a join for the product_id has the product's title prop name as 'propNameDisplay'). It adds this to the
     * field list with a special alias, so we can show the joined record's title more easily in listings.
     *
     * 2) With the def 'joinAdditionalProps', more props of the joined table will be added. 'joinAdditionalProps' is
     * an array of arrays with 2 key/value pairs. 'propertyName' and an optional 'selectAliasOverride'. First is the
     * prop's name, the second forces the name of the select alias (prefix will still be in the name).
     *
     * 3) It will add all join props of the parents tables recursively, but only goes deeper if the 'parent' def is on.
     *
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     * @return string[]
     */
    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        $selects = parent::getSelectsForGetRecord($selectAliasPrefix, $selectAliasOverride);

        if ($this->getPropertyDefinition('isPseudoJoin')) {
            return $selects;
        }

        return array_merge($selects, Cbx::get(LinkQuery::class)->getSelects($this->getLink(), (string) $selectAliasPrefix, (string) $selectAliasOverride));
    }

    /**
     * The casts for the keys getSelectsForGetRecord() puts on the record, walked the same way: the
     * join's own id column, the 'joinAdditionalProps' columns and, with the 'parent' def, the parent
     * chain's joins recursively (joinedby_*). Every joined column is cast by its OWN property on its
     * own model (KenedoProperty::getReadCast()), so it arrives in the type the parent's read serves
     * it in: an id or int column as a number, a varchar flag as '1'/'0', text as text.
     *
     * The joined display value is left out on purpose: `<name>_display_value` is a label and stays
     * a string, whatever column it is read from.
     *
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     * @return array<string, string> select alias => 'int'|'float'
     */
    public function getSelectCasts($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        $casts = parent::getSelectCasts($selectAliasPrefix, $selectAliasOverride);

        if ($this->getPropertyDefinition('isPseudoJoin')) {
            return $casts;
        }

        return array_merge($casts, Cbx::get(LinkQuery::class)->getCasts($this->getLink(), (string) $selectAliasPrefix));
    }

    /**
     * Adds the joined table, and with the 'parent' def the tables of its own joins.
     *
     * @return string[]
     */
    public function getJoinsForGetRecord()
    {
        $joins = parent::getJoinsForGetRecord();

        if ($this->getPropertyDefinition('isPseudoJoin')) {
            return $joins;
        }

        $from = '`' . $this->getTableAlias() . '`.`' . $this->getTableColumnName() . '`';

        return array_merge($joins, Cbx::get(LinkQuery::class)->getJoins($this->getLink(), $from));
    }

    /**
     * @param array<string, mixed> $filters
     * @return string[]
     */
    public function getWheres($filters)
    {
        $wheres = array_merge($this->takeOwnWheres($filters), parent::getWheres($filters));

        if (!$this->getPropertyDefinition('parent')) {
            return $wheres;
        }

        foreach ($this->getLink()->getTargetProperties() as $property) {
            $wheres = array_merge($wheres, (array) $property->getWheres($filters));
        }

        return $wheres;
    }

    /**
     * `filterWhere` (a callable) answers for filter values that are not keys of the joined table - "nobody",
     * "anybody" - which `filterChoices` put into the dropdown. It gets the value and the table alias and returns the
     * condition, or NULL to leave the value to the usual matching.
     *
     * @param array<string, mixed> $filters Loses the ones that are answered here
     * @return string[]
     */
    protected function takeOwnWheres(&$filters)
    {
        $callback = $this->getPropertyDefinition('filterWhere');
        $wheres = [];

        if (!is_callable($callback)) {
            return [];
        }

        foreach ($filters as $filterName => $value) {
            if (is_array($value) || is_numeric($value) || !$this->filterNameApplies($filterName)) {
                continue;
            }

            $where = StoreCall::call($callback, is_scalar($value) ? (string) $value : '', $this->getTableAlias());

            if ($where !== null) {
                $wheres[] = $where;
                unset($filters[$filterName]);
            }
        }

        return $wheres;
    }

    /**
     * @return string|string[]
     */
    public function getFilterName()
    {
        if (!$this->getPropertyDefinition('addDropdownFilter') && !$this->getPropertyDefinition('addSearchBox')) {
            return '';
        }

        $filterNames = $this->getPropertyDefinition('addDropdownFilter') ? (array) parent::getFilterName() : [];

        foreach ($this->getFilteredParents() as $property) {
            $names = $property->getFilterName();
            $filterNames = array_merge($filterNames, is_array($names) ? $names : ($names ? [(string) $names] : []));
        }

        return $filterNames;
    }

    /**
     * @return array<string, KenedoProperty> The linked model's fields where the list filters by them too (`filterparents`)
     */
    protected function getFilteredParents()
    {
        return $this->getPropertyDefinition('filterparents') ? $this->getLink()->getTargetProperties() : [];
    }

    /**
     * @param KenedoView $view
     * @param string[] $filters
     * @return string|array<array-key, string>
     */
    public function getFilterInput(KenedoView $view, $filters)
    {
        if (!$this->getPropertyDefinition('addSearchBox') && !$this->getPropertyDefinition('addDropdownFilter')) {
            return '';
        }

        // None for a join with `addSearchBox` alone
        $filterName = ((array) $this->getFilterName())[0] ?? '';
        $inputName = ((array) $this->getFilterNameRequest())[0] ?? '';

        // false: no id. The same list may stand twice on a page, and nothing reads it
        $filterInputs = [
            $this->getTableAlias() . '.' . $this->getTableColumnName() => KenedoHtml::getSelectField(
                $inputName,
                $this->getPossibleFilterValues(),
                $this->getChosenFilterValue($filters, $filterName),
                'all',
                false,
                'cb-list-filter',
                false
            ),
        ];

        foreach ($this->getFilteredParents() as $property) {
            $inputs = $property->getFilterInput($view, $filters);

            if (is_array($inputs)) {
                $filterInputs = array_merge($filterInputs, $inputs);
            } elseif ($inputs) {
                $filterInputs[$property->getTableAlias() . '.' . $property->getTableColumnName()] = $inputs;
            }
        }

        return $filterInputs;
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function getPossibleFilterValues()
    {
        // `filterChoices` (a callable) names the dropdown's options instead of every joined record.
        $callback = $this->getPropertyDefinition('filterChoices');

        if (is_callable($callback)) {
            return StoreCall::call($callback);
        }

        $link = $this->getLink();
        $choices = Cbx::get(LinkChoices::class);

        return ['all' => KenedoProperty::getFilterAllOptionLabel($this->getListLabel())]
            + $choices->getOptions($link, $choices->getRecords($link) ?? [], Settings::of($this)->getText('groupby'));
    }

    /**
     * @return string The foreign key this join reads through.
     */
    public function getDefaultDataType()
    {
        return 'int unsigned';
    }
}
