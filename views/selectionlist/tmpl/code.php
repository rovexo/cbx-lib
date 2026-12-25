<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSelectionlist */

// The configuration code of a line under its product title - cart, quote page and order page alike
// (ConfigboxSelectionList::renderCode()).
?>
<p class="cb-hint cb-configuration-code"><?php echo hsc(KText::_('COMMERCE2_PDF_CONFIGURATION_CODE', 'Configuration code'));?>: <span class="cb-configuration-code-value"><?php echo hsc($this->configurationCode);?></span></p>
