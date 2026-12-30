<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use CbSettings;
use ConfigboxAddonHelper;
use KRequest;
use Rovexo\CbxCore\Catalog\Models\ProductTreeModel as ConfigboxModelProductTree;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductTreeView as ConfigboxViewAdminproducttree;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Html\Html as KenedoHtml;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function in_array;
use function json_decode;

#[LegacyName('ConfigboxViewAdminproducttree')]
class ProductTreeView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproducttree';

	public $component = 'com_configbox';
	public $controllerName = 'adminproducttree';

	/**
	 * @var array $tree
	 * @see ConfigboxModelProductTree::getTree
	 */
	public $tree;

	/**
	 * @var array[] - Array with data for checking what tree nodes shall be open
	 * @see ConfigboxViewAdminproducttree::prepareTemplateVars
	 */
	public $openIds;

	/**
	 * @var string $treeUpdateUrl URL to use for updates.
	 * @see com_configbox.refreshProductTree
	 */
	public $treeUpdateUrl;

	/**
	 * @var boolean Indicates if internal element names shall be shown (depends on backend settings)
	 */
	public $useInternalNames;

	/**
	 * @var boolean Indicates if copy buttons should be shown
	 */
	public $showCopy;

	/**
	 * @var string
	 */
	public $productListsDropdown;

	/**
	 * @return ConfigboxModelProductTree
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductTree');
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/productTree::initProductTreeOnce';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/productTree::initProductTreeEach';
		return $calls;
	}

	function prepareTemplateVars() {

		$productIdOnly = KRequest::getInt('only_product_id', NULL);
		$jsonOpenBranchIds = KRequest::getString('open_branch_ids');
		$controller = KRequest::getKeyword('controller');
		$recordId = KRequest::getInt('id');

		$listId = KRequest::getInt('list_id', NULL);
		
		$model = KenedoModel::getModel('ConfigboxModelProductTree');
		
		$tree = $model->getTree(false, $productIdOnly, $listId);
		$openIds = array('products'=>array(),'pages'=>array(),'questions'=>array());
		$selectedRecord = array('products'=>array(),'pages'=>array(),'questions'=>array());

		// In case we got open tree ids from the request, replace the default one
		if ($jsonOpenBranchIds) {
			$openIds = json_decode($jsonOpenBranchIds, true);
		}

		// Hack something into it: If the page loads a product, page or question, then have the right tree branch open.
		if ($controller == 'adminquestions') {
			if ($recordId) {
				$openIds['questions'][] = $recordId;
				$selectedRecord['questions'][$recordId] = true;
			}
		}

		if ($controller == 'adminpages') {
			if ($recordId) {
				$openIds['pages'][] = $recordId;
				$selectedRecord['pages'][$recordId] = true;
			}
		}

		if ($controller == 'adminproducts') {
			if ($recordId) {
				$openIds['products'][] = $recordId;
				$selectedRecord['products'][$recordId] = true;
			}
		}

		// Now traverse up the tree, find the expanded branches and mark their parent branches as opened
		foreach ($tree as &$product) {

			$product['active'] = (!empty($selectedRecord['products'][$product['id']]));

			foreach ($product['pages'] as &$page) {

				$page['active'] = (!empty($selectedRecord['pages'][$page['id']]));

				if (in_array($page['id'], $openIds['pages'])) {
					$openIds['products'][] = $product['id'];
				}

				foreach($page['questions'] as &$question) {

					$question['active'] = (!empty($selectedRecord['questions'][$question['id']]));

					if (in_array($question['id'], $openIds['questions'])) {
						$openIds['products'][] = $product['id'];
						$openIds['pages'][] = $page['id'];
					}

				}
			}

		}

		$openIds['questions'] = array();

		$this->treeUpdateUrl = KLink::getRoute('index.php?option=com_configbox&controller=adminproducttree&lang='.KText::getLanguageCode().'&output_mode=view_only', false);

		$this->tree = $tree;
		$this->openIds = $openIds;

		$this->useInternalNames = CbSettings::getInstance()->get('use_internal_question_names');

		$this->showCopy = ConfigboxAddonHelper::hasAddon('copying');

		// product list select dropdown box
		$listsModel = KenedoModel::getModel('ConfigboxModelLists');
		$listings = $listsModel->getRecords();
		$options = array(KenedoProperty::getFilterAllOptionLabel(KText::_('Product list')));
		foreach ($listings as $listing) {
			$options[$listing->id] = $listing->title;
		}
		$this->productListsDropdown = KenedoHtml::getSelectField('product_tree_list_id', $options, $listId, 0, false);

	}
	
}