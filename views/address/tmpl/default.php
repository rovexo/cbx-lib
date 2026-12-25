<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAddress */
// The VIES check of the address's VAT ID, above the form (part vatidcheck)
$this->renderView('vatidcheck');
require(KPATH_DETAILS_TMPL);
