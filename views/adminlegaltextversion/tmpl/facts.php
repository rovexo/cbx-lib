<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewAdminlegaltextversion
 *
 * Language, date, who, version number of the version shown.
 */
?>
<div class="cb-doc-boxes mb-3 cb-legal-version-facts">
	<?php foreach ($this->facts as $label => $value) { ?>
		<div>
			<div class="text-body-secondary"><?php echo hsc($label);?></div>
			<div><?php echo hsc($value);?></div>
		</div>
	<?php } ?>
</div>
