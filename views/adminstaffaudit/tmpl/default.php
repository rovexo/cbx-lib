<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Staff activity: the list. Part 'notice' (recording switched off) is put inside the list's card under its title
 * (KenedoView::$contentAfterTitle, see ConfigboxViewAdminstaffaudit::prepareTemplateVars()).
 *
 * @var $this ConfigboxViewAdminstaffaudit
 */
require(KPATH_LISTING_TMPL);
