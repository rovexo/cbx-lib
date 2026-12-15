<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminorders */

// The filters fold away behind a Filters button like any list's (KenedoViewHelper::addFilterToggle);
// ones in use always show. No status filter is -1 (getStatusDropdown's none value) or empty.
$hasActiveFilter = ($this->filters['filter_nameorder'] !== '' || $this->filters['filter_startdate'] !== '' || $this->filters['filter_enddate'] !== ''
	|| ($this->filters['filter_status'] !== '' && $this->filters['filter_status'] !== null && (int) $this->filters['filter_status'] !== -1));
$taskButtonsHtml = (count($this->pageTasks)) ? KenedoViewHelper::renderTaskItems($this->pageTasks, 'list') : '';
$taskButtonsHtml = KenedoViewHelper::addFilterToggle($taskButtonsHtml, $hasActiveFilter);
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="cb-list" data-view="<?php echo hsc($this->view);?>">

    <div class="cb-toolbar">
        <?php if (!empty($this->pageTitle)) { ?>
            <h1 class="cb-title"><?php echo hsc($this->pageTitle);?></h1>
        <?php } ?>

        <?php echo $taskButtonsHtml; ?>

    </div>

    <?php if ($this->contentAfterTitle) { ?>
        <div class="cb-after-title"><?php echo $this->contentAfterTitle;?></div>
    <?php } ?>


    <div class="cb-filters cb-filters--collapsible<?php echo $hasActiveFilter ? ' cb-filters--active' : '';?>">
        <div class="cb-filter input-group"><input class="cb-list-filter form-control"
                                                      placeholder="<?php echo KText::_('Search for Customer');?>"
                                                      type="text"
                                                      value="<?php echo hsc($this->filters['filter_nameorder']);?>"
                                                      name="filter_nameorder"
                                                      id="filter_nameorder" />

            <button class="cb-list-filter-btn btn btn-outline-secondary"><?php echo KText::_('Filter');?></button>
        </div>

        <div class="cb-filter input-group"><input class="cb-list-filter form-control cb-date-input"
                                                      placeholder="<?php echo KText::_('Date from');?>"
                                                      type="date"
                                                      value="<?php echo hsc($this->filters['filter_startdate']);?>"
                                                      name="filter_startdate"
                                                      id="filter_startdate" />

            <button class="cb-list-filter-btn btn btn-outline-secondary"><?php echo KText::_('Filter');?></button>
        </div>

        <div class="cb-filter input-group"><input class="cb-list-filter form-control cb-date-input"
                                                      placeholder="<?php echo KText::_('Date until');?>"
                                                      type="date"
                                                      value="<?php echo hsc($this->filters['filter_enddate']);?>"
                                                      name="filter_enddate"
                                                      id="filter_enddate" />

            <button class="cb-list-filter-btn btn btn-outline-secondary"><?php echo KText::_('Filter');?></button>
        </div>

        <div class="cb-filter input-group">
            <?php echo $this->statusDropdown;?>
        </div>

    </div>


	<div class="cb-messages">
		<div class="cb-messages-error alert alert-danger">
			<?php if (KenedoViewHelper::getMessages('error')) { ?>
				<ul>
					<?php foreach ( KenedoViewHelper::getMessages('error') as $message ) { ?>
						<li><?php echo $message; ?></li>
					<?php } ?>
				</ul>
			<?php } ?>
		</div>

		<div class="cb-messages-notice alert alert-success">
			<?php if (KenedoViewHelper::getMessages('notice')) { ?>
				<ul>
					<?php foreach ( KenedoViewHelper::getMessages('notice') as $message ) { ?>
						<li><?php echo $message; ?></li>
					<?php } ?>
				</ul>
			<?php } ?>
		</div>
	</div>


	<table class="table cb-list-table">
	<thead>
		<tr>
			<th class="cb-cell-id" style="width:60px">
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

			<td class="cb-cell-status" style="white-space:nowrap">
				<?php echo hsc($order->statusCodeString); ?>
			</td>

			<td class="cb-cell-created" style="white-space:nowrap">
				<?php echo hsc(KenedoTimeHelper::getFormatted( $order->created_on, 'datetime' )); ?>
			</td>
		</tr>
	<?php } ?>
	</table>

	<div class="cb-pagination">
		<?php echo $this->pagination;?>
	</div>

	<div class="cb-hidden-fields">

		<?php foreach ($this->listingData as $key=>$data) { ?>
			<div class="cb-list-data cb-list-data-<?php echo $key;?>" data-key="<?php echo $key;?>" data-value="<?php echo $data;?>"></div>
		<?php } ?>
		<!-- unencoded return url: "<?php echo KLink::base64UrlDecode($this->listingData['return']);?>" -->

	</div>

</div>
</div>
