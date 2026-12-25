<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Back · Set up later · Save and continue. While saving, Back and Set up later are disabled and the main button says
 * "Saving…" at its own width; then "Saved" stands beside it and the next step comes in (configbox/setupAssistant).
 * Somebody who may only look gets Back and Next step.
 *
 * Step keys read here besides the type: required, skipLabel, nextLabel, laterLabel (a required step's link to the next
 * step, nothing stored; laterLabelRefused is its label after a refused save, swapped in by setupAssistant.js), continueOnly (only "Set up later", as the main button). Hooks: .cb-sa-next, .cb-sa-skip,
 * .cb-sa-later-link.
 *
 * The main button's data-action is the controller task that stores the step.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$step = $this->step;
$type = $step['type'];
// Every step the shop works without can be set up later; the required ones cannot - except one that names a way on
// (laterLabel: the licence while its server does not answer), a plain link to the next step: nothing is stored, the step
// stays open and keeps the store from selling.
$canLater = (!$step['required'] && !in_array($type, array('features', 'summary', 'info'), true));
$laterLink = ($step['required'] && !empty($step['laterLabel']) && $this->urlNext !== '') ? (string) $step['laterLabel'] : '';
// A step with nothing to save here (the AI helper without the AI add-on): its one button goes on, as "Set up later"
$continueOnly = ($canLater && !empty($step['continueOnly']));

switch ($type) {
	case 'features':   $action = 'storeFeatures'; break;
	case 'fields':     $action = 'storeStep'; break;
	case 'custom':     $action = 'storeStep'; break;
	case 'compliance': $action = 'storeCompliance'; break;
	case 'summary':    $action = 'finish'; break;
	default:           $action = 'confirmStep';
}

$saves = in_array($type, array('features', 'fields', 'compliance', 'custom'), true);
$nextLabel = ($step['nextLabel'] !== '') ? $step['nextLabel'] : ($saves ? KText::_('SETUP_ASSISTANT_SAVE_CONTINUE', 'Save and continue') : KText::_('SETUP_ASSISTANT_CONTINUE', 'Continue'));
// The end: finishing marks the setup as gone through (finishedAt) and goes to the dashboard.
if ($type === 'summary' && $step['nextLabel'] === '') {
	$nextLabel = KText::_('SETUP_ASSISTANT_FINISH', 'Go to the dashboard');
}
// The end while the store cannot sell yet: the dashboard stays possible, but the way on is the first open required step.
$fixStep = ($type === 'summary' && $this->firstMissingStep) ? $this->firstMissingStep : null;
?>
<footer class="cb-sa-nav card-footer">
	<?php if ($this->urlBack !== '') { ?>
		<a class="btn btn-outline-secondary cb-sa-back" href="<?php echo hsc($this->urlBack);?>"><span class="fa fa-arrow-left" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_BACK', 'Back');?></a>
	<?php } ?>
	<span class="cb-sa-nav-spacer"></span>
	<?php if ($this->mayAct) { ?>
		<?php if ($laterLink !== '') { ?>
			<a class="btn btn-outline-secondary cb-sa-later-link" href="<?php echo hsc($this->urlNext);?>"<?php echo !empty($step['laterLabelRefused']) ? ' data-label-refused="'.hsc($step['laterLabelRefused']).'"' : '';?>><?php echo hsc($laterLink);?></a>
		<?php } ?>
		<?php if ($canLater) { ?>
			<button type="button" class="btn <?php echo $continueOnly ? 'btn-primary' : 'btn-outline-secondary';?> cb-sa-skip">
				<span class="cb-sa-idle"><?php echo ($step['skipLabel'] !== '') ? hsc($step['skipLabel']) : KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later');?></span>
				<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHECK_WORKING', 'Working…');?></span>
			</button>
		<?php } ?>
		<?php if (!$continueOnly) { ?>
			<span class="cb-sa-saved" role="status" hidden><span class="fa fa-check" aria-hidden="true"></span> <?php echo KText::_('SETUP_SAVED', 'Saved');?></span>
			<button type="button" class="btn <?php echo $fixStep ? 'btn-outline-secondary' : 'btn-primary';?> cb-sa-next" data-action="<?php echo hsc($action);?>">
				<span class="cb-sa-idle"><?php echo hsc($nextLabel);?><?php if (!$fixStep) { ?> <span class="fa fa-arrow-right" aria-hidden="true"></span><?php } ?></span>
				<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo ($type === 'summary') ? KText::_('SETUP_CHECK_WORKING', 'Working…') : KText::_('SETUP_ASSISTANT_SAVING', 'Saving…');?></span>
			</button>
		<?php } ?>
		<?php if ($fixStep) { ?>
			<a class="btn btn-primary cb-sa-fix-first" href="<?php echo hsc($fixStep['url']);?>"><?php echo hsc(sprintf(KText::_('SETUP_SET_UP_STEP', 'Set up %s'), ConfigboxSetupAssistant::inSentence($fixStep['title'])));?> <span class="fa fa-arrow-right" aria-hidden="true"></span></a>
		<?php } ?>
	<?php } else { ?>
		<?php if ($this->urlNext !== '') { ?>
			<a class="btn btn-primary cb-sa-next-readonly" href="<?php echo hsc($this->urlNext);?>"><?php echo KText::_('SETUP_NEXT_STEP', 'Next step');?> <span class="fa fa-arrow-right" aria-hidden="true"></span></a>
		<?php } ?>
	<?php } ?>
</footer>
