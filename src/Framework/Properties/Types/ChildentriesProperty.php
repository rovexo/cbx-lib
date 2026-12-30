<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\NewNames;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\Records\ListedRecords;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use stdClass;
use Throwable;

use function array_map;
use function count;
use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * A list of other records on a record's form: the answers of a question, the pictures of a product.
 */
#[LegacyName('KenedoPropertyChildentries')]
class ChildentriesProperty extends KenedoProperty
{
    /**
     * @var string The class name of the view you want to show (e.g. ConfigboxViewAdminproducts). Always use a typical
     * records list view.
     */
    protected $viewClass;
    /**
     * Each filter has this structure: array('filterName'=>'[foreign key property's table alias].[foreign key property's select alias]', 'filterValueKey'=>'[name of your parent model primary key property]')
     * @var array<array-key, array<string, string>> Filters to apply to that view. Filters are the classic filters you use for KenedoModel::getRecords
     * @see KenedoModel::getRecords, KenedoModel::getModelName, KenedoProperty::getPropertyName, KenedoProperty::getSelectAlias
     */
    protected $viewFilters;
    /**
     * @var string Property name of the child's model foreign key field
     */
    protected $foreignKeyField;
    /**
     * @var string Property name of the parent's model primary key field
     */
    protected $parentKeyField;
    /**
     * THREE THINGS THAT CAN HAPPEN TO A PARENT, AND ONE ANSWER EACH.
     *
     * All three default to TRUE - a real parent/child list wants its children to travel, which is
     * what every stock childentries wants and what this type has always done. Set one to `false`
     * where those particular records should stay behind:
     *
     *  - `copyWithParent`   - duplicated when the parent record is copied.
     *  - `deleteWithParent` - removed by a CASCADING delete of the parent (the product cascade behind
     *                         the admin's "delete everything in it" dialog and `cbx_delete_product_deep`).
     *  - `exportWithParent` - carried inside a transfer package built from the parent.
     *
     * THEY ARE THREE DECISIONS, NOT ONE, and the asymmetries are real: an archive that must not be
     * duplicated by a copy may still have to go when its product does; a log worth deleting with its
     * parent is rarely worth shipping to another install inside a package. A customization can embed
     * a list of records that merely BELONG WITH a product rather than TO it - an archive, a usage
     * history, rows another product could adopt - and `childentries` is how such a list gets onto the
     * form.
     *
     * WHAT THEY ARE NOT FOR: the plain embedded list, which names no parent relation at all. That
     * shape is refused by all three walks as a matter of FACT rather than decision.
     * @see namesParentRelation
     *
     * (Renamed from `ignoreOnCopy` / `ignoreOnDelete`, which said "ignore" without saying by whom,
     * and inverted so the three read alike and the default is the value you want when you say
     * nothing. Both were one day old and unreleased, and nothing set either, so there is no
     * compatibility shim - an old name is simply not read.)
     *
     * @var bool
     * @see copy, @see getChildRelation, @see getPropertyChildTransferItems - one reader each
     * @see KenedoModel::copyRulesAndCalculations which reads copyWithParent as well
     */
    protected $copyWithParent;
    /** @var bool @see $copyWithParent - the delete of the trio */
    protected $deleteWithParent;
    /**
     * @var bool @see $copyWithParent - the export of the trio. Read on the way out by
     * @see getPropertyChildTransferItems and on the way back in by @see getTransferChildRelation,
     * so a package cannot bring in what an export would not have carried.
     */
    protected $exportWithParent;

