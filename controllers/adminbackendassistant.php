<?php
defined('CB_VALID_ENTRY') or die();

/**
 * AI Assistant › Backend assistant: is everything ready, how to connect one's own Claude app, how to work with it. The two
 * other pages (adminbuilderassistant, adminshopassistant) are this controller with another page.
 *
 * Not a screen of the add-on in ConfigboxLicense::CONTROLLERS on purpose: the page itself says that the add-on is missing.
 *
 * @see ConfigboxAssistantPages
 */
class ConfigboxControllerAdminbackendassistant extends KenedoController {

	/** @var string One of ConfigboxAssistantPages::PAGES */
	protected $page = ConfigboxAssistantPages::BACKEND;

	protected function getDefaultModel() {
		return NULL;
	}

	/** @return ConfigboxViewAdminassistantpage */
	protected function getDefaultView() {
		$view = KenedoView::getView('ConfigboxViewAdminassistantpage');
		$view->setPage($this->page);
		return $view;
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

}
