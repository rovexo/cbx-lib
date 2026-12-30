<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use ConfigboxCommerce2Settings;
use ConfigboxCommerceEnums;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\Commerce2SwitchController as ConfigboxControllerCommerce2Switch;
use Rovexo\CbxCore\Sales\Views\Commerce2SwitchView as ConfigboxViewCommerce2Switch;

/**
 * ConfigboxControllerCommerce2Switch — the backend screen that moves the Commerce 2 lifecycle mode between
 * off / eval / live. This is the only way to turn the parallel subsystem on: with the mode off (the default)
 * the admin menu group and the whole storefront stay hidden.
 *
 *   off  — legacy only; Commerce 2 invisible.
 *   eval — the new admin screens + storefront are reachable for evaluation, alongside the classic flow.
 *   live — the new system is the switched-over one.
 *
 * Phase 1 has no importer yet, so switching is fully reversible and never wipes anything — it only flips the
 * flag. (The deferred import wizard adds the wipe/guard lifecycle around this same flag.)
 *
 * @see ConfigboxCommerce2Settings
 * @see [[configbox-commerce2-mode-gate]]
 */
#[LegacyName('ConfigboxControllerCommerce2Switch')]
class Commerce2SwitchController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2switch';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewCommerce2Switch
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCommerce2Switch');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Back office, every task: the mode is a site-wide setting. The name carries no `admin` prefix:
	 * it is this declaration that makes `switchMode` ask for back-office access.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	function display() {
		$this->getDefaultView()->display();
	}

	/**
	 * Apply a new mode (from the posted `mode` field), then return to the switch screen with a message.
	 *
	 * @return Rovexo\CbxCore\Framework\Http\RedirectResponse The redirect to the switch screen, with the message it shows
	 */
	function switchMode() {

		$mode = KRequest::getString('mode');
		$switchScreen = KLink::getRoute('index.php?option=com_configbox&controller=commerce2switch', false);

		if (ConfigboxCommerce2Settings::setMode($mode) === false) {
			return $this->getResponses()->redirect($switchScreen, 303, KText::_('COMMERCE2_SWITCH_INVALID_MODE'), 'error');
		}

		$labels = ConfigboxCommerceEnums::commerceMode();
		$label = isset($labels[$mode]) ? $labels[$mode] : $mode;
		KLog::log('Commerce 2 mode switched to "'.$mode.'".', 'debug');

		return $this->getResponses()->redirect($switchScreen, 303, KText::sprintf('COMMERCE2_SWITCH_MODE_SET', $label), 'notice');
	}

}
