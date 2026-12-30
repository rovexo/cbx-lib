<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The list of people with its picker: the shared one of the settings (properties/tmpl/accountlist.php).
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
$accountListIds = $this->handler['inherited'] ? array() : array_column($this->handler['people'], 'id');
$accountListInput = 'people[]';
$accountListLabel = KText::_('PERMISSIONS_WHO_DECIDES', 'People who decide');
$accountListEmpty = ($this->handler['key'] === ConfigboxApprovalRecipients::DEFAULT_ROW) ? KText::_('PERMISSIONS_NOBODY_TOLD', 'Nobody is told') : KText::_('PERMISSIONS_HANDLER_EMPTY', 'Nobody is named here. The people of the first row, "Every kind that names nobody", are told.');
$accountListDomId = 'cb-handler-people';
include $this->getAccountListTemplate();
