<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog before releasing: what was checked, and where a new product appears.
 *
 * @var $this ConfigboxViewAdminbuilder
 */
$report = $this->report;
$changes = $report['changes'];
?>
<div class="modal fade cb-builder-release-dialog" tabindex="-1" aria-labelledby="cb-builder-release-title" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
		<div class="modal-content">

			<div class="modal-header">
				<div>
					<h2 class="modal-title" id="cb-builder-release-title"><?php echo hsc(sprintf(KText::_('BUILDER_RELEASE_TITLE', 'Release “%s”?'), $this->title));?></h2>
					<p class="cb-builder-release-lead"><?php echo hsc($changes
						? KText::_('BUILDER_RELEASE_COPY', 'Visitors then see the product as you have changed it. It stays the same product: links, carts, quotes and orders keep working.')
						: ($report['isNew']
						? KText::_('BUILDER_RELEASE_NEW', 'Visitors can then see, configure and buy it.')
						: sprintf(KText::_('BUILDER_RELEASE_PARTS', 'The product is public already. Visitors then also see what is hidden in it now (%s).'), $report['count'])));?></p>
				</div>
			</div>

			<div class="modal-body">

				<?php if ($changes) { $this->renderView('release_changes'); } ?>

				<h3 class="cb-builder-release-heading"><?php echo hsc(KText::_('BUILDER_CHECKED', 'Checked just now'));?></h3>

				<ul class="cb-builder-checks">

					<li class="cb-builder-check" data-cb-builder-check="<?php echo $report['blockers'] ? 'blocked' : 'ok';?>">
						<?php echo ConfigboxStorefrontIconHelper::get($report['blockers'] ? 'warning' : 'check');?>
						<div>
							<?php if ($report['blockers']) { ?>
								<strong><?php echo hsc(KText::_('BUILDER_CHECK_BLOCKED', 'It cannot be bought like this'));?></strong>
								<?php foreach ($report['blockers'] as $message) { ?><p><?php echo hsc($message);?></p><?php } ?>
							<?php } else { ?>
								<strong><?php echo hsc(KText::_('BUILDER_CHECK_OK', 'It can be configured and bought'));?></strong>
							<?php } ?>
							<?php foreach ($report['warnings'] as $message) { ?><p><?php echo hsc($message);?></p><?php } ?>
						</div>
					</li>

					<?php if ($report['price'] !== null) { ?>
						<li class="cb-builder-check" data-cb-builder-check="<?php echo $report['hasPrices'] ? 'ok' : 'warning';?>">
							<?php echo ConfigboxStorefrontIconHelper::get($report['hasPrices'] ? 'check' : 'warning');?>
							<div>
								<strong><?php echo hsc($report['hasPrices'] ? KText::_('BUILDER_CHECK_PRICE', 'It has a price') : KText::_('BUILDER_CHECK_NO_PRICE', 'It costs nothing'));?></strong>
								<p><?php echo hsc(sprintf(KText::_('BUILDER_CHECK_PRICE_START', 'As a visitor finds it: %s net.'), cbprice($report['price'])));?></p>
							</div>
						</li>
					<?php } ?>

					<?php if ($report['storeWarnings']) { ?>
						<li class="cb-builder-check" data-cb-builder-check="warning" data-cb-builder-store-check>
							<?php echo ConfigboxStorefrontIconHelper::get('warning');?>
							<div>
								<strong><?php echo hsc(KText::_('BUILDER_CHECK_STORE', 'Not as your store wants it'));?></strong>
								<?php foreach ($report['storeWarnings'] as $message) { ?><p><?php echo hsc($message);?></p><?php } ?>
							</div>
						</li>
					<?php } ?>

					<?php if ($report['missingTexts']) { ?>
						<li class="cb-builder-check" data-cb-builder-check="warning">
							<?php echo ConfigboxStorefrontIconHelper::get('warning');?>
							<div>
								<strong><?php echo hsc(KText::_('BUILDER_CHECK_TEXTS', 'Translations are missing'));?></strong>
								<?php foreach ($report['missingTexts'] as $language => $count) { ?>
									<p><?php echo hsc(sprintf(KText::_('BUILDER_CHECK_TEXTS_COUNT', '%1$s: %2$s titles'), $language, $count));?></p>
								<?php } ?>
							</div>
							<button type="button" class="cb-btn cb-btn-outline cb-builder-translate" data-languages="<?php echo hsc(implode(', ', array_keys($report['missingTexts'])));?>"><?php echo hsc(KText::_('BUILDER_ASK', 'Ask the assistant'));?></button>
						</li>
					<?php } ?>

				</ul>

				<?php if ($report['lists']) { ?>
					<fieldset class="cb-builder-lists">
						<legend class="cb-builder-release-heading"><?php echo hsc(KText::_('BUILDER_SHOW_IN', 'Show it in'));?></legend>
						<?php if (count($report['lists']) > 10) { ?>
							<input type="search" class="cb-field cb-builder-lists-search" placeholder="<?php echo hsc(KText::_('Type to search'));?>" aria-label="<?php echo hsc(KText::_('Type to search'));?>">
						<?php } ?>
						<div class="cb-builder-lists-items">
							<?php foreach ($report['lists'] as $list) { ?>
								<label class="cb-builder-list">
									<input type="checkbox" value="<?php echo (int) $list['id'];?>"<?php echo $list['isChosen'] ? ' checked' : '';?>>
									<span><?php echo hsc($list['title']);?><?php if ($list['isDraft']) { ?> <em><?php echo hsc(KText::_('BUILDER_LIST_HIDDEN', '(hidden, is released too)'));?></em><?php } ?></span>
								</label>
							<?php } ?>
						</div>
					</fieldset>
				<?php } ?>

			</div>

			<div class="modal-footer">
				<p class="cb-error-text cb-builder-release-error" role="alert" hidden></p>
				<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo hsc(KText::_('BUILDER_KEEP_HIDDEN', 'Keep hidden'));?></button>
				<button type="button" class="cb-btn cb-btn-primary cb-builder-release-now"><?php echo hsc(($report['blockers'] || $report['storeWarnings']) ? KText::_('BUILDER_RELEASE_ANYWAY', 'Release anyway') : KText::_('BUILDER_RELEASE_NOW', 'Release now'));?></button>
			</div>

		</div>
	</div>
</div>
