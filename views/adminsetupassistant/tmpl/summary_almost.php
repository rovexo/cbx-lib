<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The end screen while a required step is open: "Almost there – N things before you can sell", what each open
 * required step misses ($this->missingTexts - N is their count), and the required steps still open, each with "Set it up now".
 * Then the first product (summary_product), as on the ready screen: building products does not wait for being ready
 * to sell. See body_summary.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$open = array_filter($this->neededSteps, function ($step) { return $step['state']['state'] !== ConfigboxSetupAssistant::STEP_DONE; });
// The count is of what is named: one thing per open required step, each listed below
$left = count($this->missingTexts);
?>
<div class="cb-sa-completion-head">
	<span class="cb-sa-completion-mark is-almost" aria-hidden="true"><span class="fa fa-exclamation"></span></span>
	<div class="cb-sa-completion-text">
		<p class="cb-sa-completion-title"><?php echo hsc(($left === 1) ? KText::_('SETUP_ALMOST_ONE', 'Almost there – 1 thing before you can sell') : sprintf(KText::_('SETUP_ALMOST_MANY', 'Almost there – %d things before you can sell'), $left));?></p>
		<?php if ($this->missingTexts) { ?>
			<p class="cb-sa-completion-lead"><?php echo hsc(sprintf(KText::_('SETUP_ALMOST_MISSING', 'Still missing: %s.'), implode('; ', array_map(array('ConfigboxSetupAssistant', 'inSentence'), $this->missingTexts))));?></p>
		<?php } ?>
	</div>
</div>

<section class="cb-sa-completion-list" data-list="needed">
	<ul class="cb-sa-summary">
		<?php foreach ($open as $listStep) { $this->listStep = $listStep; $this->renderView('summary_row'); } ?>
	</ul>
</section>

<?php $this->renderView('summary_product');?>
