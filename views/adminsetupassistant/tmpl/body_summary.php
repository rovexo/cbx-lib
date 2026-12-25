<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The end screen ("Ready to sell"). Three states, each a part of its own:
 *  - summary_ready: "{store} is ready to sell", the counts, two lists side by side (Needed for selling, Can wait)
 *    and the first product (summary_product);
 *  - summary_almost: "Almost there – 1 thing before you can sell", why, the required steps still open, and the first
 *    product (summary_product) too;
 *  - summary_upgrade: an upgrader who came for what is new - "{store} is up to date with CBX x", the new steps only,
 *    the rest behind "Show everything".
 * Each step row is the part summary_row ($this->listStep, $this->listShowsButton).
 *
 * Hooks: .cb-sa-completion[data-ready][data-kind], .cb-sa-completion-list[data-list], li[data-step-key],
 * .cb-sa-add-sample.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$progress = $this->progress;

if (!$progress['readyToSell']) {
	$kind = 'almost';
}
elseif ($this->upgradeSteps) {
	$kind = 'upgrade';
}
else {
	$kind = 'ready';
}
?>
<div class="cb-sa-completion" data-ready="<?php echo $progress['readyToSell'] ? '1' : '0';?>" data-kind="<?php echo hsc($kind);?>">
	<?php $this->renderView('summary_'.$kind);?>
</div>
