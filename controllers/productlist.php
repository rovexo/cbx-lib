<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerProductlist extends KenedoController {

	/**
	 * Returns the model to be used for standard tasks
	 *
	 * @return ConfigboxModelProductlist
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductlist');
	}

	/**
	 * Returns the KenedoView subclass for displaying arbitrary content
	 *
	 * @return ConfigboxViewProductlist
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewProductlist');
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
	 * Outputs the product list view
	 */
	function display() {

		$this->getDefaultView()->setListId(KRequest::getInt('list_id'))->display();

		// The product finder floats above the page, like the configurator's advisor and for the same
		// reason - it is independent of the list layout. Rendered here, on the full-page path, and
		// gated on its OWN switch: a store can run the configuring assistant without this one.
		if (ConfigboxChatAdvisorHelper::isConfigured('productlist')) {
			KenedoView::getView('ConfigboxViewChatadvisor')->setSurface('productlist')->renderView();
		}

	}

	function getUrlSegments(&$queryParameters) {

		// Get the right language (either from query string or from current platform language)
		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();

		$listId = (!empty($queryParameters['list_id'])) ? intval($queryParameters['list_id']) : 0;

		$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=productlist&list_id='.$listId, $langTag);

		if ($id) {
			unset($queryParameters['view'], $queryParameters['list_id']);
			$queryParameters['Itemid'] = $id;
			return array();
		}

		// A link that names NO list - list_id=0, which is what the core's own "go to the product list page"
		// links carry when they have no particular list in mind - has no menu item to match, because the
		// Product List menu item type requires one specific list. Left alone it builds
		// /component/configbox/productlist?list_id=0, and the view answers that with 410: it has no list to
		// show. The store's product list page is the page that link meant, so send it there.
		//
		// A link that DOES name a list keeps the component URL when that list has no menu item: it renders
		// the list it asked for, whereas another list's menu item would quietly answer with different
		// products. An ugly URL for the right page beats a pretty one for the wrong page.
		if ($listId === 0) {

			$id = KenedoRouterHelper::getAnyProductListMenuItemId($langTag);

			if ($id) {
				unset($queryParameters['view'], $queryParameters['list_id']);
				$queryParameters['Itemid'] = $id;
				return array();
			}

		}

		unset($queryParameters['view'], $queryParameters['Itemid']);
		return array('productlist');

	}

}