<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewGeneratedvisualization */
?>
<div class="cb-visualization-status" role="status" aria-live="polite">
	<span class="cb-visualization-busy" hidden><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('VISUALIZATION_BUSY', 'Updating the image…'));?></span>
	<span class="cb-visualization-note" hidden><?php echo hsc(KText::_('VISUALIZATION_NOT_AVAILABLE', 'The image does not show your selections at the moment.'));?></span>
</div>
