<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyPrivacyactions
 *
 * The data protection card for the record on the form - nothing for a record that is not stored yet.
 */
$recordId = isset($this->data->id) ? (int) $this->data->id : 0;

if ($recordId === 0 || $this->isVisible() == false) {
	return;
}

KenedoView::getView('ConfigboxViewAdminprivacycard')
	->setSubjectBy((string) $this->getPropertyDefinition('subjectParam', 'party_id'), $recordId)
	->display();
