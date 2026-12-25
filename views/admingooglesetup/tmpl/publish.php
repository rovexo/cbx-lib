<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Step 4: a click of its own, because it changes the website.
 *
 * @var $this ConfigboxViewAdmingooglesetup
 */
?>
<h2 class="h5"><?php echo hsc(KText::_('GOOGLE_SETUP_STEP_PUBLISH', 'Publish the container'));?></h2>
<p><?php echo hsc(KText::_('GOOGLE_SETUP_PUBLISH_TEXT', 'Your website changes only when you publish. Look at the workspace in Tag Manager first, then publish it here or there.'));?></p>
<?php if (!$this->hasTargets) { return; } ?>
<div class="d-flex flex-wrap gap-2">
	<button type="button" class="btn btn-outline-primary trigger-google-publish" disabled="disabled"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden="hidden"></span><?php echo hsc(KText::_('GOOGLE_SETUP_PUBLISH', 'Publish the workspace'));?></button>
	<a class="btn btn-outline-secondary cb-google-open" href="<?php echo hsc($this->urlTagManager);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('GOOGLE_SETUP_OPEN_GTM', 'Open in Tag Manager'));?></a>
</div>
