<?php

namespace Rovexo\CbxCore\Catalog\Controllers;

use ConfigboxApiResponse;
use ConfigboxBuilderAssistant;
use ConfigboxBuilderSession;
use ConfigboxCacheHelper;
use ConfigboxChatAdvisorHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Controllers\BuilderController as ConfigboxControllerBuilder;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Opens and closes the product builder on the storefront.
 *
 * `open` is where the back office's link lands. It asks for no sign-in, because the link's secret is the proof: it
 * works once, for minutes, and for the administrator who made it.
 *
 * @see ConfigboxBuilderSession
 */
#[LegacyName('ConfigboxControllerBuilder')]
class BuilderController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'builder';

	/** @return string[] */
	protected function getTaskGuards() {
		return array(
			// The one-time secret proves the caller
			'open'  => KenedoController::GUARD_NONE,
			// Shows only what the session's open builder may show anyway
			'start' => KenedoController::GUARD_NONE,
			'close' => KenedoController::GUARD_FORM,
		);
	}

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return NULL;
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {
		$this->open();
	}

	function open() {

		KenedoPlatform::p()->markResponsePrivate();

		$link = ConfigboxBuilderSession::open(KRequest::getString('t', ''), KRequest::getKeyword('s', 'auto'));

		if (!$link) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('BUILDER_LINK_USED', 'This link does not work any more. Please open the builder from the back office again.'), 'error');
			$this->setRedirect($this->getStartUrl());
			$this->redirect();
			return;
		}

		$this->setRedirect($this->getProductUrl((int) $link->product_id));
		$this->redirect();
	}

	/**
	 * The builder's start where the host has the shop's lists and product pages (Magento), and its pages show no builder:
	 * a page of the shop with the builder alone, from which the assistant makes a product. Without an open builder the
	 * website's start page. ConfigboxBuilderAssistant::getStartUrl() leads here.
	 */
	function start() {

		KenedoPlatform::p()->markResponsePrivate();

		if (ConfigboxBuilderSession::isActive() == false) {
			$this->setRedirect($this->getStartUrl());
			$this->redirect();
			return;
		}

		KenedoPlatform::p()->setDocumentTitle(KText::_('BUILDER_BAR', 'Builder'));
		echo ConfigboxChatAdvisorHelper::getPanelHtml('other');
	}

	function close() {
		ConfigboxBuilderSession::close();
		ConfigboxApiResponse::ok(array('closed' => true, 'redirectUrl' => $this->getStartUrl()))->send();
	}

	/**
	 * @param int $productId 0 for none
	 * @return string Where to configure the product; its own page where it has no configurator page yet
	 */
	protected function getProductUrl($productId) {

		$product = $productId ? ConfigboxCacheHelper::getProduct($productId) : null;

		if (!$product) {
			return $this->getListUrl();
		}

		if ($product->isConfigurable) {
			return KenedoPlatform::p()->getConfiguratorPageUrl($productId, (int) $product->firstPageId, false);
		}

		// No page of it in this shop yet (the host has the product pages): the builder's start
		if (ConfigboxBuilderAssistant::hasNoShopPage($productId)) {
			return $this->getListUrl();
		}

		return KLink::getRoute('index.php?option=com_configbox&view=product&prod_id='.$productId, false);
	}

	/**
	 * @return string The store's first public product list: the builder stands on ConfigBox's pages, and a start page
	 *                is usually none. The start page where there is no list.
	 */
	protected function getListUrl() {
		// The first product list, the website's start page without one; where the host has the lists, its shop
		return ConfigboxBuilderAssistant::getStartUrl();
	}

	/** @return string The website's start page */
	protected function getStartUrl() {
		return KenedoPlatform::p()->getUrlBase().'/';
	}

}
