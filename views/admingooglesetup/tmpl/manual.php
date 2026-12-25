<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The same entries, created by hand.
 *
 * @var $this ConfigboxViewAdmingooglesetup
 */
$dimensions = array_filter($this->definitions, function($definition) { return $definition['kind'] === 'dimension'; });
$keyEvents = array_filter($this->definitions, function($definition) { return $definition['kind'] === 'key_event'; });
$copy = implode("\n", array_map(function($definition) { return $definition['title']."\t".$definition['parameter']."\t".ucfirst(strtolower($definition['scope'])); }, $dimensions));
?>
<ol class="cb-google-manual">
	<li>
		<strong><?php echo hsc(KText::_('GOOGLE_SETUP_MANUAL_1', 'In Analytics, open Admin, then Custom definitions.'));?></strong><br />
		<?php echo hsc(KText::_('GOOGLE_SETUP_MANUAL_1_TEXT', 'Create a dimension for each line. Copy the parameter exactly.'));?>
		<div class="table-responsive">
			<table class="table table-sm cb-google-manual-table"><tbody>
				<?php foreach ($dimensions as $definition) { ?>
					<tr><td><?php echo hsc($definition['title']);?></td><td><code><?php echo hsc($definition['parameter']);?></code></td><td><?php echo hsc($this->getKindLabel($definition));?></td></tr>
				<?php } ?>
			</tbody></table>
		</div>
	</li>
	<li>
		<strong><?php echo hsc(KText::_('GOOGLE_SETUP_MANUAL_2', 'Under Key events, add these.'));?></strong><br />
		<code><?php echo hsc(implode(', ', array_column($keyEvents, 'parameter')));?></code>. <?php echo hsc(KText::_('GOOGLE_SETUP_MANUAL_2_TEXT', 'Purchases count already.'));?>
	</li>
	<li>
		<strong><?php echo hsc(KText::_('GOOGLE_SETUP_MANUAL_3', 'In Tag Manager, import the prepared container file.'));?></strong><br />
		<?php echo hsc(KText::_('GOOGLE_SETUP_MANUAL_3_TEXT', 'Choose a new workspace and Merge, so nothing of yours is replaced. If you have a Google tag already, delete the imported one.'));?>
	</li>
	<li>
		<strong><?php echo hsc(KText::_('GOOGLE_SETUP_MANUAL_4', 'Check it in the preview, then publish.'));?></strong><br />
		<?php echo hsc(sprintf(KText::_('GOOGLE_SETUP_MANUAL_4_TEXT', 'Open a product in your store: %s must appear.'), 'view_item'));?>
	</li>
</ol>
<?php if (ConfigboxTracking::getMeasurementId() === '') { ?>
	<p class="alert alert-warning"><?php echo hsc(KText::_('GOOGLE_SETUP_NO_MEASUREMENT_ID', 'Enter your measurement ID in the settings first: the container file needs it.'));?> <a class="alert-link" href="<?php echo hsc($this->urlSettings);?>"><?php echo hsc(KText::_('TRACKING_BUTTON_SETTINGS', 'Settings'));?></a></p>
<?php } ?>
<div class="d-flex flex-wrap gap-2">
	<button type="button" class="btn btn-outline-primary trigger-google-copy" data-copy="<?php echo hsc($copy);?>" data-done="<?php echo hsc(KText::_('GOOGLE_SETUP_COPIED', 'Copied'));?>"><?php echo hsc(KText::_('GOOGLE_SETUP_COPY_DIMENSIONS', 'Copy the list of dimensions'));?></button>
	<a class="btn btn-outline-primary cb-google-download" href="<?php echo hsc($this->urlContainer);?>"><?php echo hsc(KText::_('GOOGLE_SETUP_DOWNLOAD', 'Download the container file'));?></a>
	<a class="btn btn-outline-secondary" href="<?php echo hsc($this->urlGuide);?>"><?php echo hsc(KText::_('GOOGLE_SETUP_READ_GUIDE', 'Read the full guide'));?></a>
</div>
