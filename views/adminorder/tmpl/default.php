<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminorder */
?>
<div <?php echo $this->getViewAttributes();?>>
<div class="<?php $this->renderViewCssClasses();?>" data-view-id="<?php echo hsc($this->view);?>">

<div class="cb-form">

<div class="floatright"><a class="btn btn-sm btn-outline-secondary ajax-target-link" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminorders');?>"><?php echo KText::_('Back');?></a></div>

<h1 class="cb-title"><?php echo KText::sprintf('Order ID %s',$this->orderRecord->id);?> (<?php echo KText::sprintf('Ordered on %s', KenedoTimeHelper::getFormatted($this->orderRecord->created_on) );?>)</h1>

<div class="cb-order-meta">CBX Grand Order ID: <?php echo $this->orderRecord->cart_id; ?>, <?php echo KText::_('Store ID');?>: <?php echo $this->orderRecord->store_id;?></div>

<fieldset class="cb-order-products">
	<legend><?php echo KText::_('Ordered Products')?></legend>
	
	<div class="cb-order-overview">
		<?php echo $this->orderRecordHtml; ?>
	</div>
	
	<div class="clear"></div>
	
</fieldset>

<?php // The materials of the order: the bill of materials add-on. Kept while it is off, shown again when it returns. ?>
<?php if (ConfigboxBomHelper::isAvailable()) { include(__DIR__.'/materials.php'); } ?>

<div class="cb-order-controls">
	
	<fieldset class="cb-order-slip">
		<legend><?php echo KText::_('Manufacturing Slip');?></legend>
		<div>
			<a class="btn btn-sm btn-outline-secondary" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=adminorderslip&order_id='.$this->orderRecord->id);?>"><?php echo KText::_('Download');?></a>
		</div>
	</fieldset>
	
	<fieldset class="cb-order-status">
		<legend><?php echo KText::_('Status');?></legend>
		<div class="cb-order-messages" role="status"></div>
		<form class="cb-order-status-form" method="post" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminorders&output_mode=view_only', false));?>">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
			<?php echo $this->statusSelect;?>
			<input type="submit" name="updatestatus" value="<?php echo KText::_('Update');?>" class="btn btn-sm btn-outline-secondary" />
			
			<input type="hidden" name="order_id" value="<?php echo (int)$this->orderRecord->id;?>" />
			<input type="hidden" id="option" name="option" value="<?php echo hsc($this->component);?>" />
			<input type="hidden" id="controller" name="controller" value="<?php echo hsc($this->controllerName);?>" />
			<input type="hidden" name="task" value="update_status" />
		</form>
	</fieldset>
	
	<?php if ($this->showInvoicingBox) { ?>
	
		<fieldset class="cb-order-invoice">
			<legend><?php echo KText::_('Invoice');?></legend>
			
			<?php if ($this->orderRecord->invoice_released) { ?>
				<div>
					<?php echo KText::sprintf('Invoice %s is released.', $this->invoiceData->invoice_number_prefix.$this->invoiceData->invoice_number_serial);?>
					<?php echo '<a href="'.KLink::getRoute('index.php?option=com_configbox&controller=invoice&output_mode=view_only&task=display&order_id='.$this->orderRecord->id).'">'.KText::_('Download').'</a>';?>
				</div>
			<?php } elseif($this->invoiceGenerationMode == 0) { ?>
				<div><?php echo KText::_('Invoice is not yet released.');?></div>
			<?php } elseif($this->invoiceGenerationMode == 1) { ?>
				<div><?php echo KText::_('Invoice is not yet released.');?> <button type="button" class="btn btn-sm btn-outline-secondary cb-order-release-invoice" data-order-id="<?php echo (int)$this->orderRecord->id;?>" data-url="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminorders&task=release_invoice&order_id='.$this->orderRecord->id.'&output_mode=view_only', false));?>"><?php echo KText::_('Release');?></button></div>
			<?php } elseif($this->invoiceGenerationMode == 2) { ?>
				
				<form class="cb-order-invoice-form" enctype="multipart/form-data" method="post" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminorders&output_mode=view_only', false));?>">
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					
					<div><?php echo KText::_('Invoice is not yet released.');?></div>
					
					<div class="cb-order-form-item cb-order-invoice-prefix">
						<label for="invoice_number_prefix"><?php echo KText::_('Invoice Number Prefix');?></label>
						<input id="invoice_number_prefix" type="text" name="invoice_number_prefix" value="<?php echo hsc($this->invoicePrefix);?>" />
					</div>
					
					<div class="cb-order-form-item cb-order-invoice-serial">
						<label for="invoice_number_serial"><?php echo KText::_('Invoice Number Serial');?></label>
						<input id="invoice_number_serial" type="text" name="invoice_number_serial" value="<?php echo hsc($this->nextInvoiceSerial);?>" />
					</div>
					
					<div class="cb-order-form-item cb-order-invoice-file">
						<label for="invoice_file"><?php echo KText::_('Invoice File');?></label>
						<input id="invoice_file" type="file" name="invoice_file" />
					</div>
					
					<div class="cb-order-buttons">
						<input type="submit" name="updatestatus" value="<?php echo KText::_('Release Invoice');?>" class="btn btn-sm btn-outline-secondary" />
					</div>
					
					<div class="cb-hidden-fields">
						<input type="hidden" name="order_id" value="<?php echo (int)$this->orderRecord->id;?>" />
						<input type="hidden" name="controller" value="adminorders" />
						<input type="hidden" name="option" value="com_configbox" />
						<input type="hidden" name="task" value="insert_invoice" />
					</div>
					
				</form>
				
			<?php } ?>
		</fieldset>
		
	<?php } ?>

