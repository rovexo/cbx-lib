<?php
defined('CB_VALID_ENTRY') or die();
/** @var KenedoPropertyAssistantapps $this */

if ($this->isVisible() == false) {
	return;
}

KenedoView::getView('ConfigboxViewAdminassistantapp')->prepareList()->renderView('list');
