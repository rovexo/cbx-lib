<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordProductList|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordProductList[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteProductList getDataFromRequest()
 */
class ConfigboxModelLists extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'product-list';
	}

	/**
	 * This model was renamed from ConfigboxModelAdminlistings ("product listing" became "product list") before it
	 * lost the admin prefix. parent:: covers the prefix; this adds the site's
	 * model_property_customization/adminlistings.php from before the first rename.
	 * @see KenedoModel::getCustomPropertyDefinitions
	 */
	function getLegacyCustomizationAliases() {
		return array_merge(parent::getLegacyCustomizationAliases(), array('adminlistings'));
	}

	function getTableName() {
		return '#__configbox_lists';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name'=>'id',
			'type'=>'id',
			'default'=>0,
			'label'=>KText::_('ID'),
			'positionList'=>10000,
			'canSortBy'=>true,
			'positionForm'=>10000,
		);

		$propDefs['title'] = array(
			'name'=>'title',
			'label'=>KText::_('Title'),
			'type'=>'translatable',
			'langType'=>20,
			'required'=>1,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminlists',
			'positionList'=>20000,
			'canSortBy'=>true,
			'positionForm'=>20000,
			'apiTitle'=>'Title',
			'apiDescription'=>'The product list\'s name, shown as the heading of its storefront page.',
		);

		$propDefs['layoutname'] = array(
			'name'=>'layoutname',
			'label'=>KText::_('Template'),
			'type'=>'pseudojoin',
			'isPseudoJoin'=>true,

			'propNameKey'=>'value',
			'propNameDisplay'=>'title',

			'modelClass'=>'ConfigboxModelTemplates',
			'modelMethod'=>'getProductsTemplates',

			'default'=>'default',
			'tooltip'=>KText::_('If you created special templates for product overviews you can choose it here.'),
			'required'=>0,
			'listCellWidth'=>'100px',

			'canSortBy'=>true,
			'positionList'=>30000,
			'positionForm'=>30000,
		);

		$propDefs['published'] = array(
			'name'=>'published',
			'label'=>KText::_('Active'),
			'type'=>'published',
			'default'=>1,
			'addDropdownFilter'=>true,
			'listCellWidth'=>'50px',
			'positionList'=>40000,
			'canSortBy'=>true,
			'positionForm'=>40000,
		);

		$propDefs['description_start'] = array(
			'name'=>'description_start',
			'type'=>'groupstart',
			'title'=>KText::_('Description'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>50000,
		);

		$propDefs['description'] = array(
			'name'=>'description',
			'label'=>KText::_('Description'),
			'type'=>'translatable',
			'langType'=>40,
			'required'=>0,
			'tooltip'=>KText::_('This text is shown on top of the product list - above the list of products.'),
			'options'=>'USE_HTMLEDITOR ALLOW_HTML',
			'positionForm'=>60000,
			'apiTitle'=>'Description',
			'apiDescription'=>'Rich text rendered above the products. Accepts HTML.',
		);

		$propDefs['description_end'] = array(
			'name'=>'description_end',
			'type'=>'groupend',
			'positionForm'=>70000,
		);

		$propDefs['assignments_group'] = array(
			'name'=>'assignments_group',
			'type'=>'groupstart',
			'title'=>KText::_('Products in this list'),
			'notes'=>KText::_('GROUP_NOTE_LISTING_ASSIGNMENTS'),
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>90000,
		);

		$propDefs['product_sorting'] = array(
			'name'=>'product_sorting',
			'label'=>KText::_('Sort products by'),
			'type'=>'dropdown',
			'default'=>0,
			'choices'=> array(0=>KText::_('Title'), 1=>KText::_('Manual ordering')),
			'positionForm'=>100000,
			'apiTitle'=>'Product order',
			'apiDescription'=>'How products are ordered on the list page. `manual` uses the order set by the assignment records; the other values sort by the named field.',
		);

		$propDefs['product_assignments'] = array (
			'name'=>'product_assignments',
			'label'=>KText::_('Products'),
			'hideAdminLabel'=>true,
			'titleInListToolbar'=>true,
			'type'=>'childentries',
			'viewClass'=>'ConfigboxViewAdminproductlistassignments',
			'viewFilters'=>array(
				array('filterName'=>'productlistassignments.list_id', 'filterValueKey'=>'id'),
			),
			// The child row points back at its list through list_id - which is also what viewFilters
			// filters on. It said product_id, so copying a list wrote the new list's id into the
			// product column: the foreign key rejected it (no product has that id), and had it not,
			// the copy would have added a bogus product to the ORIGINAL list.
			'foreignKeyField'=>'list_id',
			'parentKeyField'=>'id',
			'positionForm'=>110000,
		);

		$propDefs['assignments_group_end'] = array(
			'name'=>'assignments_group_end',
			'type'=>'groupend',
			'positionForm'=>120000,
		);

		// Fields that sat outside any group get one, so every field of the form lines up with the
		// grouped ones (a loose field and a grouped field are indented differently).
		$propDefs['general_start'] = array(
			'name'=>'general_start',
			'type'=>'groupstart',
			'title'=>KText::_('General'),
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>15000,
		);

		$propDefs['general_end'] = array(
			'name'=>'general_end',
			'type'=>'groupend',
			'positionForm'=>45000,
		);

		return $propDefs;

	}

	function canDelete($id) {

		$db = KenedoPlatform::getDb();
		$query = "SELECT `id` FROM `#__configbox_xref_list_product` WHERE `list_id` = ".intval($id)." LIMIT 1";
		$db->setQuery($query);
		$result = $db->loadResult();

		if (!$result) {
			return true;
		}
		else {
			throw new KenedoValidationException(KText::_('Could not delete product list, because it contains products.'));
		}
	}

}