</div>

<?php if ($this->orderRecord->custom_1 or $this->orderRecord->custom_2 or $this->orderRecord->custom_3 or $this->orderRecord->custom_4) { ?>
	<fieldset class="cb-order-custom-values">
		<legend><?php echo KText::_('Custom Order Values');?></legend>
		<?php for ($i = 1; $i <= 4; $i++) { 
			if (!empty($this->orderRecord->{'custom_'.$i})) {
				?>
				<div class="cb-order-custom-item">
					<div class="key"><?php echo KText::sprintf('Custom Field %s',$i);?></div>
					<div class="value">
						<?php echo hsc($this->orderRecord->{'custom_'.$i})?>
					</div>
				</div>
				<?php
			} 
		} ?>
		<div class="clear"></div>
	</fieldset>

<?php } ?>
	
	
<div class="clear"></div>


<?php if ($this->orderRecord->payment) { ?>
	<div class="cb-order-payment-info">
		<?php
		$pspFolder = ConfigboxPspHelper::getPspConnectorFolder($this->orderRecord->payment->connector_name);
		
		$file = $pspFolder.'/order_details.php';
		
		if (!empty($this->orderRecord->payment->id) && is_file($file)) {
			include($file);
		}
		?>
		<div class="clear"></div>
	</div>
<?php } ?>


