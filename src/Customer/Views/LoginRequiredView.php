<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxLoginHelper;
use ConfigboxPermissionHelper;
use Rovexo\CbxCore\Customer\Views\LoginRequiredView as ConfigboxViewLoginrequired;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * What a guest sees where the configurator would be, on a store that configures for signed-in
 * customers only (setting `configurator_requires_login`): a note and the platform's sign-in link.
 *
 * Rendered in three places, by design the same markup in each: the storefront's
 * ConfigboxViewM2configurator on a Magento product page, the Magento fragment task
 * getConfiguratorHtml (the server-side guarantee behind that), and the configurator page task
 * `display` on the full-page platforms. A theme that wants its own wording overrides the
 * template the usual way (templates/loginrequired/default.php in the customization folder).
 *
 * The sign-in link comes from KenedoPlatform::getPlatformLoginLink(); a platform that has none
 * (the standalone one) gets the note alone.
 *
 * @see ConfigboxPermissionHelper::canUseConfigurator()
 */
#[LegacyName('ConfigboxViewLoginrequired')]
class LoginRequiredView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'loginrequired';

	/** @var string The platform's sign-in URL, '' when the platform offers none */
	public $loginUrl = '';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		$this->loginUrl = ConfigboxLoginHelper::getLoginUrl(isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '');

	}

}
