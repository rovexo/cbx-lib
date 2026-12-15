<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2customer
 *
 * "Account security": password, authenticator app, backup codes, passkeys and the prompt after
 * sign-in. The same content as the partner area's tab and the page of its own (view accountsecurity).
 */
$securityView = KenedoView::getView('ConfigboxViewAccountsecurity');
$securityView->embedded = true;
$securityView->prepareTemplateVars();
$securityView->renderView('content');