<fieldset class="cb-order-address">
	<legend><?php echo KText::_('Order billing and shipping information')?></legend>
	
	<div id="addressinfo">
		
		<div style="float:left;margin-right:40px" id="billinginfo">
				<h4><?php echo KText::_('Billing');?></h4>
				<table class="cb-order-info cb-order-info--billing">
					<tr>
						<td class="key"><?php echo KText::_('Company');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->billing_company_name);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Gender');?>:</td>
						<td><?php if ($this->orderRecord->orderAddress->billing_gender !== '') echo ($this->orderRecord->orderAddress->billing_gender == 1)? KText::_('Male'):KText::_('Female');?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Salutation');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->billing_salutation);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('First Name');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->billing_first_name);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Last Name');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->billing_last_name);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Address 1');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->billing_address_line_1);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Address 2');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->billing_address_line_2);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('ZIP Code');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->billing_postal_code);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('City');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->billing_city);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('County');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->billing_county);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Country');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->billing_country_name);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('State');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->billing_state_name);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Email');?>:</td>
						<td><a href="mailto:<?php echo hsc($this->orderRecord->orderAddress->billing_email);?>"><?php echo hsc($this->orderRecord->orderAddress->billing_email);?></a></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Phone');?>:</td>
						<td><?php echo $this->orderRecord->orderAddress->billing_phone;?></td>
					</tr>
				</table>
			</div>
			
			<?php if ($this->orderRecord->orderAddress->shipping_same_as_billing == 0) { ?>
			
			<div style="float:left;margin-right:40px" id="deliveryinfo">
				<h4><?php echo KText::_('Delivery');?></h4>
				<table class="cb-order-info cb-order-info--delivery">
					<tr>
						<td class="key"><?php echo KText::_('Company');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_company_name);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Gender');?>:</td>
						<td><?php if ($this->orderRecord->orderAddress->shipping_gender != '') echo ($this->orderRecord->orderAddress->shipping_gender == 1)? KText::_('Male'):KText::_('Female');?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Salutation');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_salutation);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('First Name');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_first_name);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Last Name');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_last_name);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Address 1');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_address_line_1);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Address 2');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_address_line_2);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('ZIP Code');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_postal_code);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('City');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_city);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('County');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_county);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Country');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_country_name);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('State');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_state_name);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Email');?>:</td>
						<td><a href="mailto:<?php echo hsc($this->orderRecord->orderAddress->shipping_email);?>"><?php echo hsc($this->orderRecord->orderAddress->shipping_email);?></a></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Phone');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->shipping_phone);?></td>
					</tr>
				</table>
			</div>
			<?php } ?>
			<div style="float:left; max-width:400px;">
				<h4><?php echo KText::_('Other info');?></h4>
				<table class="cb-order-info cb-order-info--others">
					<tr>
						<td><?php echo KText::_('Billing address same as delivery');?>:</td>
						<td><?php echo ($this->orderRecord->orderAddress->shipping_same_as_billing == 1)? KText::_('CBYES'):KText::_('CBNO');?></td>
					</tr>
					<tr>
						<td><?php echo KText::_('Newsletter');?>:</td>
						<td><?php echo ($this->orderRecord->orderAddress->newsletter == 1)? KText::_('CBYES'):KText::_('CBNO');?></td>
					</tr>
					
					<tr>
						<td><?php echo KText::_('Preferred Language');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->language_name);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('VAT IN');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->vat_number);?></td>
					</tr>
					<tr class="order-tax-treatment">
						<td class="key"><?php echo KText::_('TAX_TREATMENT_LABEL', 'VAT');?>:</td>
						<td><?php echo hsc($this->orderRecord->taxTreatment->label);?></td>
					</tr>
					<tr>
						<td class="key"><?php echo KText::_('Platform User ID');?>:</td>
						<td><?php echo hsc($this->orderRecord->orderAddress->platform_user_id);?></td>
					</tr>
					<?php if ($this->orderRecord->transaction_id) { ?>
					<tr>
						<td class="key"><?php echo KText::_('Transaction ID');?>:</td>
						<td><?php echo hsc($this->orderRecord->transaction_id);?></td>
					</tr>
					<?php } ?>
					<tr>
						<td><?php echo KText::_('Comment');?>:<br /><br /><?php echo hsc($this->orderRecord->comment);?></td>
					</tr>
					
				</table>
			</div>
			
		</div>
		
		<div class="clear"></div>
		
		<?php if (!empty($this->orderRecord->user_id)) { ?>
			<div class="cb-order-customer-link">
				<p><a class="btn btn-sm btn-outline-secondary" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.$this->orderRecord->user_id);?>"><?php echo KText::_('Go to customer account data');?></a></p>
				<p><?php echo KText::_('Please note that customer account data and the order billing and shipping information is stored separately. You cannot change an order\'s billing and shipping information.');?></p>
				
			</div>
		<?php } ?>
		
		<?php if ($this->showPlatformUserEditLink) { ?>
			<p><a class="kenedo-new-tab btn btn-sm btn-outline-secondary" href="<?php echo $this->urlPlatformUserEditForm;?>"><?php echo KText::_('Go to platform user edit form');?></a></p>
		<?php } ?>
		
		</fieldset>
		
		<div class="clear"></div>
		
		<form id="adminForm" name="adminForm">
			<div>
				<input type="hidden" name="task" value="" />
				<input type="hidden" name="controller" value="adminorders" />
				<input type="hidden" name="view" value="adminorders" />
				<input type="hidden" name="option" value="com_configbox" />
				<input type="hidden" name="cid" value="<?php echo (int)$this->orderRecord->id;?>" />
			</div>
		</form>
</div> <!-- .page-content -->
</div>
</div>