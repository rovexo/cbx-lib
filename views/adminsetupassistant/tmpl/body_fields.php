<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A step of Settings fields: a part of the step above them (part), the fields (part fields), closed sections under
 * them (sections, Your business: the copies address as a line that opens it, style link, and the address as a framed
 * part, style box - open while a field of it has a value), and the people for the step's roles (part role).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$step = $this->step;

// A step may show a part of its own above its fields (the legal step: the legal texts).
if ($step['part'] !== '') {
	$this->renderView($step['part']);
}

$this->partsDrawn = array();
$this->fieldProperties = $this->properties;
$this->renderView('fields');

foreach ($this->fieldSections as $sectionKey => $section) {
	$sectionId = 'cb-sa-section-'.$sectionKey;
	?>
	<div class="cb-sa-section cb-sa-section--<?php echo hsc($section['style']);?>" data-section="<?php echo hsc($sectionKey);?>">
		<button type="button" class="btn btn-link cb-disclosure cb-sa-section-toggle" aria-expanded="<?php echo $section['open'] ? 'true' : 'false';?>" aria-controls="<?php echo hsc($sectionId);?>">
			<span class="cb-sa-section-title"><?php echo hsc($section['title']);?></span>
			<?php if ($section['hint'] !== '') { ?><span class="cb-sa-section-hint">– <?php echo hsc($section['hint']);?></span><?php } ?>
		</button>
		<div class="cb-sa-section-body" id="<?php echo hsc($sectionId);?>"<?php echo $section['open'] ? '' : ' hidden';?>>
			<?php
			$this->fieldProperties = $section['properties'];
			$columnsBefore = $this->fieldColumns;
			$this->fieldColumns = $section['columns'];
			$this->renderView('fields');
			$this->fieldColumns = $columnsBefore;
			?>
		</div>
	</div>
	<?php
}

foreach ($this->roleViews as $roleView) {
	$this->roleView = $roleView;
	$this->renderView('role');
}

// The people picker the roles' "Change" opens, once for the step
if ($this->roleViews && $this->mayAct) {
	$this->renderView('role_picker');
}
