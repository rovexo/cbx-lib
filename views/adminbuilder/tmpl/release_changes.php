<?php
defined('CB_VALID_ENTRY') or die();
/**
 * In the dialog before releasing a working copy: what changes in the public product.
 *
 * @var $this ConfigboxViewAdminbuilder
 */
$changes = $this->report['changes'];
$parts = array(
	'added'   => KText::_('BUILDER_CHANGES_ADDED', 'Added (%s)'),
	'changed' => KText::_('BUILDER_CHANGES_CHANGED', 'Changed (%s)'),
	'removed' => KText::_('BUILDER_CHANGES_REMOVED', 'Removed (%s)'),
);
?>
<h3 class="cb-builder-release-heading"><?php echo hsc(KText::_('BUILDER_CHANGES', 'What changes'));?></h3>

<ul class="cb-builder-checks cb-builder-changes">

	<?php if ($changes['isProductChanged']) { ?>
		<li class="cb-builder-check" data-cb-builder-check="warning" data-cb-builder-overwrites>
			<?php echo ConfigboxStorefrontIconHelper::get('warning');?>
			<div>
				<strong><?php echo hsc(KText::_('BUILDER_CHANGES_CONFLICT', 'The public product was changed meanwhile'));?></strong>
				<p><?php echo hsc(KText::_('BUILDER_CHANGES_CONFLICT_TEXT', 'Those changes are not in the working copy and are lost when you release it. A backup of the product is made first.'));?></p>
			</div>
		</li>
	<?php } ?>

	<?php foreach ($parts as $key => $label) { ?>
		<?php if ($changes[$key]) { ?>
			<li class="cb-builder-check" data-cb-builder-check="<?php echo ($key === 'removed') ? 'warning' : 'ok';?>" data-cb-builder-change="<?php echo hsc($key);?>">
				<?php echo ConfigboxStorefrontIconHelper::get(($key === 'removed') ? 'warning' : 'check');?>
				<div>
					<strong><?php echo hsc(sprintf($label, count($changes[$key])));?></strong>
					<p><?php echo hsc(implode(', ', array_slice($changes[$key], 0, 12)).(count($changes[$key]) > 12 ? ' …' : ''));?></p>
					<?php if ($key === 'removed' && $changes['cartRows']) { ?>
						<p><?php echo hsc(sprintf(KText::_('BUILDER_CHANGES_CARTS', 'Choices in customers’ carts that go with it: %s'), $changes['cartRows']));?></p>
					<?php } ?>
				</div>
			</li>
		<?php } ?>
	<?php } ?>

	<?php if (!$changes['added'] && !$changes['changed'] && !$changes['removed']) { ?>
		<li class="cb-builder-check" data-cb-builder-check="ok" data-cb-builder-change="none">
			<?php echo ConfigboxStorefrontIconHelper::get('check');?>
			<div><strong><?php echo hsc(KText::_('BUILDER_CHANGES_NONE', 'Nothing yet'));?></strong></div>
		</li>
	<?php } ?>

	<?php if ($changes['price'] !== null && $this->report['price'] !== null) { ?>
		<li class="cb-builder-check" data-cb-builder-check="ok" data-cb-builder-change="price">
			<?php echo ConfigboxStorefrontIconHelper::get('check');?>
			<div>
				<?php if (abs($changes['price'] - $this->report['price']) < 0.005) { ?>
					<strong><?php echo hsc(KText::_('BUILDER_CHANGES_SAME_PRICE', 'The starting price stays the same'));?></strong>
				<?php } else { ?>
					<strong><?php echo hsc(KText::_('BUILDER_CHANGES_PRICE', 'The starting price changes'));?></strong>
					<p><?php echo hsc(sprintf(KText::_('BUILDER_CHANGES_PRICE_TEXT', '%1$s before, %2$s then (net)'), cbprice($changes['price']), cbprice($this->report['price'])));?></p>
				<?php } ?>
			</div>
		</li>
	<?php } ?>

</ul>
