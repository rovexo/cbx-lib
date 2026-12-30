<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What refunds took back from a sales partner's commission: one row per refund with its day and its order, the newest
 * first. Part of the summary card, only there when there are some.
 *
 * Uses $this->deductions.
 *
 * @var $this ConfigboxViewCompany
 */
?>
<div class="cb-sales-partner-deductions mt-2">
	<div class="text-body-secondary mb-1"><?php echo KText::_('PARTNER_DEDUCTIONS_TITLE', 'Deducted after refunds');?></div>
	<div class="cb-sales-partner-deductions-scroll">
		<table class="table table-sm mb-0 cb-sales-partner-deductions-table">
			<thead>
				<tr>
					<th scope="col"><?php echo KText::_('Date');?></th>
					<th scope="col"><?php echo KText::_('COMMERCE2_PARTNER_ORDER_NUMBER', 'Order no.');?></th>
					<th scope="col" class="text-end"><?php echo KText::_('COMMERCE2_LABEL_COMMISSION_TOTAL', 'Commission');?></th>
					<th scope="col" class="text-end"><?php echo KText::_('COMMERCE2_LABEL_OVERAGE_SHORT', 'Overage share');?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->deductions as $deduction) { ?>
					<tr data-order-id="<?php echo (int) $deduction['orderId'];?>">
						<td><?php echo hsc(KenedoTimeHelper::getFormatted($deduction['date'], 'date'));?></td>
						<td><a class="ajax-target-link" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=edit&id='.(int) $deduction['orderId'], false));?>"><?php echo hsc($deduction['orderNumber']);?></a></td>
						<td class="text-end"><?php echo hsc(cbdocprice(-$deduction['commission'], $deduction['currency']));?></td>
						<td class="text-end"><?php echo hsc(cbdocprice(-$deduction['overage'], $deduction['currency']));?></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
</div>
