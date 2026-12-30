<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties;

use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Html\Html as KenedoHtml;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;
use Rovexo\CbxCore\Framework\Properties\Definitions\Conditions;
use Rovexo\CbxCore\Framework\Properties\Definitions\OldSettings;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Definitions\StructuralFields;
use Rovexo\CbxCore\Framework\Properties\Forms\FieldTemplates;
use Rovexo\CbxCore\Framework\Properties\Forms\InheritedHint;
use Rovexo\CbxCore\Framework\Properties\Listing\FilterChoices;
use Rovexo\CbxCore\Framework\Properties\Listing\FilterConditions;
use Rovexo\CbxCore\Framework\Properties\Listing\FilterControls;
use Rovexo\CbxCore\Framework\Properties\Listing\ListMarkup;
use Rovexo\CbxCore\Framework\Properties\Storing\OwnFiles;
use Rovexo\CbxCore\Framework\Properties\Storing\SideColumn;
use Rovexo\CbxCore\Framework\Properties\Storing\SideTable;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_key_exists;
use function count;
use function explode;
use function get_class;
use function implode;
use function in_array;
use function is_array;
use function is_callable;
use function is_file;
use function is_numeric;
use function is_object;
use function is_scalar;
use function json_encode;
use function ob_get_clean;
use function ob_start;
use function preg_match;
use function preg_replace;
use function str_replace;
use function strtolower;

/**
 * A field of a model, as one entry of getPropertyDefinitions() describes it: how it is read from a request, checked,
 * stored, copied, deleted, shown in a form and in a list, filtered by, and described to the API. A field type extends
 * this and overrides what is different about it; everything is asked through `$this`.
 *
 * What a definition can say: docs/technical/com_configbox_property_definition_settings.md.
 *
 * A store's property type may set a property it does not declare, as before PHP 8.2 (see Mvc\Model).
 */
#[\AllowDynamicProperties]
#[LegacyName('KenedoProperty')]
class Property
{
    /**
     * Exception code for a copy that is refused for a reason the operator can act on (a unique value with no rule for
     * making another one), as opposed to a fault: the controller shows the reason.
     */
    public const ERROR_COPY_NOT_POSSIBLE = 4090;

    /** @var string */
    public $propertyName;

    /** @var array<string, mixed> */
    protected $propertyDefinition = [];

    /** @var object The whole record on the form, not the field's value alone; see setData() */
    protected $data;

    /** @var KenedoModel The model the field belongs to */
    protected $model;

    /** @var string[] For the element around the field in a form */
    protected $cssClasses = [];

    /** @var string */
    protected $cssId = '';

    // Never filled: getPropertyDefinition() has them. Declared for field types that name them.
    /** @var mixed */
    protected $default;
    /** @var mixed */
    protected $label;
    /** @var mixed */
    protected $labelList;
    /** @var mixed */
    protected $positionList;
    /** @var mixed */
    protected $positionForm;
    /** @var mixed */
    protected $makeEditLink;
    /** @var mixed */
    protected $component;
    /** @var mixed */
    protected $controller;
    /** @var mixed */
    protected $listCellWidth;
    /** @var mixed */
    protected $canSortBy;
    /** @var mixed */
    protected $addSearchBox;
    /** @var mixed */
    protected $addDropdownFilter;
    /** @var mixed */
    protected $required;
    /** @var mixed */
    protected $tooltip;
    /** @var mixed */
    protected $hideAdminLabel;
    /** @var mixed */
    protected $optionTags;
    /** @var mixed */
    protected $storeExternally;
    /** @var mixed */
    protected $foreignTableName;
    /** @var mixed */
    protected $foreignTableAlias;
    /** @var mixed */
    protected $foreignTableKey;

    /** @var array<array-key, mixed>|null What getInheritedValue() answered for the record in $this->data */
    protected $inheritedValue = null;

    /** @var object|null The record $inheritedValue was worked out for */
    protected $inheritedValueFor = null;

    /**
     * @param array<string, mixed> $propertyDefinition
     */
    public function __construct($propertyDefinition, KenedoModel $model)
    {
        $this->modernizeOldPropertySettings($propertyDefinition);

        $this->propertyDefinition = $propertyDefinition;
        $this->propertyName = Settings::of($this)->getText('name');
        $this->model = $model;
        $this->cssId = 'property-name-' . $this->propertyName;

        // A field drawn with another template (`formTemplate`) is styled as that template, not as its type: the type's
        // stylesheet (properties/<type>.css, the host's rules for it) targets the markup of the type's own template.
        $this->cssClasses[] = 'cb-field';
        $this->cssClasses[] = 'property-name-' . $this->propertyName;
        $this->cssClasses[] = 'property-type-' . preg_replace('/[^a-zA-Z0-9_]/', '', $this->getTemplateName());

        if ($this->isRequired()) {
            $this->cssClasses[] = 'required';
        }

        if (!$this->isVisible()) {
            $this->cssClasses[] = 'invisible-field';
        }

        $tags = [];

        if (isset($this->propertyDefinition['options'])) {
            $tags = (array) ($this->propertyDefinition['optionTags'] ?? []);

            foreach (explode(' ', Settings::of($this)->getText('options')) as $tag) {
                $tags[$tag] = true;
            }
        }

        $this->propertyDefinition['optionTags'] = $tags;
    }

    /**
     * Changes old property settings to new names and values
     *
     * @param array<string, mixed> $propDef
     * @return void
     */
    public function modernizeOldPropertySettings(&$propDef)
    {
        $propDef = Cbx::get(OldSettings::class)->translate($propDef, $this->isFileUpload());
    }

    /**
     * Whether the field takes an uploaded file, and with it the setting 'maxFileSizeKb'.
     *
     * @return bool
     * @see modernizeOldPropertySettings
     */
    public function isFileUpload()
    {
        return false;
    }

