<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewSalesOrders */

// Orders AI agents placed that wait for the store's approval (Settings, Customers' AI Assistants:
// "Orders placed by AI agents are held until you approve them"). Each is a parked quote - it becomes
// the order when it is approved here.
if ($this->onlyAgentOrders) { ?>

	<div <?php echo $this->getViewAttributes();?>>
	<div class="cb-agent-orders mb-3">

		<div class="cb-toolbar">
			<h1 class="cb-title">
				<?php echo KText::_('AGENT_ORDERS_TITLE', 'Agent orders waiting for approval');?>
				<span class="badge align-middle text-bg-warning cb-agent-orders-count<?php echo $this->agentOrders ? '' : ' d-none';?>"><?php echo count($this->agentOrders);?></span>
			</h1>
			<div class="cb-task-buttons">
				<?php if ($this->urlOrders !== '') { ?><a class="btn btn-outline-secondary ajax-target-link cb-agent-orders-to-orders" href="<?php echo $this->urlOrders;?>"><?php echo KText::_('AGENT_ORDERS_TO_ORDERS', 'All orders');?></a><?php } ?>
				<?php if ($this->urlAgentSettings !== '') { ?><a class="btn btn-outline-secondary ajax-target-link cb-agent-orders-settings" href="<?php echo $this->urlAgentSettings;?>"><?php echo KText::_('COMMERCE2_PARTNER_SETTINGS_LINK', 'Settings');?></a><?php } ?>
			</div>
		</div>

		<p class="text-body-secondary cb-agent-orders-intro">
			<?php echo ConfigboxAgentAccess::holdsAgentOrders()
				? KText::_('AGENT_ORDERS_INTRO', 'Orders that customers\' AI agents placed. None of them is an order yet: approve one and it becomes an order, decline it and nothing is ordered. The customer gets your decision by e-mail.')
				: KText::_('AGENT_ORDERS_INTRO_AUTO', 'Your store accepts agent orders automatically now. These are left from when they were held - decide them and the list stays empty.');?>
		</p>

		<?php if (!$this->agentOrders) { ?>
			<div class="card cb-agent-orders-empty">
				<div class="card-body text-body-secondary"><?php echo KText::_('AGENT_ORDERS_EMPTY', 'No agent order is waiting for your approval. New ones show up here.');?></div>
			</div>
		<?php } ?>

		<div class="row g-3">
			<?php foreach ($this->agentOrders as $quote) {
				$qid = (int) $quote->id;
				$projection = Commerce2QuoteService::projectQuote($qid, false);
				$orderedFor = trim((string) $quote->requested_by_name);
				?>
				<div class="col-12">
					<form method="post" action="<?php echo $this->urlDecideAgentOrder;?>" class="card h-100 cb-agent-order-card" data-quote-id="<?php echo $qid;?>">
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="agent_order" value="<?php echo $qid;?>" />
						<div class="card-body">

							<div class="d-flex flex-wrap align-items-baseline gap-2 mb-2">
								<?php if ($this->mayOpenQuotes) { ?>
								<a class="h5 m-0 ajax-target-link cb-agent-order-number" href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=edit&id='.$qid, false);?>"><?php echo hsc($quote->quote_number);?></a>
								<?php } else { ?>
								<span class="h5 m-0 cb-agent-order-number"><?php echo hsc($quote->quote_number);?></span>
								<?php } ?>
								<span class="badge text-bg-warning"><?php echo KText::_('AGENT_ORDER_STATUS_WAITING', 'Waiting for your approval');?></span>
								<span class="fw-semibold ms-auto cb-agent-order-total"><?php echo hsc(ConfigboxCurrencyHelper::getFormattedIn($quote->total_net, $quote->currency));?> <span class="fw-normal text-body-secondary"><?php echo KText::_('AGENT_ORDER_NET', 'net');?></span></span>
							</div>

							<div class="row g-3 small mb-3">
								<div class="col-md-4">
									<div class="text-body-secondary"><?php echo KText::_('AGENT_ORDER_PLACED_BY', 'Placed by the AI agent');?></div>
									<div class="cb-agent-order-agent"><?php echo hsc(ConfigboxAgentAccess::getAgentLabel($quote));?></div>
									<div class="text-body-secondary"><?php echo hsc($quote->store_approval_requested_at ? KenedoTimeHelper::getFormatted($quote->store_approval_requested_at) : '');?></div>
								</div>
								<div class="col-md-4">
									<div class="text-body-secondary"><?php echo KText::_('AGENT_ORDER_FOR', 'Acting for');?></div>
									<div class="cb-agent-order-person"><?php echo hsc($orderedFor !== '' ? $orderedFor : '—');?></div>
									<?php if (!empty($quote->requested_by_email)) { ?><div class="text-body-secondary"><?php echo hsc($quote->requested_by_email);?></div><?php } ?>
								</div>
								<div class="col-md-4">
									<div class="text-body-secondary"><?php echo KText::_('COMMERCE2_DOC_LABEL_CUSTOMER');?></div>
									<div class="cb-agent-order-customer"><?php echo hsc(trim((string) $quote->customer_name) !== '' ? $quote->customer_name : '—');?></div>
									<?php if (trim((string) $quote->customer_reference) !== '') { ?><div><?php echo KText::_('COMMERCE2_QUOTE_LABEL_REFERENCE', 'Reference');?>: <?php echo hsc($quote->customer_reference);?></div><?php } ?>
								</div>
							</div>

							<?php if ($projection && !empty($projection['lines'])) { ?>
								<table class="table table-sm align-middle mb-3 cb-agent-order-lines">
									<tbody>
										<?php foreach ($projection['lines'] as $line) { ?>
											<tr>
												<td class="text-nowrap text-body-secondary"><?php echo hsc(isset($line['quantity']) ? $line['quantity'] : '');?> ×</td>
												<td class="w-100"><?php echo hsc($line['title']);?></td>
												<td class="text-end text-nowrap"><?php echo hsc(isset($line['lineTotalNet']) ? ConfigboxCurrencyHelper::getFormattedIn($line['lineTotalNet'], $quote->currency) : '');?></td>
											</tr>
										<?php } ?>
									</tbody>
								</table>
							<?php } ?>

							<?php if ((string) $quote->approval_status === ConfigboxCommerce2Mandate::APPROVAL_APPROVED) { ?>
								<div class="small text-body-secondary mb-2 cb-agent-order-customer-approved"><?php echo KText::_('AGENT_ORDER_CUSTOMER_APPROVED', 'It was above a limit on the customer\'s side and has been approved there.');?></div>
							<?php } ?>

							<?php if ($this->mayDecideAgentOrders) { ?>
							<label class="form-label mb-1" for="cb-agent-order-note-<?php echo $qid;?>"><?php echo KText::_('AGENT_ORDER_MESSAGE_LABEL', 'Message to the customer');?></label>
							<textarea class="form-control mb-2 cb-agent-order-message" id="cb-agent-order-note-<?php echo $qid;?>" name="decision_note" rows="2" placeholder="<?php echo hsc(KText::_('AGENT_ORDER_MESSAGE_PLACEHOLDER', 'Optional - sent to them with your decision, and shown to the agent'));?>"></textarea>

							<div class="d-flex flex-wrap align-items-center gap-2">
								<button type="submit" name="decision" value="approve" class="btn btn-success cb-agent-order-approve">
									<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
									<?php echo KText::_('AGENT_ORDER_APPROVE', 'Approve - make it an order');?>
								</button>
								<button type="submit" name="decision" value="decline" class="btn btn-outline-danger cb-agent-order-decline">
									<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
									<?php echo KText::_('COMMERCE2_PARTNER_DECLINE', 'Decline');?>
								</button>
							</div>
							<?php } ?>

						</div>
					</form>
				</div>
			<?php } ?>
		</div>

		<script>
			(() => {
				document.querySelectorAll('.cb-agent-order-card').forEach((form) => {
					form.addEventListener('submit', (event) => {
						// Two buttons submit; show which one is working and keep both from a second click.
						// A disabled button does not send its value, so it travels in a hidden field.
						const pressed = event.submitter;
						if (pressed) {
							const hidden = document.createElement('input');
							hidden.type = 'hidden';
							hidden.name = pressed.name;
							hidden.value = pressed.value;
							form.appendChild(hidden);
							pressed.querySelector('.spinner-border')?.classList.remove('d-none');
						}
						form.querySelectorAll('button').forEach((button) => { button.disabled = true; });
					});
				});
			})();
		</script>

	</div>
	</div>

	<?php
	return;
}

