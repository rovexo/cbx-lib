<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The "Data protection" card (download all data, anonymise on a deletion request) - its own view, so the Commerce
 * customer screen shows the same one. Override the card's parts in templates/adminprivacycard/.
 *
 * @var ConfigboxViewAdmincustomer $this
 */
if (empty($this->record->id)) {
	return;
}
KenedoView::getView('ConfigboxViewAdminprivacycard')->setSubjectBy('customer_id', (int) $this->record->id)->display();
