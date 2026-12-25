<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What is still missing on this step - live, from the step's class and the dashboard's checks. Shown once the step
 * was saved (the badge says "1 thing missing"); on a step not saved yet its fields say it.
 *
 * Every entry leads to what fixes it: a legal text to write opens in the editor dialog (item legalText, the dialog is
 * drawn by the shell), a field gets "Fill it in", anything else its screen in the side panel.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$state = $this->step['state'];
// A reminder that leads to this very step ("Continue in the setup assistant") says nothing here - the badge says it.
// Nor what the step shows in place of its own: the website groups and the accounts in no group (part groups), the
// sales partners who cannot order (part partners_fix), the legal texts not written yet (their table, part legaltexts).
$view = $this;
$items = array_values(array_filter($state['items'], function ($item) use ($view) {
	if (empty($item['field']) && (!empty($item['toThisStep']) || ($item['fixLink'] !== '' && strpos($item['fixLink'], 'controller=adminsetupassistant') !== false))) {
		return false;
	}
	if (($item['key'] === 'groups-backfill' && $view->unplaced) || ($item['fixTask'] === 'createPlatformGroups' && $view->groupsAvailable) || ($item['key'] === 'partner-order-pricing' && $view->partnerFixPlan)
		|| ($item['key'] === 'legal-texts' && $view->legalTexts)) {
		return false;
	}
	return true;
}));
$show = ($items && $state['state'] !== ConfigboxSetupAssistant::STEP_REVIEW);
?>
<div class="cb-sa-open"<?php echo $show ? '' : ' hidden';?>>
	<p class="cb-sa-open-lead"><span class="fa fa-exclamation-triangle" aria-hidden="true"></span><span class="cb-sa-open-lead-text"><?php echo KText::_('SETUP_STILL_MISSING', 'Still missing');?></span></p>
	<ul class="cb-sa-open-list">
		<?php foreach ($items as $item) {
			// The accounts in no group are listed in full under the step, where they can be placed.
			$isAccounts = ($item['key'] === 'groups-backfill' && $this->unplaced);
			// The sales partners: each opens its record in a dialog; one button fixes them all.
			$isPartners = ($item['key'] === 'partner-order-pricing' && $this->partnerFixPlan);
			// Settled on this page (the accounts below, the shop step's payment methods): no link away.
			$isInline = in_array($item['key'], $this->inlineItems, true);
			// The legal texts are written in the dialog over this step: "Write them" opens the first missing one.
			$isLegal = ($item['key'] === 'legal-texts' && $this->legalTexts && $this->mayAct);
			// Writing one legal text fixes it (the privacy step's "no privacy policy"): that text opens in the editor dialog.
			$legalText = (!empty($item['legalText']) && $this->mayAct) ? (string) $item['legalText'] : '';
			?>
			<li data-setup-check="<?php echo hsc($item['key']);?>">
				<strong><?php echo hsc($item['title']);?></strong>
				<?php if ($isAccounts) { ?>
					<span class="cb-sa-open-problem"><?php echo KText::_('SETUP_ASSIGN_SEE_BELOW', 'They are listed below – tick the ones you know and put them into a group.');?></span>
				<?php } elseif ($item['problem'] !== '') { ?>
					<span class="cb-sa-open-problem"><?php echo hsc($item['problem']);?></span>
				<?php } ?>
				<?php if ($isPartners) { ?>
					<ul class="cb-sa-partners">
						<?php foreach ($this->partnerFixPlan as $index => $entry) { $problemItem = isset($item['problemItems'][$index]) ? $item['problemItems'][$index] : array('text' => ''); ?>
							<li data-partner-id="<?php echo (int) $entry['id'];?>">
								<button type="button" class="btn btn-link cb-sa-partner-edit" data-partner-id="<?php echo (int) $entry['id'];?>"><?php echo hsc($entry['name']);?></button>
								<?php if ($problemItem['text'] !== '') { ?><span class="cb-sa-partner-why">- <?php echo hsc($problemItem['text']);?></span><?php } ?>
							</li>
						<?php } ?>
					</ul>
					<?php if ($this->mayAct && $this->hasFixablePartners()) { ?>
						<button type="button" class="btn btn-outline-primary btn-sm cb-sa-partner-fix">
							<span class="fa fa-wrench" aria-hidden="true"></span> <?php echo KText::_('SETUP_PARTNER_FIX_BUTTON', 'Let them order from the cart');?>
						</button>
					<?php } ?>
				<?php } elseif ($item['problemItems'] && !$isAccounts) { ?>
					<ul>
						<?php foreach ($item['problemItems'] as $problemItem) { ?>
							<li><?php echo ($problemItem['label'] !== '') ? '<strong>'.hsc($problemItem['label']).'</strong> – ' : '';?><?php echo hsc($problemItem['text']);?></li>
						<?php } ?>
					</ul>
				<?php } ?>
				<?php if ($legalText !== '') { ?>
					<button type="button" class="btn btn-sm btn-outline-primary cb-sa-open-action cb-sa-legal-edit" data-legal-text="<?php echo hsc($legalText);?>"><span class="fa fa-pencil-alt" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_LEGAL_WRITE', 'Write it');?></button>
				<?php } elseif (!empty($item['field'])) { ?>
					<button type="button" class="btn btn-sm btn-outline-primary cb-sa-open-action cb-sa-open-field" data-field="<?php echo hsc($item['field']);?>"><?php echo KText::_('SETUP_FILL_IN', 'Fill it in');?></button>
				<?php } elseif ($isLegal) { ?>
					<button type="button" class="btn btn-sm btn-outline-primary cb-sa-open-action cb-sa-open-link cb-sa-legal-first"><?php echo hsc($item['fixLabel']);?></button>
				<?php } elseif ($item['fixLink'] !== '' && !$isAccounts && !$isInline) { ?>
					<a class="btn btn-sm btn-outline-primary cb-sa-open-action cb-sa-open-link cb-sa-panel-link" href="<?php echo hsc($item['fixLink']);?>" data-panel-title="<?php echo hsc($item['title']);?>"><?php echo hsc($item['fixLabel']);?></a>
				<?php } ?>
			</li>
		<?php } ?>
	</ul>
</div>
