<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxGuestAccount;
use ConfigboxPasswordSetup;
use Rovexo\CbxCore\Customer\Views\Commerce2PasswordNoticeView as ConfigboxViewCommerce2Passwordnotice;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * ConfigboxViewCommerce2Passwordnotice - the way to a first password, for somebody whose account was made with their
 * order or quote request and who is signed in without one (ConfigboxGuestAccount::needsPassword()).
 *
 * Not routed on its own: the order page, the quote page, both areas and the account page place it with getNoticeHtml(). It is
 * there until a password was chosen, in whatever way.
 */
#[LegacyName('ConfigboxViewCommerce2Passwordnotice')]
class Commerce2PasswordNoticeView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2passwordnotice';

	public $component = 'com_configbox';
	public $controllerName = 'passwordsetup';

	/** @var string The page for choosing a password */
	public $urlChoose = '';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return string The notice, '' for everybody who needs none
	 */
	public static function getNoticeHtml() {
		if (ConfigboxGuestAccount::needsPassword() == false) {
			return '';
		}
		$view = KenedoView::getView('ConfigboxViewCommerce2Passwordnotice');
		$view->prepareTemplateVars();
		return $view->getViewOutput();
	}

	function prepareTemplateVars() {
		$this->urlChoose = KLink::getRoute(ConfigboxPasswordSetup::getPageLink(), false);
	}

}
