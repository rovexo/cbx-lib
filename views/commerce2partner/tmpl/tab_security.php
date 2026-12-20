<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The Account tab: the content of the view accountsecurity, inside this area's frame.
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
// The same content as the page of its own (view accountsecurity), inside this area's frame.
$securityView = KenedoView::getView('ConfigboxViewAccountsecurity');
$securityView->embedded = true;
$securityView->prepareTemplateVars();
$securityView->renderView('content');
