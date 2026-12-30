<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dashboard's top: how much waits for the user (the queue's own counts, so only what they may decide or fix), the
 * last 30 days' order value in a sentence ($this->summaryLine, Commerce on) and, only where the back-office assistant
 * is set up, its box (part `ask`). The CBX logo at the right is the part `logo`.
 *
 * Hooks: .cb-dash-hero, .cb-dash-hero-title[data-queue-count], .cb-dash-hero-summary.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
if ($this->queueCount === 0) {
	$headline = KText::_('DASHBOARD_HEADLINE_NONE', 'Nothing waits for you right now.');
}
elseif ($this->queueCount === 1) {
	$headline = KText::_('DASHBOARD_HEADLINE_ONE', '1 thing waits for you.');
}
elseif ($this->queueTodayCount > 0) {
	$headline = sprintf(KText::_('DASHBOARD_HEADLINE_TODAY', '%1$d things wait for you, %2$d of them today.'), $this->queueCount, $this->queueTodayCount);
}
else {
	$headline = sprintf(KText::_('DASHBOARD_HEADLINE_MANY', '%d things wait for you.'), $this->queueCount);
}
?>
<section class="cb-dash-hero<?php echo $this->assistantReady ? ' cb-dash-hero--ask' : '';?>">
	<div class="cb-dash-hero-head">
		<h2 class="cb-dash-hero-title" data-queue-count="<?php echo (int) $this->queueCount;?>"><?php echo hsc($headline);?></h2>
		<?php $this->renderView('logo');?>
	</div>
	<?php if ($this->summaryLine !== '') { ?>
		<p class="cb-dash-hero-summary"><?php echo hsc($this->summaryLine);?></p>
	<?php } ?>
	<?php if ($this->assistantReady) { $this->renderView('ask'); } ?>
</section>
