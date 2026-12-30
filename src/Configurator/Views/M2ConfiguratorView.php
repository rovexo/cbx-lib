<?php

namespace Rovexo\CbxCore\Configurator\Views;

use ConfigboxPermissionHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Configurator\Views\ConfiguratorPageView as ConfigboxViewConfiguratorpage;
use Rovexo\CbxCore\Configurator\Views\M2ConfiguratorView as ConfigboxViewM2configurator;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxViewM2configurator')]
class M2ConfiguratorView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'm2configurator';

	/**
	 * @var array M2 config info data
	 */
	public $configInfo;

	/**
	 * @var int M2 custom option ID
	 */
	public $magentoOptionId;

	/**
	 * @var float Tax rate for the given Magento product
	 */
	public $taxRate;

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/configurator.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		// We preload configurator and server for a slight speed boost
		$calls[] = 'configbox/configurator';
		$calls[] = 'configbox/server';
		$calls[] = 'configbox/m2::loadConfigurator';

		return $calls;
	}

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/**
	 * A guest on a store that configures for signed-in customers only gets the login-required
	 * note where the configurator's loader would be - and, because this view is then never
	 * rendered, none of its assets and no `configbox/m2::loadConfigurator` init call, so the page
	 * never even asks for the fragment. The controller refuses that fragment too
	 * (ConfigboxControllerM2configurator::execute()); this is the half the visitor sees.
	 *
	 * @see ConfigboxPermissionHelper::canUseConfigurator()
	 */
	function display() {

		if (ConfigboxPermissionHelper::canUseConfigurator() == false) {
			KenedoView::getView('ConfigboxViewLoginrequired')->display();
			return;
		}

		parent::display();

	}

	function prepareTemplateVars() {

		// Notes what a visitor answers before the questions are bound. Has to be in the page: what the
		// configurator's own view declares is lost in the XHR that brings it.
		KenedoPlatform::p()->addScriptDeclaration(ConfigboxViewConfiguratorpage::getEarlyEntriesJs(), true, true);

	}

	/**
	 * @param array $configInfo
	 * @return $this
	 */
	function setConfigInfo($configInfo) {
		$this->configInfo = $configInfo;
		return $this;
	}

	/**
	 * @param float $taxRate
	 * @return $this
	 */
	function setTaxRate($taxRate) {
		$this->taxRate = $taxRate;
		return $this;
	}

	/**
	 * @param int $id
	 * @return $this
	 */
	function setMagentoOptionId($id) {
		$this->magentoOptionId = $id;
		return $this;
	}

}