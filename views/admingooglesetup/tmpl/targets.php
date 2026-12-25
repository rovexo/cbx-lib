<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Step 2: property and container. configbox/googleSetup fills the lists from Google.
 *
 * @var $this ConfigboxViewAdmingooglesetup
 */
?>
<h2 class="h5"><?php echo hsc(KText::_('GOOGLE_SETUP_STEP_TARGETS', 'Choose where the events go'));?></h2>
<?php if (!$this->isConnected) { ?>
	<p class="text-body-secondary"><?php echo hsc(KText::_('GOOGLE_SETUP_TARGETS_LATER', 'An Analytics property and a Tag Manager container'));?></p>
<?php return; } ?>
<p class="text-body-secondary cb-google-targets-loading"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span><?php echo hsc(KText::_('GOOGLE_SETUP_LOADING', 'Asking Google…'));?></p>
<form class="cb-google-targets-form" hidden="hidden">
	<div class="cb-google-targets">
		<div>
			<label class="form-label" for="cb-google-property"><?php echo hsc(KText::_('GOOGLE_SETUP_PROPERTY', 'Analytics property'));?></label>
			<select class="form-select" id="cb-google-property" name="property" data-current="<?php echo hsc((string) $this->connection->property);?>"><option value=""><?php echo hsc(KText::_('GOOGLE_SETUP_PLEASE_CHOOSE', 'Please choose'));?></option></select>
		</div>
		<div>
			<label class="form-label" for="cb-google-container"><?php echo hsc(KText::_('GOOGLE_SETUP_CONTAINER', 'Tag Manager container'));?></label>
			<select class="form-select" id="cb-google-container" name="container" data-current="<?php echo hsc((string) $this->connection->container);?>"><option value=""><?php echo hsc(KText::_('GOOGLE_SETUP_PLEASE_CHOOSE', 'Please choose'));?></option></select>
		</div>
	</div>
	<p class="mt-3 mb-1"><?php echo hsc(KText::_('GOOGLE_SETUP_TARGETS_WEBSITE', 'If your website loads Tag Manager already, choose the container it loads.'));?></p>
	<p class="small text-body-secondary"><?php echo hsc(KText::_('GOOGLE_SETUP_TARGETS_NOTE', 'The store sends its events there from now on: the measurement ID and the container ID in the settings follow this choice.'));?></p>
	<button type="submit" class="btn <?php echo $this->hasTargets ? 'btn-outline-secondary' : 'btn-primary';?>"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden="hidden"></span><?php echo hsc(KText::_('GOOGLE_SETUP_USE_THESE', 'Use these'));?></button>
</form>
