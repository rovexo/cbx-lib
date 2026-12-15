<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyAgentcommercesetup
 */
$rows = $this->getRows();
$signatureMode = ConfigboxAgentSignature::getMode();
?>
<div class="cb-agentcommerce-setup">
	<table class="table table-sm align-middle mb-2">
		<thead>
			<tr>
				<th scope="col"><?php echo KText::_('AGENTCOM_SETUP_COL_PROTOCOL', 'Protocol');?></th>
				<th scope="col"><?php echo KText::_('AGENTCOM_SETUP_COL_WHAT', 'What');?></th>
				<th scope="col"><?php echo KText::_('AGENTCOM_SETUP_COL_ADDRESS', 'Address to give the platform');?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ($rows as $row) { ?>
			<tr>
				<td class="text-nowrap">
					<?php echo hsc($row['group']);?>
					<?php if ($row['on']) { ?>
						<span class="badge text-bg-success ms-1"><?php echo KText::_('AGENTCOM_SETUP_ON', 'On');?></span>
					<?php } else { ?>
						<span class="badge text-bg-secondary ms-1"><?php echo KText::_('AGENTCOM_SETUP_OFF', 'Off');?></span>
					<?php } ?>
				</td>
				<td><?php echo hsc($row['label']);?></td>
				<td><code class="user-select-all"><?php echo hsc($row['url']);?></code></td>
			</tr>
		<?php } ?>
		</tbody>
	</table>
	<h4 class="h6 mt-3 mb-1"><?php echo KText::_('AGENTPAY_SETUP_TITLE', 'Payment methods for AI agents');?></h4>
	<table class="table table-sm align-middle mb-1 cb-agentcommerce-handlers">
		<thead>
			<tr>
				<th scope="col"><?php echo KText::_('AGENTCOM_SETUP_COL_PROTOCOL', 'Protocol');?></th>
				<th scope="col"><?php echo KText::_('AGENTPAY_SETUP_COL_METHOD', 'Payment method');?></th>
				<th scope="col"><?php echo KText::_('AGENTPAY_SETUP_COL_HANDLER', 'Announced as');?></th>
				<th scope="col"><?php echo KText::_('AGENTPAY_SETUP_COL_PROVIDER', 'Charged through');?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ($this->getPaymentRows() as $row) { ?>
			<tr data-handler-id="<?php echo hsc($row['id']);?>">
				<td class="text-nowrap"><?php echo hsc($row['group']);?></td>
				<td><?php echo hsc($row['method']);?></td>
				<td><code><?php echo hsc($row['handler']);?></code></td>
				<td><?php echo hsc($row['provider']);?></td>
			</tr>
		<?php } ?>
		</tbody>
	</table>
	<div class="form-text mb-2">
		<?php echo ConfigboxCommerce2Settings::hostOwnsCheckout()
			? KText::_('AGENTPAY_SETUP_HOW_HOST', 'Agents order on invoice with a purchase order number. The shop order gets the payment method for agent orders; agents cannot pay by card here.')
			: KText::_('AGENTPAY_SETUP_HOW', 'Derived from your published payment providers: a provider that can charge what an agent brings appears here and in the discovery documents, and disappears from both when you unpublish it. Payment providers marked AI agents take agent payments only and are never shown in the checkout. An agent that pays needs the level Order.');?>
	</div>
	<div class="form-text">
		<?php echo KText::_('AGENTCOM_SETUP_HOW', 'A checkout always acts for one customer account. The platform links the account with OAuth (the customer signs in and approves), or you issue an API key bound to the customer under Automation, API Keys. A token alone cannot order: the account must be allowed to use AI agents, and orders follow its limits and approvals.');?>
	</div>
	<div class="form-text">
		<?php echo KText::_('AGENTCOM_SETUP_WEBHOOKS', 'Order events for a platform: add a webhook under Webhooks with the format ACP or UCP, the platform\'s URL, and the order events.');?>
		<?php if ($signatureMode === ConfigboxAgentSignature::MODE_OFF) { ?>
			<?php echo KText::_('AGENTCOM_SETUP_SIG_OFF', 'Agent signatures are not checked.');?>
		<?php } else { ?>
			<?php echo hsc(sprintf(KText::_('AGENTCOM_SETUP_SIG_ON', 'Agent signatures: %s.'), ConfigboxAgentSignature::getModes()[$signatureMode]));?>
		<?php } ?>
	</div>
</div>
