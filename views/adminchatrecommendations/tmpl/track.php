<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * Where it stands on its way, as steps.
 */
?>
<ol class="cbr-track" aria-label="<?php echo hsc(KText::_('RECOMMENDATION_PROGRESS', 'Progress'));?>">
	<?php foreach ($this->getSteps($this->detail) as $step) { ?>
		<li class="cbr-step cbr-step--<?php echo hsc($step['state']);?><?php echo !empty($step['current']) || $step['state'] === 'now' ? ' cbr-step--current' : '';?>"<?php echo !empty($step['current']) || $step['state'] === 'now' ? ' aria-current="step"' : '';?>>
			<span class="cbr-step-mark" aria-hidden="true"><?php if ($step['state'] === 'done') { ?><span class="fa fa-check"></span><?php } ?></span>
			<span class="cbr-step-text"><span class="cbr-step-label"><?php echo hsc($step['label']);?></span><span class="cbr-step-hint"><?php echo hsc($step['hint']);?></span></span>
		</li>
	<?php } ?>
</ol>
