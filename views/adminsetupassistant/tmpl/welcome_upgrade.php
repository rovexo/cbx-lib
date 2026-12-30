<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The upgrade welcome: what is installed, how many things are new, Remind me later / Show me; then two lists side by
 * side - what is already set from the shop (each with what it has set, $this->fromShop; a New tag on the new ones,
 * $this->fromShopNew) and what is new or still open (the new steps, then the others still open, $this->stillOpen;
 * each with a New tag where it is new and one line, $this->newLines), with the steps set up later named under it.
 *
 * Hooks: .cb-sa-remind-later, .cb-sa-start, .cb-sa-upgrade-list > li[data-step-key].
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$newCount = count($this->newSteps);
// The heading's number: the new things still open - getUpgradeProgress(), the same source as the end screen's
$newOpen = count($this->upgradeProgress['newOpen']);
// The button names the same number (the required steps open again are in the list, but not new)
$showCount = $newOpen ?: $newCount;
if ($newOpen === 1) {
	$heading = sprintf(KText::_('SETUP_WELCOME_BACK_OPEN_ONE', 'Welcome back. 1 new thing is still open for %s.'), $this->storeName);
}
elseif ($newOpen > 1) {
	$heading = sprintf(KText::_('SETUP_WELCOME_BACK_OPEN', 'Welcome back. %1$d new things are still open for %2$s.'), $newOpen, $this->storeName);
}
else {
	// Nothing new open, but a required step is open again
	$heading = ($newCount === 1) ? sprintf(KText::_('SETUP_WELCOME_BACK_ONE_OPEN', 'Welcome back. 1 thing is open for %s.'), $this->storeName) : sprintf(KText::_('SETUP_WELCOME_BACK_MANY_OPEN', 'Welcome back. %1$d things are open for %2$s.'), $newCount, $this->storeName);
}
?>
<section class="card cb-sa-upgrade" aria-labelledby="cb-sa-hero-title">
	<div class="card-body">
		<p class="cb-sa-hero-installed"><span class="fa fa-magic" aria-hidden="true"></span> <?php echo hsc(sprintf(KText::_('SETUP_WELCOME_INSTALLED', 'CBX %s is installed'), $this->cbxVersion));?></p>
		<h1 class="cb-sa-upgrade-heading" id="cb-sa-hero-title" data-new-open="<?php echo $newOpen;?>"><?php echo hsc($heading);?></h1>
		<p class="cb-sa-upgrade-lead"><?php echo hsc(sprintf(KText::_('SETUP_WELCOME_BACK_LEAD', 'We looked at your shop first. What it already has stays as it is – we only ask about what is new or still open. About %d minutes.'), $this->minutes));?></p>
		<div class="cb-sa-hero-actions">
			<?php if ($this->mayAct) { ?>
				<button type="button" class="btn btn-outline-secondary cb-sa-remind-later"><?php echo KText::_('SETUP_WELCOME_REMIND', 'Remind me later');?></button>
			<?php } ?>
			<a class="btn btn-primary cb-sa-start" href="<?php echo hsc($this->newSteps ? $this->steps[$this->newSteps[0]]['url'] : $this->firstOpenUrl);?>"><?php echo hsc(($showCount === 1) ? KText::_('SETUP_WELCOME_SHOW_NEW_ONE', 'Show me what is new') : sprintf(KText::_('SETUP_WELCOME_SHOW_NEW', 'Show me the %d new things'), $showCount));?> <span class="fa fa-arrow-right" aria-hidden="true"></span></a>
		</div>

		<div class="cb-sa-upgrade-columns">
			<section aria-labelledby="cb-sa-upgrade-set">
				<h2 class="cb-sa-upgrade-head" id="cb-sa-upgrade-set"><?php echo KText::_('SETUP_WELCOME_ALREADY', 'Already set from your shop');?> <span class="badge text-bg-success"><?php echo count($this->fromShop);?></span></h2>
				<ul class="cb-sa-upgrade-list">
					<?php foreach ($this->fromShop as $key => $summary) { ?>
						<li data-step-key="<?php echo hsc($key);?>">
							<span class="cb-sa-steps-mark cb-sa-steps-mark--done" aria-hidden="true"><span class="fa fa-check"></span></span>
							<span class="cb-sa-upgrade-text">
								<span class="cb-sa-upgrade-title"><?php echo hsc($this->steps[$key]['title']);?>
									<?php if (in_array($key, $this->fromShopNew, true)) { ?><span class="badge cb-sa-badge cb-sa-badge--new"><?php echo KText::_('SETUP_STATE_NEW', 'New');?></span><?php } ?>
								</span>
								<?php if ($summary !== '') { ?><span class="cb-sa-upgrade-summary"><?php echo hsc($summary);?></span><?php } ?>
							</span>
						</li>
					<?php } ?>
				</ul>
			</section>
			<section aria-labelledby="cb-sa-upgrade-new">
				<h2 class="cb-sa-upgrade-head" id="cb-sa-upgrade-new"><?php echo KText::_('SETUP_WELCOME_NEW_OPEN', 'New or still open');?> <span class="badge text-bg-primary"><?php echo $newCount + count($this->stillOpen);?></span></h2>
				<ul class="cb-sa-upgrade-list">
					<?php foreach (array_merge($this->newSteps, $this->stillOpen) as $key) { $listStep = $this->steps[$key]; $isNew = !empty($listStep['state']['isNew']); $hasMissing = !$isNew && $listStep['state']['items']; ?>
						<li data-step-key="<?php echo hsc($key);?>">
							<span class="cb-sa-steps-mark<?php echo $hasMissing ? ' cb-sa-steps-mark--todo' : '';?>" aria-hidden="true"><?php if ($hasMissing) { ?><span class="fa fa-exclamation"></span><?php } ?></span>
							<span class="cb-sa-upgrade-text">
								<span class="cb-sa-upgrade-title"><a href="<?php echo hsc($listStep['url']);?>"><?php echo hsc($listStep['title']);?></a>
									<?php if ($isNew) { ?><span class="badge cb-sa-badge cb-sa-badge--new"><?php echo KText::_('SETUP_STATE_NEW', 'New');?></span><?php } elseif (!empty($listStep['required'])) { ?><span class="badge rounded-pill cb-sa-pill-required"><?php echo KText::_('SETUP_STATE_REQUIRED', 'Required');?></span><?php } ?>
								</span>
								<?php if ($this->newLines[$key] !== '') { ?><span class="cb-sa-upgrade-summary"><?php echo hsc($this->newLines[$key]);?></span><?php } ?>
							</span>
						</li>
					<?php } ?>
				</ul>
				<?php if ($this->welcomeLater) { ?>
					<p class="cb-sa-upgrade-note"><?php echo hsc(sprintf((count($this->welcomeLater) === 1) ? KText::_('SETUP_WELCOME_LATER_ONE', '%s was set up later – it stays on the dashboard and is not asked again here.') : KText::_('SETUP_WELCOME_LATER_MANY', '%s were set up later – they stay on the dashboard and are not asked again here.'), implode(', ', $this->welcomeLater)));?></p>
				<?php } ?>
			</section>
		</div>
	</div>
</section>
