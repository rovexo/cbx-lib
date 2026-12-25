<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * The dialogs of the store's texts: one <template id="cb-legal-dialog-KEY"> per text of $this->legalLinks that CBX holds
 * (its 'html'), rendered by part 'legaldialog' ($this->legalDialog). A link with data-cb-legal-dialog="KEY" opens it
 * (configbox/legalpages::initDialogLinks, a Bootstrap modal); without the script the link opens the text's page.
 */
foreach ($this->legalLinks as $key => $item) {
	if ($item['html'] === '') {
		continue;
	}
	$this->legalDialog = $item + array('key' => $key);
	$this->renderView('legaldialog');
}
