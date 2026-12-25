<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyLegaltextversions
 *
 * The version history of the text named by 'textKey', for the record on the form (a store) - nothing for a record that
 * is not stored yet.
 */
$recordId = isset($this->data->id) ? (int) $this->data->id : 0;

if ($recordId === 0 || $this->isVisible() == false) {
	return;
}

KenedoView::getView('ConfigboxViewAdminlegaltextversions')
	->setText($recordId, (string) $this->getPropertyDefinition('textKey', ''))
	->display();
