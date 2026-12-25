<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Step 3: how much is missing, and the button that creates it. The entries themselves: part 'entrylist'.
 *
 * @var $this ConfigboxViewAdmingooglesetup
 */
$heads = array(
	'ga4' => array('Google Analytics 4', $this->hasTargets ? sprintf(KText::_('GOOGLE_SETUP_IN_PROPERTY', 'Property: %s'), $this->connection->property_name) : ''),
	'gtm' => array('Google Tag Manager', $this->hasTargets ? sprintf(KText::_('GOOGLE_SETUP_IN_CONTAINER', 'Container: %1$s, in the workspace %2$s'), $this->connection->container_name, ConfigboxGoogleSetup::WORKSPACE_NAME) : ''),
);
?>
<h2 class="h5"><?php echo hsc(KText::_('GOOGLE_SETUP_STEP_ENTRIES', 'Create what is missing'));?></h2>
<p><?php echo hsc(KText::_('GOOGLE_SETUP_NOTHING_CHANGED', 'Nothing that exists is changed or deleted.'));?></p>
<?php if (!$this->hasTargets) { return; } ?>
<ul class="cb-google-systems">
	<?php foreach ($heads as $system => $head) { ?>
		<li data-google-system="<?php echo hsc($system);?>">
			<span><strong><?php echo hsc($head[0]);?></strong><span class="cb-tracking-second"><?php echo hsc($head[1]);?></span></span>
			<span class="badge cb-google-system-state"></span>
		</li>
	<?php } ?>
</ul>
<?php $this->renderView('entrylist');?>
<div class="cb-google-progress" hidden="hidden">
	<div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="progress-bar"></div></div>
	<p class="mt-2 cb-google-progress-text" aria-live="polite"></p>
</div>
<div class="alert alert-danger cb-google-entry-error" role="alert" hidden="hidden"><strong></strong> <span></span></div>
<p class="text-body-secondary cb-google-checking"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span><?php echo hsc(KText::_('GOOGLE_SETUP_LOADING', 'Asking Google…'));?></p>
<p class="fw-semibold cb-google-complete" hidden="hidden"><?php echo hsc(KText::_('GOOGLE_SETUP_COMPLETE', 'Everything is there.'));?></p>
<div class="cb-google-entry-buttons" hidden="hidden">
	<button type="button" class="btn btn-primary trigger-google-create" hidden="hidden"></button>
	<button type="button" class="btn btn-outline-secondary trigger-google-check"><?php echo hsc(KText::_('GOOGLE_SETUP_CHECK_AGAIN', 'Check again'));?></button>
</div>
