<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The list of keys. Tabs, introduction and a key just made stand under its title (ApiTokensView::prepareTemplateVarsList()).
 *
 * @var $this \Rovexo\CbxCore\Api\Views\Admin\MyKeysView
 */
require(KPATH_LISTING_TMPL);

if ($this->showsApps()) {
	$this->renderView('apps');
}
if ($this->mayMakePersonalKey()) {
	$this->renderPartOf('adminapitokens', 'usage');
}
