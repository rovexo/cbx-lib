<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Your business, under the website: "Found on your site" while it is this site's own address (proposed from it when
 * the field was empty - ConfigboxSetupStepBusiness::prepareFields()).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
if (empty($this->stepData['websiteFound'])) {
	return;
}
?>
<p class="cb-sa-field-found" data-cb-sa-found="shopwebsite"><span class="fa fa-check" aria-hidden="true"></span> <?php echo KText::_('SETUP_BUSINESS_WEBSITE_FOUND', 'Found on your site');?></p>
