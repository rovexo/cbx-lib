<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The classic orders as a table. Keep cb-list-table, cb-list-row, cb-item-checkbox and trigger-order-list: the list's
 * script works on them.
 *
 * Uses $this->orders (with statusBadgeKind and statusCodeString), listingData, component, controllerName.
 *
 * @var $this ConfigboxViewAdminorders
 */
?>
<table class="table cb-list-table">
<thead>
	<tr>
		<th class="cb-cell-id">
			<input type="checkbox" name="checkall" class="cb-check-all" />

			<a data-property-name="o.id"
			   data-current-direction="<?php echo ($this->listingData['listing_order_dir']);?>"
			   class="trigger-order-list <?php echo ($this->listingData['listing_order_property_name'] == 'o.id') ? 'active':'inactive';?> <?php echo ($this->listingData['listing_order_dir'] == 'desc') ? 'direction-desc' : 'direction-asc';?>">
				<?php echo hsc(KText::_('ID'));?>
			</a>

		</th>
		<th class="cb-cell-order">
			<?php echo KText::_( 'Order' ); ?>
		</th>
		<th class="cb-cell-customer">

			<a data-property-name="a.billing_last_name"
			   data-current-direction="<?php echo ($this->listingData['listing_order_dir']);?>"
			   class="trigger-order-list <?php echo ($this->listingData['listing_order_property_name'] == 'a.billing_last_name') ? 'active':'inactive';?> <?php echo ($this->listingData['listing_order_dir'] == 'desc') ? 'direction-desc' : 'direction-asc';?>">
				<?php echo hsc(KText::_('Customer'));?>
			</a>

		</th>
		<th class="cb-cell-status">

			<a data-property-name="o.status"
			   data-current-direction="<?php echo ($this->listingData['listing_order_dir']);?>"
			   class="trigger-order-list <?php echo ($this->listingData['listing_order_property_name'] == 'o.status') ? 'active':'inactive';?> <?php echo ($this->listingData['listing_order_dir'] == 'desc') ? 'direction-desc' : 'direction-asc';?>">
				<?php echo hsc(KText::_('Status'));?>
			</a>

		</th>
		<th class="cb-cell-created">

			<a data-property-name="o.created_on"
			   data-current-direction="<?php echo ($this->listingData['listing_order_dir']);?>"
			   class="trigger-order-list <?php echo ($this->listingData['listing_order_property_name'] == 'o.created_on') ? 'active':'inactive';?> <?php echo ($this->listingData['listing_order_dir'] == 'desc') ? 'direction-desc' : 'direction-asc';?>">
				<?php echo hsc(KText::_('Time Created'));?>
			</a>

		</th>
	</tr>
</thead>
<?php foreach ($this->orders as $order) { ?>
	<tr class="cb-list-row">

		<td class="cb-cell-id">
			<input type="checkbox" name="cid[]" class="cb-item-checkbox" value="<?php echo (int)$order->id;?>">
			<span><?php echo (int)$order->id;?></span>
		</td>

		<td>
			<a class="cb-list-link" href="<?php echo KLink::getRoute( 'index.php?option=com_configbox&controller=adminorders&task=edit&id='. $order->id ); ?>"><?php echo KText::_('ADMIN_ORDERS_LINK_DISPLAY_ORDER'); ?></a>
		</td>

		<td class="cb-cell-customer">
			<?php if ($order->user_id) {
				if (!$order->billing_last_name) {
					$text = KText::_('No customer account');
					?>
					<span><?php echo KText::_('No customer account');?></span>
					<?php
				}
				else {
					$text = $order->billing_last_name . ' '. $order->billing_first_name . (($order->billing_company_name) ? ' - '.$order->billing_company_name : '');
					$returnUrl = KLink::base64UrlEncode( KLink::getRoute('index.php?option='.hsc($this->component).'&controller='.hsc($this->controllerName), false) );
					?>
					<a class="cb-list-link" href="<?php echo KLink::getRoute( 'index.php?option=com_configbox&controller=admincustomers&task=edit&id='. intval($order->user_id) .'&return='.$returnUrl); ?>"><?php echo hsc($text); ?></a>
					<?php
				}
				?>
			<?php } else { ?>
				<span><?php echo KText::_('No customer account');?></span>
			<?php } ?>
		</td>

		<td class="cb-cell-status text-nowrap">
			<?php echo KenedoViewHelper::getBadgeHtml($order->statusBadgeKind, $order->statusCodeString); ?>
		</td>

		<td class="cb-cell-created text-nowrap">
			<?php echo hsc(KenedoTimeHelper::getFormatted( $order->created_on )); ?>
		</td>
	</tr>
<?php } ?>
</table>
