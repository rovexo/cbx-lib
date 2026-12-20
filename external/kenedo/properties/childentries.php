<?php 
defined('CB_VALID_ENTRY') or die(); 

class KenedoPropertyChildentries extends KenedoProperty {

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/childentries.css');
	}

	/**
	 * @var string The class name of the view you want to show (e.g. ConfigboxViewAdminproducts). Always use a typical
	 * records list view.
	 */
	protected $viewClass;
	/**
	 * Each filter has this structure: array('filterName'=>'[foreign key property's table alias].[foreign key property's select alias]', 'filterValueKey'=>'[name of your parent model primary key property]')
	 * @var array[] Filters to apply to that view. Filters are the classic filters you use for KenedoModel::getRecords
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
	protected function namesParentRelation() {

		return (
			!empty($this->getPropertyDefinition('viewFilters'))
			&& !empty($this->getPropertyDefinition('foreignKeyField'))
			&& !empty($this->getPropertyDefinition('viewClass'))
		);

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
	 * @return array|null
	 * @see KenedoProperty::getChildRelation for the contract
	 */
	public function getChildRelation() {

		if (!$this->getPropertyDefinition('deleteWithParent', true)) {
			return NULL;
		}

		if (!$this->namesParentRelation()) {
			return NULL;
		}

		return array(
			'model'      => $this->getChildModelClass(),
			'foreignKey' => $this->getPropertyDefinition('foreignKeyField'),
			// The label the operator already sees above this list in the form. Better than anything
			// derived from a class name, and translated for free.
			'label'      => (string)$this->getPropertyDefinition('label', ''),
		);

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
	 * @return array|null ['model'=>string, 'foreignKey'=>string], NULL when nothing travels through here
	 * @see ConfigboxProductTransferImportHelper::importNode the caller
	 */
	public function getTransferChildRelation() {

		if ($this->getType() != 'childentries') {
			return NULL;
		}

		if (!$this->getPropertyDefinition('exportWithParent', true)) {
			return NULL;
		}

		if (!$this->namesParentRelation()) {
			return NULL;
		}

		return array(
			'model'      => $this->getChildModelClass(),
			'foreignKey' => $this->getPropertyDefinition('foreignKeyField'),
		);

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
	protected function getChildModelClass() {

		$viewClass = $this->getPropertyDefinition('viewClass');

		try {
			$view = KenedoView::getView($viewClass);
			$model = $view->getDefaultModel();
		}
		catch (Throwable $e) {
			throw KenedoSystemException::fromException($e, 'Property '.$this->model->getModelName().':'.$this->propertyName.' names view class "'.$viewClass.'", which cannot be loaded, so its child model cannot be established.');
		}

		if (!$model) {
			throw KenedoSystemException::logged('Property '.$this->model->getModelName().':'.$this->propertyName.' names view class "'.$viewClass.'", but that view has no default model, so its child model cannot be established.');
		}

		return get_class($model);

	}

	/**
	 * @param object $data No need to add anything to the data object
	 */
	function getDataFromRequest( &$data ) {

	}

	/** Assembles no value: the rows are records of their own. */
	public function getUnwritableReason() {
		return 'is a list of records of their own; store them through their own entity';
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	/**
	 * Tells which keys of our data object have values that go into the base table during storing
	 *
	 * @param $data
	 * @return array
	 */
	function getDataKeysForBaseTable($data) {
		return array();
	}

    function copy($data, $newId, $oldId) {

		$logPrefix = get_class($this->model).'\\'.$this->propertyName.'. Type "'.$this->getType().'": ';

		// Asked before anything is loaded. A property that declares its children none of the copy's
		// business is not a failure to report - it is a decision the model made - so this returns
		// the same true a successful copy returns and the model carries on with the next property.
		//
		// Logged all the same, in the same channel as the rest of the copy: "no child records were
		// copied" and "the property was told not to" look identical in a log that only records the
		// first. @see $copyWithParent for why the setting exists.
		if (!$this->getPropertyDefinition('copyWithParent', true)) {
			KLog::log($logPrefix.' Not copying child records - the property definition says copyWithParent is false. Elapsed time: '.KLog::time('ModelCopyMethod').'ms', 'custom_copying');
			return true;
		}

		// THE PLAIN EMBEDDED LIST HAS NOTHING TO COPY, and saying so here is the difference between a
		// copy and a catastrophe: the loop below would build an EMPTY filter array, and that is not
		// "no records" but every record of the child model. Copying a product carrying such a list
		// duplicated every salutation on the site, twice. @see namesParentRelation - the same fact
		// the deletion and export walks refuse on, asked once.
		if (!$this->namesParentRelation()) {
			KLog::log($logPrefix.' Not copying child records - the property names no parent relation, so it lists a whole table rather than this record\'s children. Elapsed time: '.KLog::time('ModelCopyMethod').'ms', 'custom_copying');
			return true;
		}

		KLog::log($logPrefix.' Searching for child records. Elapsed time: '.KLog::time('ModelCopyMethod').'ms', 'custom_copying');

        // Get the child view..
        $view = KenedoView::getView($this->getPropertyDefinition('viewClass'));
        // ..and it's model
        $model = $view->getDefaultModel();

        // Get the filter information (this is filtering the items to show in the form)
        $viewFilters = $this->getPropertyDefinition('viewFilters');

        // Prepare the filter array for loading the child records
        $filters = array();

        // filterName is the column you filter for
        // filterValueKey is the property in $data that has the value to search for (e.g. for gallery images it would be the product's ID)
        foreach ($viewFilters as $viewFilter) {
            // if filter contains id, set it to oldId
            if($viewFilter['filterValueKey'] == 'id') $filters[$viewFilter['filterName']] = $oldId;
            else $filters[$viewFilter['filterName']] = $data->{$viewFilter['filterValueKey']};
        }

        // This should give you all the child records to copy
        $recordsToCopy = $model->getRecords($filters);

		KLog::log($logPrefix.' Child model is '.get_class($model).'. Elapsed time: '.KLog::time('ModelCopyMethod').'ms', 'custom_copying');
		KLog::log($logPrefix.' Got '.count($recordsToCopy).' child records to copy. Elapsed time: '.KLog::time('ModelCopyMethod').'ms', 'custom_copying');

        // Loop through them..
        foreach ($recordsToCopy as $recordToCopy) {
            // .. take the child's property name for the fk
            $fkPropName = $this->getPropertyDefinition('foreignKeyField');
            // set it to the new parent id
            $recordToCopy->{$fkPropName} = $newId;
            // and finally copy it.
			//
			// This is the second recursion path into copy() - a product list copying its entries, a
			// product copying its pages. A refusal from the child now travels as an exception with its
			// reason intact, so there is no return value to inspect and nothing here has to guess what
			// went wrong in order to pass a string upwards.
			//
			// The property adds itself to the trail because the model chain alone would not show it:
			// this is a jump ACROSS a property, not down a parent/child model link, so without it the
			// reason would read as though the parent had copied the child directly.
			try {
				$model->copy($recordToCopy);
			}
			catch (KenedoException $e) {
				throw $e->addContext('property '.$this->propertyName.' of '.get_class($this->model));
			}

        }

		return true;

    }

	/**
	 * The child records that travel inside a transfer package built from $record.
	 *
	 * THE THIRD WALK, and until now the only one that could go where it should not. It builds its
	 * filters exactly as @see copy does, so it inherited the same trap: a property naming no parent
	 * relation produced an EMPTY filter array, and `getRecords(array())` is every record of the child
	 * model - so a package exported from a product carrying such a list contained every salutation,
	 * currency or tax class on the install, and an import would have written them into the target.
	 * Refused here on the same fact the other two refuse on. @see namesParentRelation
	 *
	 * `'exportWithParent' => false` is the decision half: records that belong with the parent but have
	 * no business travelling to another install - a log, a usage history, anything whose meaning is
	 * local to this site.
	 *
	 * @param object $record The parent record
	 * @return array[] Export data per child record, empty when nothing travels
	 * @see $copyWithParent for why this is a separate decision from copying
	 */
	function getPropertyChildTransferItems($record) {

		if ($this->getType() != 'childentries') {
			return [];
		}

		if (!$this->getPropertyDefinition('exportWithParent', true)) {
			return [];
		}

		if (!$this->namesParentRelation()) {
			return [];
		}

		// $recordId will be the childentries' parent record ID
		$recordId = $record->{$this->model->getTableKey()};

		// Get the child view..
		$view = KenedoView::getView($this->getPropertyDefinition('viewClass'));
		// ..and it's model
		$model = $view->getDefaultModel();

		// Get the filter information (this is filtering the items to show in the form)
		$viewFilters = $this->getPropertyDefinition('viewFilters');

		// Prepare the filter array for loading the child records
		$filters = array();

		// filterName is the column you filter for
		// filterValueKey is the property in $data that has the value to search for (e.g. for gallery images it would be the product's ID)
		foreach ($viewFilters as $viewFilter) {
			if ($viewFilter['filterValueKey'] == 'id') {
				$filters[$viewFilter['filterName']] = $recordId;
			}
			else {
				$filters[$viewFilter['filterName']] = $record->{$viewFilter['filterValueKey']};
			}
		}

		// This should give you all the child records to copy
		$childRecords = $model->getRecords($filters);

		$childKeyName = $model->getTableKey();

		$childEntryDataItems = [];

		// Loop through them..
		foreach ($childRecords as $childRecord) {
			$childEntryDataItems[] = $model->getExportData($childRecord->{$childKeyName});
		}

		return $childEntryDataItems;

	}


	/**
	 * Appears on records but is not a column of the model's own table.
	 * @return string
	 */
	public function getStorageKind() {
		return 'derived';
	}

}