// Online payments that have not gone through (yet): no orders, apart from the list (part 'awaitingpayment').
if ($this->onlyProvisionalOrders) {
	$this->renderView('awaitingpayment');
	return;
}

if ($this->provisionalOrders) { ?>
	<div class="alert alert-secondary d-flex flex-wrap align-items-center gap-2 py-2 cb-orders-awaiting-payment">
		<span class="flex-grow-1">
			<?php echo hsc(sprintf(KText::_('ORDERS_AWAITING_PAYMENT_NOTICE', 'Online payments not gone through: %s. They become orders once the money is in.'), count($this->provisionalOrders)));?>
		</span>
		<a class="btn btn-sm btn-outline-secondary ajax-target-link cb-orders-awaiting-payment-open" href="<?php echo $this->urlProvisionalOrders;?>"><?php echo KText::_('AGENT_ORDERS_OPEN', 'Show them');?></a>
	</div>
<?php }

if ($this->agentOrders) { ?>
	<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 py-2 cb-agent-orders-waiting">
		<span class="flex-grow-1">
			<?php echo (count($this->agentOrders) === 1) ? KText::_('AGENT_ORDERS_WAITING_ONE', 'One order placed by an AI agent waits for your approval.') : sprintf(KText::_('AGENT_ORDERS_WAITING_MANY', '%s orders placed by AI agents wait for your approval.'), count($this->agentOrders));?>
		</span>
		<a class="btn btn-sm btn-primary ajax-target-link cb-agent-orders-open" href="<?php echo $this->urlAgentOrders;?>"><?php echo KText::_('AGENT_ORDERS_OPEN', 'Show them');?></a>
	</div>
<?php }

require(KPATH_LISTING_TMPL);
