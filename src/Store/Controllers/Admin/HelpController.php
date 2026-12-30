<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxHelpHelper;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\Admin\HelpController as ConfigboxControllerAdminhelp;
use Rovexo\CbxCore\Store\Views\Admin\HelpView as ConfigboxViewAdminhelp;

#[LegacyName('ConfigboxControllerAdminhelp')]
class HelpController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminhelp';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAdminhelp
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminhelp');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Sends the help panel content for one admin screen. The admin shell's help drawer calls
	 * this on every AJAX screen change (see assets/javascript/help.js), sending the injected
	 * view's data-view-id as for_view. With `article` it sends that one guide article instead.
	 */
	function panel() {

		$this->isAuthorized() or $this->abortUnauthorized();

		// An in-screen help link asks for one article by path (see ConfigboxHelpHelper::getArticleLinkHtml);
		// the path is checked against the guide directory before anything is read.
		$articlePath = KRequest::getString('article', '');

		if ($articlePath) {
			echo ConfigboxHelpHelper::renderArticlePanel($articlePath);
			return;
		}

		echo ConfigboxHelpHelper::renderScreenPanel(KRequest::getKeyword('for_view'));

	}

	/**
	 * Sends the guide's search index. The help area's search box fetches it once on first
	 * focus and filters client-side (see assets/javascript/help.js).
	 */
	function searchIndex() {

		$this->isAuthorized() or $this->abortUnauthorized();

		ConfigboxApiResponse::ok(array('articles' => ConfigboxHelpHelper::getSearchIndex()))->send();

	}

}
