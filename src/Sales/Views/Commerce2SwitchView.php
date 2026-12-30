<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxCommerce2Provisional;
use ConfigboxCommerce2Settings;
use ConfigboxCommerceEnums;
use ConfigboxUpdateHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Views\Commerce2SwitchView as ConfigboxViewCommerce2Switch;

/**
 * ConfigboxViewCommerce2Switch — the backend Commerce 2 mode switch. Shows the current mode, the three
 * targets with plain-language explanations, and a snapshot of what is already in the new system (native
 * document counts) so the operator switches with eyes open.
 */
#[LegacyName('ConfigboxViewCommerce2Switch')]
class Commerce2SwitchView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2switch';

	public $component = 'com_configbox';
	public $controllerName = 'commerce2switch';

	/** @var string current mode (off|eval|live) */
	public $currentMode;
	/** @var string[] mode key => localized label */
	public $modeLabels = array();
	/** @var string switch action URL */
	public $urlSwitch;
	/** @var int native (storefront-created) quotes in the new system */
	public $nativeQuotes = 0;
	/** @var int native orders in the new system */
	public $nativeOrders = 0;
	/** @var string|null when the system was last switched to live */
	public $switchedAt;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_SWITCH_TITLE');
	}

	/** Append the styling/test hook class to the wrapper (see the note in ConfigboxViewCommerce2Exit). */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-switch-view';
		return $classes;
	}

	function prepareTemplateVars() {

		$this->currentMode = ConfigboxCommerce2Settings::getMode();
		$this->modeLabels = ConfigboxCommerceEnums::commerceMode();
		$this->switchedAt = ConfigboxCommerce2Settings::get('switched_at');

		$this->urlSwitch = KLink::getRoute('index.php?option=com_configbox&controller=commerce2switch&task=switchMode', false);

		// A snapshot of what the storefront has already produced (native = not a legacy import). Tolerant of
		// the tables not existing yet (very old DB where 3.6.0 hasn't run) — shows zero.
		$this->nativeQuotes = $this->countNative('#__cbx_quote');
		$this->nativeOrders = $this->countNative('#__cbx_order');

		$this->addViewCssClasses();
	}

	/**
	 * Count native documents in a cbx document table, guarding against the table not existing.
	 *
	 * @param string $table
	 * @return int
	 */
	protected function countNative($table) {

		if (ConfigboxUpdateHelper::tableExists($table) == false) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `".$table."` WHERE `source` = 'native'".(($table === '#__cbx_order') ? " AND ".ConfigboxCommerce2Provisional::sqlVisible() : ''));
		return (int) $db->loadResult();
	}

}
