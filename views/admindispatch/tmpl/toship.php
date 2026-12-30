<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The orders that have something to ship (part `order` for each).
 *
 * @var $this ConfigboxViewAdmindispatch
 */
$isFiltered = $this->criteria->search !== '' || $this->criteria->carrier !== '' || $this->criteria->country !== '';
$link = array_filter(array('search' => $this->criteria->search, 'carrier' => $this->criteria->carrier, 'country' => $this->criteria->country, 'older' => $this->criteria->old ? 1 : 0));
if ($this->page->orders || $isFiltered) {
	$this->renderView('filters');
}
?>
<?php if (!$this->page->orders) { ?>
	<p class="cb-dispatch-empty" data-cb-dispatch-empty><?php echo hsc($isFiltered ? KText::_('CBX_DISPATCH_NONE_FOUND', 'No order to ship fits this search.') : KText::_('CBX_DISPATCH_ALL_DONE', 'Nothing to ship. New orders appear here as soon as they are paid or placed on account.'));?></p>
<?php } else { ?>
	<form method="post" action="<?php echo hsc($this->getUrl('bulk'));?>" data-cb-dispatch-form>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<?php $this->renderView('selection');?>
		<div class="table-responsive">
			<table class="table cb-dispatch-table">
				<thead>
					<tr>
						<th scope="col" class="cb-dispatch-tick"><input type="checkbox" class="form-check-input" data-cb-dispatch-all aria-label="<?php echo hsc(KText::_('CBX_DISPATCH_SELECT_ALL', 'Select all'));?>"></th>
						<th scope="col"><?php echo hsc(KText::_('Order'));?></th>
						<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_WAITING', 'Waiting'));?></th>
						<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_SHIP_TO', 'Ship to'));?></th>
						<?php if ($this->showDelivery) { ?><th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_DELIVERY', 'Delivery'));?></th><?php } ?>
						<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_PARCELS_HEAD', 'Parcels'));?></th>
						<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_STATE', 'State'));?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($this->page->orders as $order) {
						$this->order = $order;
						$this->renderView('order');
					} ?>
				</tbody>
			</table>
		</div>
	</form>
	<?php if ($this->page->pages > 1) { ?>
		<nav class="cb-dispatch-pages" aria-label="<?php echo hsc(KText::_('CBX_DISPATCH_PAGES', 'Pages'));?>">
			<?php for ($number = 1; $number <= $this->page->pages; $number++) { ?>
				<a class="btn btn-sm <?php echo ($number === $this->criteria->page) ? 'btn-primary' : 'btn-outline-secondary';?>" href="<?php echo hsc($this->getUrl('', $link + array('page' => $number)));?>"<?php echo ($number === $this->criteria->page) ? ' aria-current="page"' : '';?>><?php echo $number;?></a>
			<?php } ?>
		</nav>
	<?php } ?>
<?php } ?>
<?php if ($this->page->older > 0) { ?>
	<p class="text-body-secondary" data-cb-dispatch-older><?php echo hsc(($this->page->older === 1) ? KText::_('CBX_DISPATCH_ONE_OLDER', '1 order is older than 90 days and not shown.') : sprintf(KText::_('CBX_DISPATCH_OLDER', '%s orders are older than 90 days and not shown.'), $this->page->older));?> <a href="<?php echo hsc($this->getUrl('', array('older' => 1) + $link));?>"><?php echo hsc(KText::_('CBX_DISPATCH_SHOW_OLDER', 'Show older orders'));?></a></p>
<?php } ?>
