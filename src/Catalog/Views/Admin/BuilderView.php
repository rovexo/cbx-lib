<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use ConfigboxBuilderAssistant;
use ConfigboxBuilderRecords;
use ConfigboxBuilderWorkingCopy;
use ConfigboxDraftVisibility;
use KRequest;
use Rovexo\CbxCore\Catalog\Controllers\Admin\BuilderController as ConfigboxControllerAdminbuilder;
use Rovexo\CbxCore\Catalog\Views\Admin\BuilderView as ConfigboxViewAdminbuilder;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_map;
use function array_sum;
use function sprintf;

/**
 * The parts of the storefront builder: bar, toolbar of "Point at it", dialogs.
 *
 * @see ConfigboxControllerAdminbuilder
 */
#[LegacyName('ConfigboxViewAdminbuilder')]
class BuilderView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbuilder';

	public $component = 'com_configbox';
	public $controllerName = 'adminbuilder';

	/** @var int */
	public $productId = 0;

	/** @var string */
	public $title = '';

	/** @var bool Whether the product itself is a draft */
	public $isNew = false;

	/** @var int How many records of the product are drafts */
	public $draftCount = 0;

	/** @var int The product this one is the working copy of */
	public $workingCopyOf = 0;

	/** @var string Address of the product's working copy, '' where there is none */
	public $workingCopyUrl = '';

	/** @var int[] Products visitors do not see yet: their cards in a product list say so */
	public $hiddenProductIds = array();

	/** @var array ConfigboxBuilderRelease::getReport(), for the dialog */
	public $report = array();

	/** @var string What was pointed at */
	public $entity = '';

	/** @var int */
	public $recordId = 0;

	/** @var string */
	public $recordTitle = '';

	/** @var string Its form in the back office */
	public $editUrl = '';

	/** @var bool Whether the builder itself can move and delete it */
	public $isMovable = false;

	/** @var bool Whether visitors see it already */
	public $isPublic = false;

	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @param int $productId 0 on a page without a product
	 * @return $this
	 */
	function setProductId($productId) {

		$this->hiddenProductIds = ConfigboxDraftVisibility::getDraftIds('product');
		$this->productId = ConfigboxBuilderAssistant::findPlace('product', (int) $productId) ? (int) $productId : 0;

		if ($this->productId) {
			$drafts = ConfigboxDraftVisibility::getDraftsOfProduct($this->productId);
			$this->title = ConfigboxBuilderAssistant::getTitle('product', $this->productId);
			$this->isNew = isset($drafts['product']);
			$this->draftCount = array_sum(array_map('count', $drafts));

			$copy = ConfigboxBuilderWorkingCopy::getByCopy($this->productId);
			$this->workingCopyOf = $copy ? (int) $copy->product_id : 0;
			$this->workingCopyUrl = ConfigboxBuilderWorkingCopy::getByProduct($this->productId) ? ConfigboxBuilderWorkingCopy::getUrlOfCounterpart($this->productId, KRequest::getInt('pageId', 0)) : '';
		}

		return $this;
	}

	/**
	 * @param string $entity
	 * @param int    $id
	 * @return $this
	 */
	function setRecord($entity, $id) {

		if (ConfigboxBuilderAssistant::findPlace($entity, (int) $id)) {
			$this->entity = $entity;
			$this->recordId = (int) $id;
			$this->recordTitle = ConfigboxBuilderAssistant::getTitle($entity, (int) $id);
			$this->editUrl = ConfigboxBuilderAssistant::getBackOfficeUrl($entity, (int) $id);
			$this->isMovable = ConfigboxBuilderRecords::isMovable($entity) && !$this->workingCopyUrl;
			$this->isPublic = !ConfigboxBuilderAssistant::isHidden($entity, (int) $id);
		}

		return $this;
	}

	/** @return string What the dialog before deleting says */
	function getDeletionText() {

		if ($this->entity === 'product' && ConfigboxBuilderWorkingCopy::getByCopy($this->recordId)) {
			return KText::_('BUILDER_DISCARD_TEXT', 'Everything changed in the working copy is lost. The public product stays as it is.');
		}

		$texts = array(
			'product'  => KText::_('BUILDER_DELETE_TEXT_PRODUCT', '“%s” is deleted for good, with all its pages, questions and answers.'),
			'page'     => KText::_('BUILDER_DELETE_TEXT_PAGE', '“%s” is deleted for good, with all its questions and answers.'),
		);

		$text = sprintf($texts[$this->entity] ?? KText::_('BUILDER_DELETE_TEXT', '“%s” is deleted for good.'), $this->recordTitle);

		return $this->isPublic ? $text.' '.KText::_('BUILDER_DELETE_PUBLIC', 'Visitors see it now, so it disappears for them at once. A backup of the product is made first.') : $text;
	}

	/** @return string What the entity is called */
	function getEntityLabel() {

		$labels = array(
			'product'      => KText::_('Product'),
			'page'         => KText::_('Page'),
			'question'     => KText::_('Question'),
			'answer'       => KText::_('Answer'),
			'product-list' => KText::_('Product list'),
		);

		return isset($labels[$this->entity]) ? $labels[$this->entity] : '';
	}

}
