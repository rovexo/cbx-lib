<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One kept version of a legal text, read-only (ConfigboxViewAdminlegaltextversion) - linked from the version history in
 * Store information and from the "Terms accepted" box of an order. Param: id (#__cbx_legal_text_version).
 */
class ConfigboxControllerAdminlegaltextversion extends KenedoController {

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminlegaltextversion');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

}
