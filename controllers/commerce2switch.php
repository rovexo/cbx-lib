<?php
defined('CB_VALID_ENTRY') or die();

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
class ConfigboxControllerCommerce2Switch extends KenedoController {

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
	 * Back office, every task: the mode is a site-wide setting. The name carries no `admin` prefix,
	 * so without this `switchMode?mode=live` switched the checkout for an anonymous caller.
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
	 */
	function switchMode() {

		$mode = KRequest::getString('mode');

		if (ConfigboxCommerce2Settings::setMode($mode) === false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_SWITCH_INVALID_MODE'));
		}
		else {
			$labels = ConfigboxCommerceEnums::commerceMode();
			$label = isset($labels[$mode]) ? $labels[$mode] : $mode;
			KenedoPlatform::p()->sendSystemMessage(KText::sprintf('COMMERCE2_SWITCH_MODE_SET', $label), 'notice');
			KLog::log('Commerce 2 mode switched to "'.$mode.'".', 'debug');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=commerce2switch', false));
		$this->redirect();
	}

	/**
	 * During evaluation: whether the cart still offers the classic buttons next to the Commerce 2 one
	 * (posted `classic_cart_buttons`, 1 or 0). See ConfigboxCommerce2Settings::showsClassicCartButtons().
	 */
	function setClassicCartButtons() {

		$show = (KRequest::getInt('classic_cart_buttons', 0) === 1);
		ConfigboxCommerce2Settings::set('classic_cart_buttons', $show ? '1' : '0');

		$message = $show
			? KText::_('COMMERCE2_SWITCH_CLASSIC_BUTTONS_ON', 'The cart offers the classic buttons too.')
			: KText::_('COMMERCE2_SWITCH_CLASSIC_BUTTONS_OFF', 'The cart offers only the Commerce 2 button.');
		KenedoPlatform::p()->sendSystemMessage($message, 'notice');

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=commerce2switch', false));
		$this->redirect();
	}

}
