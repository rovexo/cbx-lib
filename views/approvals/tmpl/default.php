<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The page Approvals: tabs, then the requests of each group as rows that open to what was asked and the decision
 * (configbox/requestRows), or - on the tab Decided - what was decided lately.
 *
 * @var $this ConfigboxViewApprovals
 */
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if ($this->staffBar) { $this->staffBar->renderView('bar'); } ?>

	<header class="cb-approvals-head">
		<h1><?php echo KText::_('APPROVALS_PAGE_TITLE', 'Approvals');?></h1>
		<p class="cb-approvals-lede"><?php echo KText::_('APPROVALS_LEDE', 'What waits for your decision. The person who asked is told by e-mail.');?></p>
	</header>

	<nav class="cb-approvals-filter" aria-label="<?php echo hsc(KText::_('APPROVALS_FILTER_LABEL', 'Show'));?>">
		<?php foreach ($this->tabs as $key => $tab) { ?>
			<a class="cb-approvals-tab<?php echo $tab['active'] ? ' is-active' : '';?>" data-kind="<?php echo hsc($key);?>" href="<?php echo hsc($tab['url']);?>"<?php echo $tab['active'] ? ' aria-current="page"' : '';?>><?php echo hsc($tab['label']);?><?php if ($tab['count'] !== null) { ?> <span class="cb-approvals-tab-count<?php echo ($key === '') ? ' cb-approvals-total' : '';?>" data-count-of="<?php echo hsc($key);?>"><?php echo (int) $tab['count'];?></span><?php } ?></a>
		<?php } ?>
	</nav>

	<?php if ($this->kind === 'decided') {
		$this->renderView('decided');
	}
	elseif (!$this->groups) { ?>
		<section class="cb-approvals-card cb-approvals-empty">
			<h2><?php echo KText::_('APPROVALS_EMPTY_TITLE', 'Nothing waits for your decision');?></h2>
			<p><?php echo KText::_('APPROVALS_EMPTY_HINT', 'You get an e-mail when something comes in.');?></p>
		</section>
	<?php }
	else {
		foreach ($this->groups as $key => $group) { ?>
			<section class="cb-approvals-group" data-kind="<?php echo hsc($key);?>" aria-label="<?php echo hsc($group['label']);?>">
				<?php if ($this->kind === '' || $group['link'] !== '') { ?>
					<div class="cb-approvals-group-head">
						<?php if ($this->kind === '') { ?><h2><?php echo hsc($group['label']);?></h2><?php } ?>
						<?php if ($group['link'] !== '') { ?><a class="cb-link cb-approvals-pricing-list" href="<?php echo hsc($group['link']);?>"><?php echo hsc($group['linkLabel']);?></a><?php } ?>
					</div>
				<?php } ?>
				<div class="cb-approvals-card">
					<?php foreach ($group['items'] as $item) {
						$this->item = $item;
						$this->renderView('row');
					} ?>
				</div>
			</section>
		<?php }
	} ?>

	<?php if ($this->urlCustomerArea !== '') { ?>
		<p class="cb-approvals-back"><a class="cb-link" href="<?php echo $this->urlCustomerArea;?>"><?php echo KText::_('APPROVALS_TO_CUSTOMER_AREA', 'To your customer area');?></a></p>
	<?php } ?>

	<?php // The line a decided row turns into (configbox/requestRows fills it in). ?>
	<template data-request-done>
		<div class="cb-request-done" role="status" tabindex="-1">
			<svg class="cb-request-done-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10.5l4 4 8-9"/></svg>
			<span data-text></span>
			<a class="cb-link" href="#"></a>
		</div>
	</template>
</div>
