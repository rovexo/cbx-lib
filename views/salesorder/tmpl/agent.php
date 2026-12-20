<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The AI agent's part in a Commerce order: which one placed it, and the store's approval.
 *
 * Uses $this->record, orderRow, agentFacts, agentEntries.
 *
 * @var $this ConfigboxViewSalesOrder
 */
?>
<div class="card mb-3 cb-doc-card cb-order-by-agent">
	<div class="card-body">
		<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
			<?php echo KenedoViewHelper::getBadgeHtml('info', KText::_('AGENT_DOC_PLACED_BY_AGENT', 'Placed by an AI agent'));?>
			<?php if ($this->agentEntries) { ?>
				<a class="btn btn-sm btn-outline-secondary ms-auto ajax-target-link cb-order-agent-activity" href="<?php echo hsc(KLink::getRoute(ConfigboxAgentLogHelper::getAdminLink(array('ledto' => 'order:'.(int) $this->record->id)), false));?>"><?php echo KText::_('AGENTLOG_WHAT_THE_AGENT_DID', 'What the agent did for this');?> <span class="badge text-bg-secondary"><?php echo (int) $this->agentEntries;?></span></a>
			<?php } ?>
		</div>
		<?php echo ConfigboxCommerceHelper::getDocumentFactsHtml('salesorder', 'agent', $this->agentFacts, $this->orderRow);?>
	</div>
</div>
