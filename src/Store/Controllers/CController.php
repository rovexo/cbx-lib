<?php

namespace Rovexo\CbxCore\Store\Controllers;

use ConfigboxConfigurationLinks;
use ConfigboxLoginHelper;
use ConfigboxPermissionHelper;
use ConfigboxRateLimitHelper;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\CController as ConfigboxControllerC;

use function strtolower;

/**
 * ConfigboxControllerC - where a configuration's short link lands: /cbx-api/c/<code>. The name is that short because it
 * is part of the link. The part after it is the link's code, not a task.
 *
 * Changes nothing for the visitor (messengers open links for their previews): it leads to the configurator page with the
 * code after the #, and that page's script opens the configuration.
 *
 * @see ConfigboxConfigurationLinks
 */
#[LegacyName('ConfigboxControllerC')]
class CController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'c';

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

	/**
	 * @param string $task The link's code
	 */
	public function execute($task) {

		$code = strtolower((string) $task);
		$allowed = ConfigboxRateLimitHelper::hit('configuration_link_open');
		$link = $allowed['allowed'] ? ConfigboxConfigurationLinks::getShortLink($code) : null;

		if (!$allowed['allowed']) {
			throw new Exception(KText::_('CONFIGURATION_LINK_TOO_MANY', 'Too many links in a short time. Please try again in a few minutes.'), 429);
		}

		if (!$link) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('CONFIGURATION_LINK_UNKNOWN_TITLE', 'This link does not work').'. '.KText::_('CONFIGURATION_LINK_UNKNOWN', 'Please check that you have the whole link.'), 'warning');
			$this->setRedirect(KenedoPlatform::p()->getUrlBase());
			return;
		}

		ConfigboxConfigurationLinks::countOpening($code);

		// Signed-in customers only: the sign-in leads back here, as it would lose what stands after a #
		if (ConfigboxPermissionHelper::canUseConfigurator() == false) {
			$this->setRedirect(ConfigboxLoginHelper::getLoginUrl(ConfigboxConfigurationLinks::getShortUrl($code)));
			return;
		}

		$this->setRedirect(ConfigboxConfigurationLinks::getPageUrl((int) $link->product_id, ConfigboxConfigurationLinks::FORMAT_SHORT.$code));
	}

}
