<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use ConfigboxBackOfficeAccounts;
use ConfigboxBuilderSession;
use ConfigboxProductTransferHelper;
use ConfigboxProductTransferImportHelper;
use ConfigboxProductTransferJobHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Controllers\Admin\ProductTransferController as ConfigboxControllerAdminproducttransfer;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductTransferView as ConfigboxViewAdminproducttransfer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Throwable;

use function array_map;
use function count;
use function in_array;
use function mb_strpos;
use function mb_strtolower;
use function trim;

/**
 * The Product Transfer page.
 *
 * Two halves on one screen because they are two ends of one job: pick products and export a package,
 * or drop a package in and import it. An administrator moving a product from staging to live does
 * both, on two sites, within a few minutes.
 *
 * @see ConfigboxControllerAdminproducttransfer for the endpoints
 */
#[LegacyName('ConfigboxViewAdminproducttransfer')]
class ProductTransferView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproducttransfer';

	public $component = 'com_configbox';
	public $controllerName = 'adminproducttransfer';

	/** @var object[] Products to list, after filtering */
	public $products;

	/** @var array Current filter values, so the form can show what was applied */
	public $filters;

	/** @var array Product lists to offer as a filter, as id => title */
	public $productLists;

	/** @var int Total products before filtering, for the "showing x of y" line */
	public $totalProducts;

	/** @var bool Whether an import can stay hidden: that is released in the product builder, which needs the assistant */
	public $canKeepHidden = false;

	function getPageTitle() {
		return KText::_('Product Transfer');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/product-transfer.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/producttransfer::init';
		return $calls;
	}

	function prepareTemplateVars() {

		// Opening this screen is a good moment to drop packages left by imports that finished (or were
		// abandoned) a day ago. CBX has no scheduler of its own, and an uploaded package is a copy of
		// someone's catalogue - it should not sit in the data store indefinitely.
		ConfigboxProductTransferJobHelper::cleanUp();

		$this->canKeepHidden = ConfigboxBuilderSession::mayBuild(ConfigboxBackOfficeAccounts::getCurrentUserId());

		// `all` is the no-filter sentinel, which is what Kenedo's own generated filters use
		// (KenedoProperty::getFilterInput passes it to KenedoHtml::getSelectField). It matters
		// visually, not just for tidiness: an option whose value is the EMPTY STRING is treated by the
		// admin's Tom Select as "nothing selected", so the control rendered blank instead of showing
		// "No Status filter" the way every other list screen's dropdown does. Normalised to '' here so
		// the filtering below keeps its one meaning of "no filter".
		$published = (string)KRequest::getVar('filter_published', '');

		$this->filters = array(
			'search'    => trim((string)KRequest::getVar('filter_search', '')),
			'published' => ($published === 'all') ? '' : $published,
			'list'      => (int)KRequest::getVar('filter_list', 0),
		);

		$this->productLists = $this->getProductLists();

		$productModel = KenedoModel::getModel('ConfigboxModelProducts');

		// The whole catalogue, then filtered here. A CBX catalogue is tens to hundreds of products,
		// and going through the model is what resolves the translatable title - which is the field the
		// search is most useful against, and which does not live in the products table at all.
		$allProducts = $productModel->getRecords();

		$this->totalProducts = count($allProducts);
		$this->products = $this->applyFilters($allProducts);

	}

	/**
	 * @param object[] $products
	 * @return object[]
	 */
	protected function applyFilters($products) {

		$search = $this->filters['search'] !== '' ? mb_strtolower($this->filters['search']) : '';
		$published = $this->filters['published'];
		$listId = $this->filters['list'];

		$productIdsInList = $listId ? $this->getProductIdsInList($listId) : NULL;

		$filtered = array();

		foreach ($products as $product) {

			if ($published !== '' && (string)$product->published !== $published) {
				continue;
			}

			if ($productIdsInList !== NULL && !in_array((int)$product->id, $productIdsInList, true)) {
				continue;
			}

			if ($search !== '') {

				$title = mb_strtolower(ConfigboxProductTransferHelper::getRecordTitle($product));
				$sku = mb_strtolower((string)($product->sku ?? ''));

				if (mb_strpos($title, $search) === false && mb_strpos($sku, $search) === false) {
					continue;
				}

			}

			$filtered[] = $product;

		}

		return $filtered;

	}

	/**
	 * @param int $listId
	 * @return int[]
	 */
	protected function getProductIdsInList($listId) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery(
			"SELECT `product_id` FROM `#__cbx_xref_list_product` WHERE `list_id` = :listId",
			array('listId' => (int)$listId)
		);

		return array_map('intval', $db->loadResultList());

	}

	/**
	 * Product lists, for the filter. Titles come through the model because they are translatable and
	 * are not columns of the lists table.
	 *
	 * @return array id => title
	 */
	protected function getProductLists() {

		$lists = array();

		try {
			$listModel = KenedoModel::getModel('ConfigboxModelLists');
			foreach ($listModel->getRecords() as $list) {
				$lists[(int)$list->id] = ConfigboxProductTransferHelper::getRecordTitle($list) ?: KText::sprintf('List %s', $list->id);
			}
		}
		catch (Throwable $e) {
			// A filter that cannot be built is not a reason to withhold the page - the list simply is
			// not offered.
			KLog::log('Product transfer screen could not load product lists for the filter: '.$e->getMessage(), 'product_transfer');
		}

		return $lists;

	}

	/**
	 * @return string[] The import modes, as value => label
	 */
	public function getModes() {

		// ADMIN-SPEAK, NOT TECH-SPEAK. These read to a store administrator, who does not think about
		// record IDs: what they want to know is whether this adds products or replaces the ones already
		// here. "Keep the original IDs (overwrite)" described the implementation, and the ID is the
		// mechanism, not the decision.
		return array(
			ConfigboxProductTransferImportHelper::MODE_NEW => KText::_('Add as new products'),
			ConfigboxProductTransferImportHelper::MODE_EXACT => KText::_('Replace the matching products'),
		);

	}

}