    /**
     * @return string As the definition names it: 'join', 'translatable', …
     */
    public function getType()
    {
        return Settings::of($this)->getText('type');
    }

    /**
     * @return string
     */
    public function getName()
    {
        return $this->propertyName;
    }

    /**
     * @param string|null $key null for the whole definition. 'default' answers for the platform that is running
     *                         (getDefaultForThisPlatform()); what the definition says is in $this->propertyDefinition
     * @param mixed $default For a key the definition does not have
     * @return ($key is null ? array<string, mixed> : mixed)
     */
    final public function getPropertyDefinition($key = null, $default = null)
    {
        if (!$key) {
            return $this->propertyDefinition;
        }

        return ($key === 'default') ? $this->getDefaultForThisPlatform($default) : ($this->propertyDefinition[$key] ?? $default);
    }

    /**
     * The value a new record starts with on the platform that is running: the definition's 'default', or
     * 'defaultElsewhere' where 'platforms' does not fit, or what 'platformDefaults' names for this host. It decides
     * what a fresh record is born with and nothing else: the column's own default is the same everywhere.
     *
     * @param mixed $fallback For a definition without a default
     * @return mixed
     * @see appliesToThisPlatform
     */
    public function getDefaultForThisPlatform($fallback = null)
    {
        $perHost = $this->propertyDefinition['platformDefaults'] ?? null;

        // By name: a store wrote down which hosts it means
        if (is_array($perHost) && array_key_exists(KenedoPlatform::getName(), $perHost)) {
            return $perHost[KenedoPlatform::getName()];
        }

        if (array_key_exists('defaultElsewhere', $this->propertyDefinition) && !$this->appliesToThisPlatform()) {
            return $this->propertyDefinition['defaultElsewhere'];
        }

        return $this->propertyDefinition['default'] ?? $fallback;
    }

    /**
     * Whether the field means anything on the platform that is running: 'platforms' => OnlyWhere::CBX_HAS_CHECKOUT says
     * what the host has to be like (a store may list names instead). Elsewhere the field is hidden and never required,
     * but it is stored, read and writable: every host has the same schema.
     *
     * @return bool
     */
    public function appliesToThisPlatform()
    {
        return Cbx::get(OnlyWhere::class)->fits($this->getPropertyDefinition('platforms'));
    }

    /**
     * Whether a value must be supplied. Never where the platform does not have the field: nobody could supply one.
     *
     * @return bool
     */
    public function isRequired()
    {
        return ($this->propertyDefinition['required'] ?? false) == true && $this->appliesToThisPlatform();
    }

    /**
     * Whether the field is shown in a form. Hidden are those with 'invisible' and those the platform does not have. No
     * `appliesWhen` shows them again: the browser leaves invisible fields alone (kenedo.js).
     *
     * @return bool
     */
    public function isVisible()
    {
        return ($this->propertyDefinition['invisible'] ?? false) == false && $this->appliesToThisPlatform();
    }

