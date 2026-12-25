<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Account requests: what a company's request to change its details opens to - what they said, and each field as it
 * is now and as they ask for it. "Open the company to apply it" leads to the company's form, where saving applies
 * it; Decline closes the request without a change.
 *
 * @var $this ConfigboxViewCompanies
 */
$card = $this->card;
?>
<form method="post" action="<?php echo hsc($card->action);?>" class="cb-request-form" data-request-form<?php echo ConfigboxFormIssuesHelper::getFormAttributes();?> data-msg-failed="<?php echo hsc(KText::_('XHRFORM_FAILED', 'That did not work. Please try again.'));?>">
	<?php $this->renderView('requestformhead');?>

	<div class="cb-request-changes">
		<?php foreach ($card->said as $said) { ?>
			<p class="cb-request-said">&ldquo;<?php echo nl2br(hsc($said));?>&rdquo;</p>
		<?php } ?>
		<?php if ($card->changes) { ?>
			<table class="cb-request-changes-table">
				<thead>
					<tr>
						<th scope="col"><?php echo KText::_('COMPANY_CHANGE_COL_FIELD', 'Field');?></th>
						<th scope="col"><?php echo KText::_('COMPANY_CHANGE_COL_NOW', 'Now');?></th>
						<th scope="col"><?php echo KText::_('COMPANY_CHANGE_COL_ASKED', 'Asked for');?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($card->changes as $name => $change) { ?>
						<tr data-field="<?php echo hsc($name);?>">
							<td><?php echo hsc($change['label']);?></td>
							<td><?php echo ($change['now'] !== '') ? hsc($change['now']) : '&ndash;';?></td>
							<td class="cb-request-asked-for"><?php echo ($change['asked'] !== '') ? hsc($change['asked']) : '&ndash;';?></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		<?php } ?>
	</div>

	<?php $this->renderView('requestdecision');?>
</form>