    /**
     * @return string[]
     */
    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets() . '/css/properties/childentries.css'];
    }

    /**
     * Whether this property describes a PARENT/CHILD RELATION at all, rather than a whole list view
     * parked on a tab of a form.
     *
     * THE ONE PREDICATE ALL THREE WALKS ASK, and it exists as one method precisely because there are
     * three of them: copy, the deletion cascade and the export each used to decide this for
     * themselves, from overlapping but different sets of keys, which is how one of them drifts and
     * nobody notices until it walks somewhere it should not.
     *
     * A NO HERE IS A FACT, NOT A PREFERENCE - which is what separates it from the three
     * `*WithParent` settings. Without `viewFilters` there is nothing to select the parent's children
     * by, and an empty filter array is not "no records" but NO RESTRICTION: `getRecords(array())`
     * hands back every record of the child model. Without `foreignKeyField` there is no key to point
     * a copied child back at its new parent, or to collect by. Without `viewClass` there is no child
     * model to reach. Any of them missing and the "children" of this record are the entire table -
     * so a copy would duplicate every currency on the site, a cascade would delete every salutation,
     * and an export would put the lot in a package. None of that is a decision anyone should have to
     * remember to opt out of.
     *
     * @return bool
     */
    protected function namesParentRelation()
    {
        return $this->getPropertyDefinition('viewFilters')
            && $this->getPropertyDefinition('foreignKeyField')
            && $this->getPropertyDefinition('viewClass');
    }

    /**
     * The child records this property owns, for anything that has to walk a record's composition.
     *
     * TWO WAYS TO ANSWER "DO NOT WALK ME", and they are not the same thing:
     *
     *  - `'deleteWithParent' => false` is the model author's decision - these records outlive their
     *    parent.
     *  - @see namesParentRelation saying no is a statement of fact: this is the plain embedded list
     *    shape, whose "children" are every record of that model. A cascade that walked it would
     *    delete the site's currencies along with a product. @see copy and
     *    @see getPropertyChildTransferItems refuse it for the mirror-image reasons, so all three
     *    walks are right by construction and none of them needs to be told.
     *
     * @return array{model: string, foreignKey: string, label: string}|null
     * @see KenedoProperty::getChildRelation for the contract
     */
    public function getChildRelation()
    {
        if (!$this->getPropertyDefinition('deleteWithParent', true) || !$this->namesParentRelation()) {
            return null;
        }

        return [
            'model' => $this->getChildModelClass(),
            'foreignKey' => Settings::of($this)->getText('foreignKeyField'),
            // The label the operator already sees above this list in the form. Better than anything
            // derived from a class name, and translated for free.
            'label' => Settings::of($this)->getText('label'),
        ];
    }

    /**
     * The relation a transfer package's records may be CREATED through - the import-side mirror of
     * @see getPropertyChildTransferItems, gated by the SAME two answers (`exportWithParent` as the
     * decision, @see namesParentRelation as the fact), so what an import will accept through this
     * property is exactly what an export puts under it.
     *
     * This is what makes "may the package create records of this model?" a question to the
     * PROPERTIES rather than to a list of model names: a customization's childentries answers it for
     * the customization's own models without the transfer code knowing they exist, and a tax class
     * or customer group is never created because no property on the way down from a product declares
     * a relation to those models.
     *
     * @return array{model: string, foreignKey: string}|null NULL when nothing travels through here
     * @see ConfigboxProductTransferImportHelper::importNode the caller
     */
    public function getTransferChildRelation()
    {
        if (!$this->travelsWithParent()) {
            return null;
        }

        return ['model' => $this->getChildModelClass(), 'foreignKey' => Settings::of($this)->getText('foreignKeyField')];
    }

    /**
     * The model class this property's records belong to, resolved through the VIEW it names - the
     * property names a list view, and which model that view lists is the view's business. The one
     * resolution all the walks share. @see copy, @see getPropertyChildTransferItems
     *
     * A view that cannot be loaded REFUSES rather than answering "nothing hangs off here". Every
     * caller is on its way to delete, copy or create this property's records, and the two answers
     * are not close: skipping the level leaves rows behind or breaks on their foreign key halfway
     * through, while refusing names the property and stops before anything is touched. Such a
     * property has a broken form as well - it renders that view - so this is not a working install
     * being held back.
     *
     * @return string The child model's class name
     */
    protected function getChildModelClass()
    {
        return NewNames::ofCore($this->getChildModelObject());
    }

    /**
     * @return KenedoModel
     * @see getChildModelClass() for what happens without one
     */
    protected function getChildModelObject()
    {
        $viewClass = Settings::of($this)->getText('viewClass');
        $subject = 'Property ' . $this->model->getModelName() . ':' . $this->propertyName . ' names view class "' . $viewClass . '"';

        try {
            $model = Cbx::get(ListedRecords::class)->getModel($viewClass);
        } catch (Throwable $e) {
            throw KenedoSystemException::fromException($e, $subject . ', which cannot be loaded, so its child model cannot be established.');
        }

        return $model ?? throw KenedoSystemException::logged($subject . ', but that view has no default model, so its child model cannot be established.');
    }

    /**
     * @param stdClass $data No need to add anything to the data object
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
    }

    /**
     * Assembles no value: the rows are records of their own.
     *
     * @return string
     */
    public function getUnwritableReason()
    {
        return 'is a list of records of their own; store them through their own entity';
    }

    /**
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     * @return string[]
     */
    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        return [];
    }

    /**
     * @param object $data
     * @return string[]
     */
    public function getDataKeysForBaseTable($data)
    {
        return [];
    }

    /**
     * Appears on records but is not a column of the model's own table.
     *
     * @return string
     */
    public function getStorageKind()
    {
        return 'derived';
    }

    /**
     * Copies the records in the list along with their parent, unless the definition says they stay behind.
     *
     * @param object $data
     * @param int $newId
     * @param int $oldId
     * @return bool
     */
    public function copy($data, $newId, $oldId)
    {
        // Logged as well: "no child records were copied" and "the property was told not to" would look the same
        if (!$this->getPropertyDefinition('copyWithParent', true)) {
            $this->logCopying('Not copying child records - the property definition says copyWithParent is false.');
            return true;
        }

        if (!$this->namesParentRelation()) {
            $this->logCopying('Not copying child records - the property names no parent relation, so it lists a whole table rather than this record\'s children.');
            return true;
        }

        $model = $this->getChildModelObject();
        $records = Cbx::get(ListedRecords::class)->find($model, $this->getPropertyDefinition('viewFilters'), $data, $oldId);
        $foreignKey = Settings::of($this)->getText('foreignKeyField');

        $this->logCopying('Got ' . count($records) . ' child records of ' . $model::class . ' to copy.');

        foreach ($records as $record) {
            $record->$foreignKey = $newId;

            // The property adds itself to the trail: this is a jump across a property, not down a
            // parent/child model link, and the reason would read as if the parent had copied the child directly
            try {
                $model->copy($record);
            } catch (KenedoException $e) {
                throw $e->addContext('property ' . $this->propertyName . ' of ' . $this->model::class);
            }
        }

        return true;
    }

    /**
     * @param string $message
     * @return void
     */
    protected function logCopying($message)
    {
        KLog::log($this->model::class . '\\' . $this->propertyName . '. Type "' . $this->getType() . '": ' . $message . ' Elapsed time: ' . KLog::time('ModelCopyMethod') . 'ms', 'custom_copying');
    }

    /**
     * The child records that travel inside a transfer package built from $record.
     *
     * THE THIRD WALK. It finds its records exactly as @see copy does and refuses on the same fact as
     * the other two: the plain embedded list would put every salutation, currency or tax class on the
     * install into the package. @see namesParentRelation
     *
     * `'exportWithParent' => false` is the decision half: records that belong with the parent but have
     * no business travelling to another install - a log, a usage history, anything whose meaning is
     * local to this site.
     *
     * @param object $record The parent record
     * @return array<int, mixed> Export data per child record, empty when nothing travels
     * @see $copyWithParent for why this is a separate decision from copying
     */
    public function getPropertyChildTransferItems($record)
    {
        if (!$this->travelsWithParent()) {
            return [];
        }

        $model = $this->getChildModelObject();
        $key = $model->getTableKey();
        $records = Cbx::get(ListedRecords::class)->find($model, $this->getPropertyDefinition('viewFilters'), $record, $record->{$this->model->getTableKey()});

        return array_map(static fn (object $child) => $model->getExportData((int) $child->$key), $records);
    }

    /**
     * Whether the records in the list go into a package with their parent, and may come in with one.
     *
     * @return bool
     */
    protected function travelsWithParent()
    {
        return $this->getType() === 'childentries' && $this->getPropertyDefinition('exportWithParent', true) && $this->namesParentRelation();
    }
}