    /**
     * Whether the field belongs on the form of this record, and is checked: the definition's `appliesWhen`.
     *
     * The conditions of several fields all have to hold. Within one, plain values are alternatives, and values with a
     * leading '!' are exclusions that all have to hold: array('!a', '!b') is "neither a nor b". '*' is any value that
     * is not empty, '!*' an empty one. kenedo.setPropertyVisibility() in assets/kenedo/kenedo.js reads the same
     * definitions in the browser: keep both alike.
     *
     * @param object $data The record
     * @return bool
     */
    public function applies($data)
    {
        foreach ((array) $this->getPropertyDefinition('appliesWhen', []) as $propertyName => $shouldValues) {
            $isValue = ($data->{$propertyName} ?? null) ?: null;
            [$wanted, $unwanted] = Cbx::get(Conditions::class)->split($shouldValues);

            if ($wanted && !$this->matchesAnyShouldValue($isValue, $wanted)) {
                return false;
            }

            if ($unwanted && $this->matchesAnyShouldValue($isValue, $unwanted)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param mixed $isValue The record's value, null when it is empty
     * @param string $shouldValue Without a leading '!'
     * @return bool
     */
    protected function matchesShouldValue($isValue, $shouldValue)
    {
        return ($shouldValue === '*') ? $isValue !== null : $isValue == $shouldValue;
    }

    /**
     * @param mixed $isValue The record's value, null when it is empty
     * @param string[] $shouldValues Without a leading '!'
     * @return bool
     */
    protected function matchesAnyShouldValue($isValue, array $shouldValues)
    {
        foreach ($shouldValues as $shouldValue) {
            if ($this->matchesShouldValue($isValue, $shouldValue)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The hidden marker a field's input posts next to its value, null for none. Checkboxes with none ticked post
     * nothing at all, which reads as "not part of the request"; with the marker it is a deliberate empty value.
     *
     * @return string|null
     * @see isInRequest
     */
    public function getRequestMarkerName()
    {
        return null;
    }

    /**
     * Whether the request carries this field, by its value or its marker. What is in the request is the caller's to
     * decide, also when it is empty; what is not keeps its stored value on an update. A field whose inputs have names of
     * their own overrides this.
     *
     * @return bool
     */
    public function isInRequest()
    {
        $marker = $this->getRequestMarkerName();

        return KRequest::getVar($this->propertyName) !== null || ($marker !== null && KRequest::getVar($marker) !== null);
    }

    /**
     * A stored value as this field's input would post it, so that getDataFromRequest() reads it back as the same value:
     * a request is completed with it for fields the caller did not send.
     *
     * @param mixed $value
     * @return mixed
     */
    public function getStoredValueAsRequestValue($value)
    {
        return $value;
    }

    /**
     * Takes the field's value from the request and cleans it: a text without markup, unless the definition's `options`
     * allow it (ALLOW_HTML) or want the value as it is (ALLOW_RAW: rules, code).
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $tags = (array) $this->getPropertyDefinition('optionTags', []);

        $data->{$this->propertyName} = match (true) {
            KRequest::getVar($this->propertyName) === null => null,
            isset($tags['ALLOW_RAW']) => KRequest::getVar($this->propertyName, '', 'METHOD'),
            isset($tags['ALLOW_HTML']) => KRequest::getHtml($this->propertyName, ''),
            default => KRequest::getString($this->propertyName, ''),
        };
    }

    /**
     * Changes the record before it is checked and stored.
     *
     * @param stdClass $data
     * @return bool|void False stops the storing. Types that change the data and say nothing return nothing.
     */
    public function prepareForStorage(&$data)
    {
        return true;
    }

    /**
     * Checks the field's value before the record is stored. A type of a store throws as well:
     * `KenedoValidationException::forProperty($this, $message)`. To return false still refuses the record, but with no
     * message anybody could act on.
     *
     * @param object $data The record
     * @return bool
     * @throws KenedoValidationException Where the value is not acceptable
     * @see docs/migration-to-cb4/exceptions-and-validation.md
     */
    public function check($data)
    {
        $value = $data->{$this->propertyName} ?? null;

        // Zero is a value, however it is written
        if (empty($value) && !is_numeric($value) && $this->isRequired() && $this->applies($data)) {
            throw KenedoValidationException::forProperty($this, KText::sprintf('Field %s cannot be empty.', Settings::of($this)->getText('label')));
        }

        return true;
    }

    /**
     * Which keys of the record are stored in the model's own table: whatever is not named here is not stored there.
     *
     * @param object $data
     * @return string[]
     */
    public function getDataKeysForBaseTable($data)
    {
        return ($this->getPropertyDefinition('storeExternally') || $this->usesValueCallbacks()) ? [] : [$this->propertyName];
    }

    /**
     * Stores what is not stored in the model's own table, and takes it off the record: the model stores what is left.
     *
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $value = $data->{$this->propertyName} ?? null;

        if ($this->usesValueCallbacks()) {
            $storeValue = $this->getPropertyDefinition('storeValue');

            // null was not sent and stays what it is. A field that is cleared arrives as '' or 0
            if ($value !== null && is_callable($storeValue)) {
                StoreCall::call($storeValue, $value, $this, $data);
            }

            unset($data->{$this->propertyName});
        } elseif ($this->getPropertyDefinition('storeExternally')) {
            // A record may come without the field: an import from a site whose customization does not have it
            $place = SideColumn::of($this->propertyDefinition, $this->getTableColumnName());
            Cbx::get(SideTable::class)->write($place, $data->{$this->model->getTableKey()}, $value);

            unset($data->{$this->propertyName});
        }

        return true;
    }

    /**
     * Copies what is not stored in the model's own table.
     *
     * @param object $data
     * @param int $newId
     * @param int $oldId
     * @return bool
     */
    public function copy($data, $newId, $oldId)
    {
        if (!$this->getPropertyDefinition('storeExternally')) {
            return true;
        }

        $name = get_class($this->model) . '\\' . $this->propertyName;
        $table = Settings::of($this)->getText('foreignTableName');

        try {
            $place = SideColumn::of($this->propertyDefinition, $this->propertyName);
            $isWritten = Cbx::get(SideTable::class)->writeCopy($place, $newId, $data->{$this->propertyName} ?? null, $this->propertyDefinition['default'] ?? null);
        } catch (Exception $e) {
            // Nothing the operator can act on: the detail stays in the log, and the model takes the copy back
            $msg = 'The value of ' . $name . ' could not be copied in the table ' . $table . '.';
            KLog::log($msg, 'db_error');
            KLog::log($msg, 'custom_copying');

            throw KenedoSystemException::fromException($e, $msg);
        }

        $msg = $isWritten
            ? 'Copied the value of ' . $name . ' in the table ' . $table . '.'
            : 'The copy has no value for ' . $name . ': there is none to copy, no default in the definition or the column, and the column takes no NULL.';

        KLog::log($msg, 'custom_copying');

        if (!$isWritten) {
            KLog::log($msg, 'warning');
        }

        return true;
    }

    /**
     * The value a copy of a record gets in the model's own table. A type whose values are unique makes another one.
     *
     * @param string $key The key of the record (a field may have more than one)
     * @param object $data The record that is copied, already without its id
     * @return mixed
     */
    public function getValueForCopy($key, $data)
    {
        return $data->$key ?? null;
    }

    /**
     * Whether the record can be deleted, as far as this field is concerned.
     *
     * @param int $recordId
     * @return bool
     */
    public function canDelete($recordId)
    {
        return true;
    }

    /**
     * Deletes the rows this field keeps in other tables. Never a file: a rollback brings rows back, but no files. The
     * field names its files in getDeletionFilePaths(), and they go after the commit.
     *
     * @param int $id
     * @param string $tableName
     * @return bool
     */
    public function delete($id, $tableName)
    {
        if ($this->getPropertyDefinition('storeExternally')) {
            Cbx::get(SideTable::class)->delete(SideColumn::of($this->propertyDefinition, $this->propertyName), $id);
        }

        return true;
    }

    /**
     * The files that go with a record. The model asks before it deletes the record, and removes them once the outermost
     * transaction is through (KenedoDatabase::deferUntilCommit()). The question before deleting shows the same list.
     *
     * @param int $id
     * @return string[] Absolute paths
     */
    public function getDeletionFilePaths($id)
    {
        return [];
    }

    /**
     * Whether another record names the file too, for example after an import beside the original: then it stays when
     * this one lets go of it.
     *
     * @param string $fileName
     * @param int|string|null $recordId
     * @return bool
     */
    protected function isFileNameUsedByAnotherRecord($fileName, $recordId)
    {
        return Cbx::get(OwnFiles::class)->isNamedElsewhere(SideColumn::ofProperty($this, $this->model), (string) $fileName, (string) $recordId);
    }

    /**
     * For fields with a file, before a package's record is stored: the row keeps the name of the file it has here, and
     * storing gives it another one only where the package brings another file.
     *
     * @param object $data The record, as getDataFromTransferRecord() left it
     * @param int|null $id The record it is written over; null for a new one
     * @return void
     */
    public function keepOwnFileName($data, $id)
    {
    }

    /**
     * Removes files of a record that has others now. For after the commit, so a failure is logged only.
     *
     * @param string[] $paths
     * @return void
     */
    protected function removeFiles(array $paths)
    {
        Cbx::get(OwnFiles::class)->remove($paths, 'property ' . $this->propertyName . ' in model ' . $this->model->getModelName());
    }

    /**
     * Whether other records belong to this one through the field, so that they are copied and deleted with it. A field
     * that only points at records (a join, a multiselect) says no.
     *
     * @return array{model: string, foreignKey: string, label: string}|null The other model, its field with this
     *                                                                      record's id, what people call those records
     */
    public function getChildRelation()
    {
        return null;
    }

    /**
     * Which records a package may create through this field: the same ones an export puts into it. null: none, and an
     * import refuses them.
     *
     * @return array{model: string, foreignKey: string}|null
     * @see getPropertyChildTransferItems
     */
    public function getTransferChildRelation()
    {
        return null;
    }

    /**
     * Takes the field's value from a record of a package. A record without the field leaves it out here too, and the
     * model stores the default: the package may come from a platform that does not have the field. A null that is in the
     * package stays null.
     *
     * @param object $data
     * @param array<string, mixed> $transferRecord
     * @param array<string, string[]> $propertyFilePaths Field => its files, from the package's folder on
     * @param string $filesBaseDir
     * @return void
     */
    public function getDataFromTransferRecord(&$data, $transferRecord, $propertyFilePaths, $filesBaseDir)
    {
        if (array_key_exists($this->propertyName, (array) $transferRecord)) {
            $data->{$this->propertyName} = $transferRecord[$this->propertyName];
        }
    }

    /**
     * @param object $record
     * @return array<array-key, mixed> The records that go into a package through this field
     */
    public function getPropertyChildTransferItems($record)
    {
        return [];
    }

    /**
     * @param object $record
     * @return string[] The field's files for a package, from the store's data folder on
     */
    public function getPropertyFilePaths($record)
    {
        return [];
    }

    /**
     * What the field points at, for a package: which record, and the name by which another installation can find its own
     * (its tax class 3 is another one). The package decides whether it carries that record itself.
     *
     * @param object $record
     * @return array<string, mixed>|null null: at nothing. Else model, id, displayKey, displayValue; see
     *                                   KenedoPropertyJoin
     */
    public function getExportReference($record)
    {
        return null;
    }

    /**
     * First step of an import, for a field that marked its export reference with `ownsValue`: puts the ids this
     * installation has for the records outside the package into its value. The importer does it itself for one id or a
     * list of ids; this is for values of another shape.
     *
     * @param object $data The record that is about to be stored
     * @param array<string, mixed> $reference What getExportReference() said where the package was made
     * @param array<array-key, mixed> $resolvedById Id there => id here, of the model it points at
     * @return void
     */
    public function applyResolvedTransferReferences($data, array $reference, array $resolvedById)
    {
    }

    /**
     * Second step of an import, when all records of the package are there: corrects ids of those records that the field
     * keeps where the importer does not look (it does rules, calculations and overrides itself).
     *
     * @param int $newId The record's id here
     * @param mixed $value As the package had it
     * @param array<string, array<array-key, mixed>> $copyIds Model => id there => id here (KenedoModel::$copyIds)
     * @param array<array-key, mixed> $resolvedReferences The records outside the package
     * @return void
     */
    public function remapTransferReferences($newId, $value, array $copyIds, array $resolvedReferences)
    {
    }

    /**
     * @param object $data The record, see KenedoModel::getRecord()
     * @return void
     */
    public function setData($data)
    {
        $this->data = $data;
    }

    /**
     * Takes secrets out of the copy of the record that is written into the form's markup (`data-record`, for noticing
     * changes in the browser). A field whose value holds credentials overrides this.
     *
     * @param object $record The copy
     * @return void
     */
    public function redactRecordForClient($record)
    {
    }

    /**
     * @param object $data The record, see KenedoModel::getRecord()
     * @return string HTML of the field with its label and what stands under it
     */
    public function getPropertyFormOutput($data)
    {
        $this->setData($data);

        // A type may write its field out instead of returning it
        ob_start();
        echo $this->getBodyAdmin();
        $body = ob_get_clean();

        if (!$this->usesWrapper()) {
            return (string) $body;
        }

        $label = $this->doesShowAdminLabel() ? '<div class="property-label">' . $this->getLabelAdmin() . '</div>' : '';
        $body .= $this->getHelpTextHtml() . $this->getInheritedHintHtml();

        return '<div class="' . $this->renderCssClasses() . '" data-property-definition="' . hsc(json_encode($this->getPropertyDefinition())) . '">'
            . $label . '<div class="property-body">' . $body . '</div></div>';
    }

    /**
     * @return bool Whether the form puts its element with the label around the field
     */
    public function usesWrapper()
    {
        return true;
    }

    /**
     * @return bool
     */
    public function doesShowAdminLabel()
    {
        return $this->getPropertyDefinition('hideAdminLabel', 0) == false;
    }

    /**
     * @return string HTML of the label in a form, with the tooltip
     */
    public function getLabelAdmin()
    {
        $settings = Settings::of($this);
        $label = hsc($settings->getText('label'));

        // tooltipAsText: the tooltip shows as text elsewhere (an intra-list's toolbar), not behind an icon.
        if (!isset($this->propertyDefinition['tooltip']) || !empty($this->propertyDefinition['tooltipAsText'])) {
            return $label;
        }

        // What applies instead of this field is part of what the tooltip says
        $inherited = $this->getInheritedValue()['tooltip'] ?? '';
        $more = ($inherited && is_scalar($inherited)) ? '<br><br>' . hsc((string) $inherited) : '';

        return KenedoHtml::getTooltip($label, $settings->getText('tooltip') . $more);
    }

    /**
     * The definition's `helpText`: a line under the field that is always shown ("0 keeps it forever."), unlike the
     * tooltip behind the label. Every form renderer puts it right after the field's body.
     *
     * @return string HTML, '' when there is none
     */
    public function getHelpTextHtml()
    {
        $text = $this->rendersHelpTextItself() ? '' : Settings::of($this)->getText('helpText');

        return ($text === '') ? '' : '<div class="form-text cb-field-help">' . hsc($text) . '</div>';
    }

    /**
     * @return bool Whether this type's template shows `helpText` itself (then getHelpTextHtml() leaves it out)
     */
    protected function rendersHelpTextItself()
    {
        return false;
    }

    /**
     * What applies while this field leaves the decision to a level above it: the store setting, a customer group, a
     * parent record. The definition's `inheritedValue` is a callable `(object $record, KenedoProperty $property)` that
     * answers with any of
     *
     *   placeholder  shown in an empty text or number input - the value that applies instead ('10')
     *   hint         a line under the field saying what takes effect ('While empty, the store
     *                setting applies: 10 %')
     *   tooltip      added to the field's tooltip - the order the levels are looked at in
     *   choice       (dropdowns) the choice that means "use the level above", and
     *   choiceLabel  the label that choice gets instead - 'Use the store setting (Yes)'
     *   cascade      the chain of levels that decides, least specific first - each an array with
     *                level, label, valueText, decides (bool), self (bool: this field's own level);
     *                drawn as a list under the field, `hint` then says what comes of it
     *   cascadeTitle a heading for that list, cascadeDecides the badge on the deciding level
     *   warning      a contradiction the field is part of, shown as a warning under it (a sales
     *                partner that may order but gets its prices on request)
     *
     * It has to work the value out with the code the feature reads it with, so that the form promises nothing else than
     * what happens. It is called at most once per record and form.
     *
     * @return array<array-key, mixed> Empty when the definition declares nothing
     * @see docs/technical/com_configbox_property_definition_settings.md (section 14)
     */
    public function getInheritedValue()
    {
        $callable = $this->getPropertyDefinition('inheritedValue');

        if (!$callable || !is_callable($callable)) {
            return [];
        }

        $record = $this->data ?: new stdClass();

        if ($this->inheritedValue === null || $this->inheritedValueFor !== $record) {
            $answer = StoreCall::call($callable, $record, $this);
            $this->inheritedValue = is_array($answer) ? $answer : [];
            $this->inheritedValueFor = $record;
        }

        return $this->inheritedValue;
    }

    /**
     * The line under a field that says what applies while it leaves the decision to a level above it. Every form
     * renderer puts it right after the field's body.
     *
     * @return string HTML, '' when there is nothing to say
     */
    public function getInheritedHintHtml()
    {
        return self::renderInheritedHint($this->getInheritedValue());
    }

    /**
     * For templates that draw a field themselves.
     *
     * @param array<array-key, mixed> $inherited getInheritedValue()
     * @return string HTML, '' when there is nothing to say
     */
    public static function renderInheritedHint(array $inherited)
    {
        return Cbx::get(InheritedHint::class)->render($inherited);
    }

    /**
     * @return string The classes of the element around the field in a form
     */
    public function renderCssClasses()
    {
        return implode(' ', $this->cssClasses);
    }

    /**
     * @return string
     */
    public function getCssId()
    {
        return $this->cssId;
    }

    /**
     * The field's input. A type without a template is a fault and no empty field: the value would arrive as not sent,
     * and storing would fail or fall back with nothing that names the reason.
     *
     * @return string|void HTML (the ordering type writes its field out itself and returns nothing)
     * @throws Exception Where the type has no template
     */
    public function getBodyAdmin()
    {
        $templateFileAdmin = $this->getAdminTemplateFile();

        if ($templateFileAdmin && is_file($templateFileAdmin)) {
            ob_start();
            require $templateFileAdmin;

            return (string) ob_get_clean();
        }

        $message = 'No admin template for property type "' . $this->getType() . '" (property "' . $this->propertyName
            . '" of model "' . get_class($this->model) . '"). Expected "' . strtolower($this->getType()) . '.php" in the properties tmpl folder'
            . ($templateFileAdmin ? ', or the file "' . $templateFileAdmin . '" named by getAdminTemplateFile() is missing' : '')
            . '. A property type must ship a template of that name, delegate to another type by overriding '
            . 'getAdminTemplateFile(), or render itself by overriding getBodyAdmin().';

        throw new Exception($message . ' (Identifier: ' . KLog::log($message, 'error') . ')');
    }

    /**
     * @return string|null
     */
    protected function getAdminTemplateFile()
    {
        return Cbx::get(FieldTemplates::class)->find($this->getTemplateName());
    }

    /**
     * `formTemplate` draws a field with another template than its type's; for storing, the API and the schemas the type
     * stays what it is (the Settings' legal and tax switches are booleans drawn as switch rows).
     *
     * @return string
     */
    protected function getTemplateName()
    {
        // Not getType(): a type can answer with the one it stands for (a card image is an image) and have its own template
        return Settings::of($this)->getText('formTemplate') ?: Settings::of($this)->getText('type');
    }

    /**
     * Stylesheets that only this type needs. A view with such a field loads them, on a full page load and when it is
     * put into a page later; naming one twice does no harm.
     *
     * @return string[] Full URLs
     * @see KenedoView::getStyleSheetUrls()
     */
    public function getStyleSheetUrls()
    {
        return [];
    }

    /**
     * Calls into script modules the first time a view with this type is shown on a page: for handlers on the document.
     *
     * @return string[] "module::function", called with the view (a jQuery collection); "module" only loads it
     * @see KenedoView::getJsInitCallsOnce()
     */
    public function getJsInitCallsOnce()
    {
        return [];
    }

    /**
     * Calls into script modules each time a view with this type is shown, on the page load and whenever one is put into
     * the page. Views can lie in one another, so mark the fields that are done:
     * `view.find('.property-type-myType:not(.cb-prop-initialized)').addClass('cb-prop-initialized').each(...)`.
     *
     * @return string[] As in getJsInitCallsOnce()
     * @see KenedoView::getJsInitCallsEach()
     */
    public function getJsInitCallsEach()
    {
        return [];
    }

    /**
     * @return string
     */
    public function getLabelDisplay()
    {
        return '';
    }

    /**
     * @return string
     */
    public function getBodyDisplay()
    {
        return '';
    }

    /**
     * @return bool
     */
    public function isInListing()
    {
        return !empty($this->propertyDefinition['positionList']);
    }

    /**
     * @return int|float|string
     */
    public function getListingPosition()
    {
        $position = $this->propertyDefinition['positionList'] ?? 0;

        return is_numeric($position) ? $position : 0;
    }

    /**
     * What a list calls the field, in the column's heading, the search box and the filter: the definition's short
     * `labelList` ("Active"), or else the form's label, which may be a whole question.
     *
     * @return string
     */
    public function getListLabel()
    {
        $settings = Settings::of($this);

        return $settings->getText('labelList') ?: ($settings->getText('label') ?: $this->propertyName);
    }

    /**
     * @param array<array-key, mixed> $orderingInstructions
     * @return string HTML
     */
    public function getHeaderCellContentInListingTable($orderingInstructions)
    {
        if ($this->getPropertyDefinition('canSortBy') == true) {
            return Cbx::get(ListMarkup::class)->renderSortingHead($this->propertyName, $this->getListLabel(), (array) $orderingInstructions);
        }

        return hsc($this->getListLabel());
    }

    /**
     * @param object $record
     * @return string HTML of the field's cell in a list. The value is printed as it is: a type with values that people
     *                type uses getTextCellContent()
     */
    public function getCellContentInListingTable($record)
    {
        return $this->linkCellContent($this->getOutputValueFromRecordData($record), $record);
    }

    /**
     * The cell of a field whose value is text: escaped, so that markup in it shows as it was typed. What a `listValue`
     * callback returns is HTML and left as it is.
     *
     * @param object $record
     * @return string HTML
     */
    protected function getTextCellContent($record)
    {
        $content = (string) $this->getOutputValueFromRecordData($record);

        return $this->linkCellContent(is_callable($this->getPropertyDefinition('listValue')) ? $content : hsc($content), $record);
    }

    /**
     * @param string $content HTML
     * @param object $record
     * @return string HTML
     */
    protected function linkCellContent($content, $record)
    {
        return $this->getPropertyDefinition('makeEditLink') ? $this->wrapWithEditLink($content, $record) : $content;
    }

    /**
     * What people read in place of the stored value: "Yes" for a 1.
     *
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        return $record->{$this->propertyName};
    }

    /**
     * @param string $cellContent HTML
     * @param object $record
     * @return string HTML
     */
    public function wrapWithEditLink($cellContent, $record)
    {
        // A field that points at another record links to that one, any other field to the record of its row
        $pointsElsewhere = in_array($this->getType(), ['join', 'calculation'], true) && isset($record->{$this->propertyName});
        $id = $pointsElsewhere ? $record->{$this->propertyName} : ($record->{$this->model->getTableKey()} ?? 0);
        $recordId = is_scalar($id) ? (int) $id : 0;

        // A reference that is not set points at nothing: id 0 would open the form of a new record
        if (!$recordId) {
            return $cellContent;
        }

        $settings = Settings::of($this);

        return Cbx::get(ListMarkup::class)->linkToRecord((string) $cellContent, $settings->getText('component'), $settings->getText('controller'), $recordId);
    }

    /**
     * The field's name for the API: `apiTitle`, or else the label. A label is written for somebody in front of a form;
     * a developer who reads a schema has no screen around it.
     *
     * @return string
     */
    public function getApiTitle()
    {
        $settings = Settings::of($this);
        $title = $settings->getText('apiTitle');

        return ($title !== '') ? $title : $settings->getText('label');
    }

    /**
     * What the field is, for the API: `apiDescription`, or else the tooltip.
     *
     * @return string
     */
    public function getApiDescription()
    {
        foreach (['apiDescription', 'tooltip'] as $setting) {
            $text = Settings::of($this)->getText($setting);

            if ($text !== '') {
                return $text;
            }
        }

        return self::getStructuralApiDescription($this->propertyName);
    }

    /**
     * What the few fields are that mean the same on every entity: the id, the two dates, the position, whether it is
     * published. Any other field says it itself, also `title` and `name`.
     *
     * @param string $propertyName
     * @return string '' for any other field
     */
    public static function getStructuralApiDescription($propertyName)
    {
        return Cbx::get(StructuralFields::class)->describe((string) $propertyName);
    }

    /**
     * Whether the field is a secret (`apiSensitive`): the API takes it and never gives it out.
     *
     * @return bool
     */
    public function isApiSensitive()
    {
        return !empty($this->getPropertyDefinition('apiSensitive', false));
    }

    /**
     * The value's shape as a JSON schema, for a value that is neither a scalar nor of a kind the type generator knows.
     * It goes into the schemas for reading and writing, the TypeScript types and the PHP stubs, and the field takes the
     * whole value on a write.
     *
     * @return array<string, mixed>|null
     */
    public function getApiValueSchema()
    {
        return null;
    }

    /**
     * @return string[] The names a write through the API may use for this field: more than its own where
     *                  getDataFromRequest() reads more
     */
    public function getApiFieldNames()
    {
        return [$this->propertyName];
    }

    /**
     * @return string Why the API cannot store a value for this field, '' where it can. Such a value is refused with this
     *                reason
     */
    public function getUnwritableReason()
    {
        return '';
    }

    /**
     * @return array<array-key, mixed> The only values there are, value => label; empty where any value goes
     */
    public function getValueSet()
    {
        return [];
    }

    /**
     * How the field is stored: 'column' of the model's table, 'derived' (on the record, but from elsewhere: joins,
     * translatable texts, child entries, `loadValue`) or 'layout' (never on a record). It belongs to the type; a
     * definition cannot say otherwise.
     *
     * @return string
     */
    public function getStorageKind()
    {
        return $this->usesValueCallbacks() ? 'derived' : 'column';
    }

    /**
     * Whether the value has its home elsewhere, and callables of the definition read and write it:
     *
     *     'loadValue'  => function(KenedoProperty $property, $record) { return ...; },
     *     'storeValue' => function($value, KenedoProperty $property, $data) { ... },
     *
     * Input, check and API stay those of the type. The value is in no query and no filter, and is put on a record after
     * every read, also on one from the cache. One callable alone makes a field that is only read or only written. An
     * `array('Class', 'method')` is better than a closure where definitions are logged.
     *
     * @return bool
     * @see docs/technical/com_configbox_property_definition_settings.md
     */
    public function usesValueCallbacks()
    {
        return isset($this->propertyDefinition['loadValue']) || isset($this->propertyDefinition['storeValue']);
    }

    /**
     * Puts what 'loadValue' answers on the record. Does nothing without that callable.
     *
     * @param object $data
     * @return void
     */
    protected function appendCallbackValue(&$data)
    {
        $loadValue = $this->getPropertyDefinition('loadValue');

        if (is_object($data) && is_callable($loadValue)) {
            $data->{$this->propertyName} = StoreCall::call($loadValue, $this, $data);
        }
    }

    /**
     * @return string The type's column as MySQL writes it: 'varchar(255)', 'int unsigned', 'decimal(10,2)'
     * @see getDataType
     */
    public function getDefaultDataType()
    {
        return 'varchar(255)';
    }

    /**
     * @return string The field's column: the definition's `dataType`, or else the type's
     */
    public function getDataType()
    {
        return Settings::of($this)->getText('dataType') ?: $this->getDefaultDataType();
    }

    /**
     * @return bool Whether the type's column takes NULL. It has nothing to do with `required`: an optional field can
     *              have a column that takes none, and stores '' or 0
     * @see getNullable
     */
    public function getDefaultNullable()
    {
        return array_key_exists('default', $this->propertyDefinition) && $this->propertyDefinition['default'] === null;
    }

    /**
     * @return bool Whether the field's column takes NULL: the definition's `nullable`, or else the type's
     */
    public function getNullable()
    {
        return array_key_exists('nullable', $this->propertyDefinition) ? (bool) $this->propertyDefinition['nullable'] : $this->getDefaultNullable();
    }

    /**
     * Whether a record can have NULL here, for the schemas and generated types. That is more than getNullable(), which
     * decides about storing: a record may have no row in the side table of a `storeExternally` field, and an older column
     * may hold NULL although none is stored any more (`readNullable` says so; `configbox:generate-types --schema-drift`
     * finds them).
     *
     * @return bool
     */
    public function getReadNullable()
    {
        if (array_key_exists('readNullable', $this->propertyDefinition)) {
            return (bool) $this->propertyDefinition['readNullable'];
        }

        return $this->getNullable() || !empty($this->propertyDefinition['storeExternally']);
    }

    /**
     * What a read makes of the column's value: 'int' or 'float' by the column's type, null to leave it as it is (texts,
     * flags in text columns, dates, JSON, and whatever is no column).
     *
     * @return string|null
     */
    public function getReadCast()
    {
        if ($this->getStorageKind() !== 'column') {
            return null;
        }

        $dataType = (string) $this->getDataType();

        return match (true) {
            preg_match('/^(tinyint|smallint|mediumint|int|bigint)/i', $dataType) === 1 => 'int',
            preg_match('/^(decimal|float|double)/i', $dataType) === 1 => 'float',
            default => null,
        };
    }

    /**
     * The casts for the keys getSelectsForGetRecord() puts on a record, with the same prefix and override. A join adds
     * those of the fields it brings along.
     *
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     * @return array<string, string> Key of the record => 'int' or 'float'
     */
    public function getSelectCasts($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        $cast = $this->getReadCast();

        return ($cast === null) ? [] : [$selectAliasPrefix . ($selectAliasOverride ?: $this->getSelectAlias()) => $cast];
    }

    /**
     * What the field adds to the list of columns in the statement that reads records.
     *
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride In place of getSelectAlias(); the prefix comes before it too
     * @return string[] SQL
     * @see KenedoModel::getRecords()
     */
    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        if ($this->usesValueCallbacks()) {
            return [];
        }

        return [$this->getTableAlias() . '.' . $this->getTableColumnName() . ' AS `' . $selectAliasPrefix . ($selectAliasOverride ?: $this->getSelectAlias()) . '`'];
    }

    /**
     * What the field adds to the tables in the statement that reads records.
     *
     * @return string[] SQL, by the table's alias: two fields in one side table join it once
     */
    public function getJoinsForGetRecord()
    {
        if (!$this->getPropertyDefinition('storeExternally')) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $settings = Settings::of($this);
        $alias = $settings->getText('foreignTableAlias');

        return [$alias => '
			LEFT JOIN `' . $db->getEscaped($settings->getText('foreignTableName')) . '` AS `' . $db->getEscaped($alias) . '` 
			ON `' . $db->getEscaped($alias) . '`.`' . $db->getEscaped($settings->getText('foreignTableKey')) . '` = `' . $db->getEscaped($this->model->getModelName()) . '`.`' . $db->getEscaped($this->model->getTableKey()) . '`'];
    }

    /**
     * @param array<array-key, mixed> $filters As KenedoModel::getRecords() takes them
     * @return string[] The conditions of those that are about this field, SQL
     * @throws Exception
     */
    public function getWheres($filters)
    {
        $wheres = [];

        foreach ($filters as $filterName => $value) {
            if ($this->filterNameApplies($filterName)) {
                $wheres[] = Cbx::get(FilterConditions::class)->write((string) $this->getTableAlias(), (string) $this->getTableColumnName(), $value);
            }
        }

        return $wheres;
    }

    /**
     * @param int|string $filterName
     * @return array{tableRef: string|null, colRef: string|null} The table's alias and the column a filter means
     */
    public function getFilterColRef($filterName)
    {
        [$table, $column] = Cbx::get(FilterConditions::class)->read((string) $filterName, $this->propertyName, (string) $this->getTableAlias(), (string) $this->getTableColumnName());

        return ['tableRef' => $table, 'colRef' => $column];
    }

    /**
     * @param int|string $filterName The table's alias and column, or the model's name and the field's
     * @return bool
     */
    protected function filterNameApplies($filterName)
    {
        // There is no column a condition could name
        if ($this->usesValueCallbacks()) {
            return false;
        }

        ['tableRef' => $table, 'colRef' => $column] = $this->getFilterColRef($filterName);

        if ($table == $this->getTableAlias()) {
            return $column == $this->getTableColumnName();
        }

        return $table == $this->model->getModelName() && $column == $this->propertyName;
    }

    /**
     * @return string[] Columns to group by in the statement that reads records
     */
    public function getGroupingColumnsForGetRecord()
    {
        return [];
    }

    /**
     * Adds to a record what does not come from the statement.
     *
     * @param object $data
     * @return void
     * @see KenedoModel::getRecords()
     */
    public function appendDataForGetRecord(&$data)
    {
        $this->appendCallbackValue($data);
    }

    /**
     * Adds to a record from the cache what cannot be cached: addresses of files, the texts in the visitor's language.
     *
     * @param object $data
     * @return void
     */
    public function appendDataForPostCaching(&$data)
    {
        $this->appendCallbackValue($data);
    }

    /**
     * @return string The key the value gets on a record
     */
    public function getSelectAlias()
    {
        return $this->propertyName;
    }

    /**
     * @return string
     */
    public function getTableColumnName()
    {
        return $this->propertyName;
    }

    /**
     * @return string The alias of the table with the field's column
     */
    public function getTableAlias()
    {
        return $this->getPropertyDefinition('storeExternally') ? Settings::of($this)->getText('foreignTableAlias') : $this->model->getModelName();
    }

    /**
     * @return string|string[] What a list's filter is called: the table's alias and the column, as the statement names
     *                         them. '' for a field without a filter
     */
    public function getFilterName()
    {
        if ($this->getPropertyDefinition('addDropdownFilter') != true && $this->getPropertyDefinition('addSearchBox') != true) {
            return '';
        }

        return $this->getTableAlias() . '.' . $this->getTableColumnName();
    }

    /**
     * @return string|string[] getFilterName() for a request: PHP makes underscores of dots there, so a $ stands for them
     */
    public function getFilterNameRequest()
    {
        $names = [];

        foreach ((array) $this->getFilterName() as $filterName) {
            $names[] = 'filter_' . str_replace('.', '$', (string) $filterName);
        }

        return (count($names) === 1) ? $names[0] : $names;
    }

    /**
     * @param array<array-key, mixed> $filters As from KenedoView::getFiltersFromUpdatedState()
     * @param string|string[]|null $filterName
     * @return string|list<string>|null null when the filter is not set. '0' is a value: the "No" of every yes/no filter
     */
    protected function getChosenFilterValue($filters, $filterName)
    {
        $value = is_scalar($filterName) ? ($filters[$filterName] ?? '') : '';

        if (is_array($value)) {
            return \array_map('\strval', \array_values(\array_filter($value, '\is_scalar')));
        }

        return (is_scalar($value) && $value !== '') ? (string) $value : null;
    }

    /**
     * @param array<array-key, mixed> $filters The list's current filters
     * @return string HTML of the field's filter above a list, '' where the definition asks for none
     */
    public function getFilterInput(KenedoView $view, $filters)
    {
        $name = \implode('', (array) $this->getFilterNameRequest());
        $chosen = $this->getChosenFilterValue($filters, $this->getFilterName());

        if ($this->getPropertyDefinition('addSearchBox') == true) {
            return Cbx::get(FilterControls::class)->renderSearch($name, $this->getListLabel(), is_array($chosen) ? '' : (string) $chosen);
        }

        if ($this->getPropertyDefinition('addDropdownFilter') == true) {
            return Cbx::get(FilterControls::class)->renderDropdown($name, $this->getPossibleFilterValues(), $chosen);
        }

        return '';
    }

    /**
     * @param string $listLabel The column's
     * @return string What a filter's first choice says, the one that shows every record: "Status: all"
     */
    public static function getFilterAllOptionLabel($listLabel)
    {
        return Cbx::get(FilterControls::class)->getLabelForAll((string) $listLabel);
    }

    /**
     * @return array<array-key, mixed> What the filter sends => its label
     */
    protected function getPossibleFilterValues()
    {
        $labels = (array) $this->getPropertyDefinition('choices', []) + (array) $this->getPropertyDefinition('radios', []);
        $fieldName = ($this->getType() === 'join') ? $this->propertyName : $this->getSelectAlias();

        return ['all' => self::getFilterAllOptionLabel($this->getListLabel())]
            + Cbx::get(FilterChoices::class)->collect($this->model->getRecords(), $this->getType(), $fieldName, $this->model->getTableKey(), $labels, Settings::of($this)->getText('groupby'));
    }
}
