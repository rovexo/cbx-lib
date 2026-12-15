<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewPunchoutadmin */

$net = $this->network;
$docBadges = array(
	ConfigboxPunchoutDocuments::STATUS_SENT     => 'text-bg-success',
	ConfigboxPunchoutDocuments::STATUS_PENDING  => 'text-bg-secondary',
	ConfigboxPunchoutDocuments::STATUS_RETRYING => 'text-bg-warning',
	ConfigboxPunchoutDocuments::STATUS_FAILED   => 'text-bg-danger',
);
$docStatuses = array(
	ConfigboxPunchoutDocuments::STATUS_SENT     => KText::_('PUNCHOUT_DOC_STATUS_SENT', 'Sent'),
	ConfigboxPunchoutDocuments::STATUS_PENDING  => KText::_('PUNCHOUT_DOC_STATUS_PENDING', 'Waiting'),
	ConfigboxPunchoutDocuments::STATUS_RETRYING => KText::_('PUNCHOUT_DOC_STATUS_RETRYING', 'Trying again'),
	ConfigboxPunchoutDocuments::STATUS_FAILED   => KText::_('PUNCHOUT_DOC_STATUS_FAILED', 'Not taken'),
);
$requestTypes = array(
	'new'    => KText::_('PUNCHOUT_PO_TYPE_NEW', 'New'),
	'update' => KText::_('PUNCHOUT_PO_TYPE_UPDATE', 'Change'),
	'delete' => KText::_('PUNCHOUT_PO_TYPE_DELETE', 'Cancellation'),
);
$codeBadge = function($code) { $code = (int) $code; return ($code >= 200 && $code < 300) ? 'text-bg-success' : (($code >= 500) ? 'text-bg-danger' : 'text-bg-warning'); };
$time = function($value) { return $value ? KenedoTimeHelper::getFormatted($value) : ''; };
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
		<div class="cb-task-buttons">
			<a class="btn btn-outline-secondary ajax-target-link cb-punchout-systems-link" href="<?php echo hsc($this->urlSystems);?>"><?php echo KText::_('MACHINE_ACCESS_ADMIN_TITLE', 'System accesses');?></a>
		</div>
	</div>

	<p class="text-body-secondary cb-punchout-intro"><?php echo KText::_('PUNCHOUT_ADMIN_INTRO', 'Purchasing systems (SAP Ariba, Coupa, SAP S/4HANA, Oracle, Jaggaer and others) send their users into the shop with PunchOut. The cart goes back to the purchasing system with its prices; the purchase order that follows is checked against that cart and becomes an order here. Order confirmations, ship notices and invoices go back to the purchasing system.');?></p>

	<?php if (!$this->takesOrders) { ?>
		<div class="alert alert-warning cb-punchout-no-orders"><?php echo ConfigboxCommerce2Settings::hostOwnsCheckout()
			? hsc(sprintf(KText::_('PUNCHOUT_ADMIN_NO_ORDERS_HOST', 'Purchase orders from purchasing systems are refused as long as they do not become shop orders. Switch on "%s" in the settings and choose the payment and shipping method there. Carts go back to the purchasing systems as usual.'), KText::_('PUNCHOUT_HOST_ORDERS_LABEL', 'Purchase orders become shop orders')))
			: KText::_('PUNCHOUT_ADMIN_NO_ORDERS', 'Purchase orders from purchasing systems are taken only while the shop\'s own checkout is on (Commerce 2). Carts still go back to the purchasing systems.');?></div>
	<?php } ?>

	<dl class="row small cb-punchout-endpoints">
		<dt class="col-sm-3"><?php echo KText::_('PUNCHOUT_ADMIN_ENDPOINT_CXML', 'cXML (setup, orders, profile)');?></dt>
		<dd class="col-sm-9"><code><?php echo hsc($this->endpointCxml);?></code></dd>
		<dt class="col-sm-3"><?php echo KText::_('PUNCHOUT_ADMIN_ENDPOINT_OCI', 'OCI');?></dt>
		<dd class="col-sm-9"><code><?php echo hsc($this->endpointOci);?></code></dd>
		<dt class="col-sm-3"><?php echo KText::_('PUNCHOUT_ADMIN_ENDPOINT_SECURE_OCI', 'Secure OCI (server to server)');?></dt>
		<dd class="col-sm-9"><code><?php echo hsc($this->endpointSecureOci);?></code></dd>
	</dl>

	<?php // ------------------------------------------------------------------ the network account ?>
	<section class="card mb-4 cb-punchout-network" id="punchout-network">
		<div class="card-body">
			<h2 class="h5 card-title"><?php echo KText::_('PUNCHOUT_ADMIN_NETWORK_TITLE', 'Supplier network account (SAP Ariba)');?>
				<span class="badge <?php echo $net['enabled'] ? 'text-bg-success' : 'text-bg-secondary';?> cb-punchout-network-state"><?php echo $net['enabled'] ? KText::_('PUNCHOUT_ADMIN_ON', 'On') : KText::_('PUNCHOUT_ADMIN_OFF', 'Off');?></span>
			</h2>
			<p class="text-body-secondary small"><?php echo KText::_('PUNCHOUT_ADMIN_NETWORK_INTRO', 'On SAP Business Network (Ariba) your shop is ONE supplier account, and every buyer reaches you through it: the network sends as "AribaNetwork" with the shared secret of your account. Enter your account here, and on each customer\'s PunchOut account below the buyer\'s network ID (ANID) - that is how a request is matched to the customer.');?></p>
			<?php if ($this->mayChange) { ?>
			<form method="post" action="<?php echo hsc($this->urlSaveNetwork);?>" class="cb-punchout-network-form">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<div class="form-check form-switch mb-3">
					<input class="form-check-input" type="checkbox" role="switch" id="punchout-network-enabled" name="enabled" value="1"<?php echo $net['enabled'] ? ' checked="checked"' : '';?> />
					<label class="form-check-label" for="punchout-network-enabled"><?php echo KText::_('PUNCHOUT_ADMIN_NETWORK_ENABLED', 'Take requests through the network');?></label>
				</div>
				<div class="row g-3">
					<div class="col-md-4">
						<label class="form-label" for="punchout-network-anid"><?php echo KText::_('PUNCHOUT_NETWORK_ANID', 'Your network ID (ANID)');?></label>
						<input type="text" class="form-control" id="punchout-network-anid" name="anid" value="<?php echo hsc($net['anid']);?>" placeholder="AN01234567890" />
					</div>
					<div class="col-md-4">
						<label class="form-label" for="punchout-network-sender"><?php echo KText::_('PUNCHOUT_ADMIN_NETWORK_SENDER', 'Sender identity of the network');?></label>
						<input type="text" class="form-control" id="punchout-network-sender" name="sender_identity" value="<?php echo hsc($net['senderIdentity']);?>" />
					</div>
					<div class="col-md-4">
						<label class="form-label" for="punchout-network-secret"><?php echo KText::_('PUNCHOUT_NETWORK_SECRET', 'Shared secret');?></label>
						<input type="password" class="form-control" id="punchout-network-secret" name="secret" value="" autocomplete="new-password" placeholder="<?php echo hsc($net['hasSecret'] ? KText::_('PUNCHOUT_ADMIN_SECRET_KEPT', 'set - leave empty to keep it') : '');?>" />
					</div>
					<div class="col-md-6">
						<label class="form-label" for="punchout-network-order-url"><?php echo KText::_('PUNCHOUT_ADMIN_NETWORK_DOC_URL', 'Where documents go (production)');?></label>
						<input type="url" class="form-control" id="punchout-network-order-url" name="order_url" value="<?php echo hsc($net['orderUrl']);?>" placeholder="https://service.ariba.com/service/transaction/cxml.asp" />
					</div>
					<div class="col-md-6">
						<label class="form-label" for="punchout-network-test-url"><?php echo KText::_('PUNCHOUT_ADMIN_NETWORK_TEST_URL', 'Where documents go (test account)');?></label>
						<input type="url" class="form-control" id="punchout-network-test-url" name="test_url" value="<?php echo hsc($net['testUrl']);?>" />
					</div>
				</div>
				<button type="submit" class="btn btn-primary mt-3 cb-punchout-network-save"><?php echo KText::_('Save');?></button>
			</form>
			<?php } ?>
		</div>
	</section>

	<?php // ------------------------------------------------------------------------ the accounts ?>
	<?php if ($this->newSecret) {
		$secret = $this->newSecret;
		$handOff = $this->handOff; ?>
	<section class="card border-warning mb-4 cb-punchout-secret" id="punchout-secret" data-account-id="<?php echo (int) $secret['id'];?>">
		<div class="card-body">
			<h2 class="h5 card-title"><?php echo ($secret['occasion'] === 'renewed')
				? hsc(sprintf(KText::_('PUNCHOUT_ADMIN_SECRET_RENEWED_TITLE', 'New secret for %s'), $secret['identity']))
				: hsc(sprintf(KText::_('PUNCHOUT_ADMIN_SECRET_CREATED_TITLE', 'PunchOut account %s is set up'), $secret['identity']));?></h2>
			<div class="alert alert-warning d-flex gap-2 align-items-start cb-punchout-secret-warning" role="alert">
				<strong><?php echo KText::_('PUNCHOUT_ADMIN_SECRET_ONCE', 'Copy the secret now. It is shown only this once - the shop keeps no readable copy. If it gets lost, give the account a new secret.');?></strong>
			</div>
			<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
				<span class="fw-semibold"><?php echo KText::_('PUNCHOUT_ADMIN_SECRET_LABEL', 'Secret');?></span>
				<code class="fs-6 px-2 py-1 border rounded user-select-all cb-punchout-secret-value"><?php echo hsc($secret['secret']);?></code>
				<button type="button" class="btn btn-sm btn-outline-secondary cb-api-usage-copy cb-punchout-secret-copy" data-copy="<?php echo hsc($secret['secret']);?>" data-copied="<?php echo hsc(KText::_('API_USAGE_COPIED', 'Copied'));?>"><?php echo KText::_('API_USAGE_COPY', 'Copy');?></button>
			</div>
			<?php if ($secret['occasion'] === 'renewed') { ?>
				<p class="small cb-punchout-secret-overlap"><?php echo $secret['previousUntil']
					? hsc(sprintf(KText::_('PUNCHOUT_ADMIN_SECRET_OLD_UNTIL', 'The old secret keeps working until %s.'), KenedoTimeHelper::getFormatted($secret['previousUntil'])))
					: KText::_('PUNCHOUT_ADMIN_SECRET_OLD_ENDED', 'The old secret no longer works.');?></p>
			<?php } ?>
			<p class="mb-2"><?php echo KText::_('PUNCHOUT_ADMIN_HANDOFF_INTRO', 'Give the customer this for their purchasing system:');?></p>
			<table class="table table-sm align-middle mb-0 cb-punchout-handoff">
				<tbody>
					<tr>
						<th scope="row" class="text-nowrap"><?php echo KText::_('PUNCHOUT_ADMIN_HANDOFF_PROTOCOL', 'Format');?></th>
						<td><?php echo hsc(strtoupper($handOff['protocol']));?></td>
					</tr>
					<tr>
						<th scope="row" class="text-nowrap"><?php echo KText::_('PUNCHOUT_ADMIN_HANDOFF_ADDRESS', 'Address');?></th>
						<td><code class="cb-punchout-handoff-address"><?php echo hsc($handOff['address']);?></code>
							<button type="button" class="btn btn-sm btn-outline-secondary py-0 ms-2 cb-api-usage-copy" data-copy="<?php echo hsc($handOff['address']);?>" data-copied="<?php echo hsc(KText::_('API_USAGE_COPIED', 'Copied'));?>"><?php echo KText::_('API_USAGE_COPY', 'Copy');?></button>
							<?php if (!empty($handOff['secureOciAddress'])) { ?>
								<div class="small text-body-secondary mt-1"><?php echo hsc(sprintf(KText::_('PUNCHOUT_ADMIN_HANDOFF_SECURE_OCI', 'Server to server (secure OCI): %s'), $handOff['secureOciAddress']));?></div>
							<?php } ?>
						</td>
					</tr>
					<?php foreach ($handOff['signIn'] as $field => $value) { ?>
					<tr>
						<th scope="row" class="text-nowrap"><code><?php echo hsc($field);?></code></th>
						<td><?php echo hsc($value);?></td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
			<?php if ($secret['occasion'] === 'created') { ?>
				<p class="small text-body-secondary mt-3 mb-0"><?php echo KText::_('PUNCHOUT_ADMIN_HANDOFF_NEXT', 'Next: open the account below and enter where carts may go back to and, for cXML, where the documents go.');?></p>
			<?php } ?>
		</div>
	</section>
	<?php } ?>

	<section class="mb-4 cb-punchout-accounts" id="punchout-accounts">
		<div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
			<h2 class="h5 mb-0"><?php echo KText::_('PUNCHOUT_ADMIN_ACCOUNTS_TITLE', 'PunchOut accounts');?></h2>
			<?php if ($this->mayChange && $this->canCreate) { ?>
				<button type="button" class="btn btn-primary btn-sm cb-punchout-new-account" data-cb-modal="#punchout-create-modal"><?php echo KText::_('PUNCHOUT_ADMIN_NEW_ACCOUNT', 'New PunchOut account');?></button>
			<?php } ?>
		</div>
		<p class="text-body-secondary small mt-2"><?php echo KText::_('PUNCHOUT_ADMIN_ACCOUNTS_INTRO_2', 'One per purchasing system and customer. Customers usually set one up themselves with a system access. For a customer who does not, make it here with New PunchOut account. Per account you set where carts may go back to, the buyer\'s network ID and where the documents go.');?></p>
		<?php if (!$this->accounts) { ?>
			<p class="text-body-secondary cb-punchout-accounts-empty"><?php echo KText::_('PUNCHOUT_ADMIN_ACCOUNTS_EMPTY', 'No PunchOut account yet.');?></p>
		<?php } ?>
		<?php foreach ($this->accounts as $account) {
			$aid = (int) $account->id;
			$open = ($aid === $this->openAccountId); ?>
			<?php // A disclosure, not a <details>: its chevron and "Show settings" say it opens before anybody
			      // clicks (general.css .cb-disclosure, assets/javascript/disclosure.js). ?>
			<div class="card mb-2 cb-punchout-account" id="punchout-account-<?php echo $aid;?>" data-account-id="<?php echo $aid;?>">
				<h3 class="card-header p-0 m-0 fs-6 fw-normal cb-punchout-account-head">
					<button type="button" class="cb-disclosure cb-punchout-account-toggle" aria-expanded="<?php echo $open ? 'true' : 'false';?>" aria-controls="punchout-account-body-<?php echo $aid;?>">
						<strong class="cb-punchout-account-title"><?php echo hsc($account->title);?></strong>
						<span class="badge text-bg-secondary"><?php echo hsc(strtoupper($account->protocol));?></span>
						<code class="small cb-punchout-account-identity"><?php echo hsc($account->identity);?></code>
						<span class="small text-body-secondary"><?php echo hsc(trim($account->customer_company.' '.$account->customer_email));?></span>
						<?php if (!(int) $account->published) { ?><span class="badge text-bg-secondary"><?php echo KText::_('PUNCHOUT_ADMIN_ACCOUNT_OFF', 'Turned off');?></span><?php } ?>
						<?php if ((string) $account->network_id !== '') { ?><span class="badge text-bg-info cb-punchout-account-anid">ANID <?php echo hsc($account->network_id);?></span><?php } ?>
						<span class="cb-disclosure-hint">
							<span class="cb-disclosure-hint-show"><?php echo KText::_('PUNCHOUT_ADMIN_ACCOUNT_SHOW', 'Show settings');?></span>
							<span class="cb-disclosure-hint-hide"><?php echo KText::_('PUNCHOUT_ADMIN_ACCOUNT_HIDE', 'Hide settings');?></span>
						</span>
					</button>
				</h3>
				<div class="card-body cb-punchout-account-body" id="punchout-account-body-<?php echo $aid;?>"<?php echo $open ? '' : ' hidden="hidden"';?>>
					<form method="post" action="<?php echo hsc($this->urlSaveAccount);?>" class="cb-punchout-account-form">
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="account_id" value="<?php echo $aid;?>" />
						<fieldset class="border-0 p-0 m-0"<?php echo $this->mayChange ? '' : ' disabled="disabled"';?>>
						<div class="row g-3">
							<div class="col-md-6">
								<label class="form-label" for="punchout-prefixes-<?php echo $aid;?>"><?php echo KText::_('PUNCHOUT_FIELD_RETURN_PREFIXES', 'Addresses carts may go to');?></label>
								<textarea class="form-control font-monospace cb-punchout-account-prefixes" rows="2" id="punchout-prefixes-<?php echo $aid;?>" name="return_url_prefixes" placeholder="https://s1.ariba.com/"><?php echo hsc((string) $account->return_url_prefixes);?></textarea>
								<div class="form-text"><?php echo KText::_('PUNCHOUT_ADMIN_PREFIXES_HINT', 'One address beginning per line. Empty: any https address the purchasing system names (HOOK_URL, BrowserFormPost).');?></div>
							</div>
							<div class="col-md-6">
								<label class="form-label" for="punchout-anid-<?php echo $aid;?>"><?php echo KText::_('PUNCHOUT_FIELD_NETWORK_ID', 'Buyer\'s network ID (ANID)');?></label>
								<input type="text" class="form-control cb-punchout-account-network-id" id="punchout-anid-<?php echo $aid;?>" name="network_id" value="<?php echo hsc((string) $account->network_id);?>" />
								<div class="form-text"><?php echo KText::_('PUNCHOUT_ADMIN_ANID_HINT', 'Only through the supplier network: the From identity of this buyer\'s requests.');?></div>
								<?php if ($account->protocol === 'oci') { ?>
									<label class="form-label mt-2" for="punchout-vendor-<?php echo $aid;?>"><?php echo KText::_('PUNCHOUT_FIELD_OCI_VENDOR', 'Your supplier number in the buyer\'s SAP (VENDOR)');?></label>
									<input type="text" class="form-control cb-punchout-account-vendor" id="punchout-vendor-<?php echo $aid;?>" name="oci_vendor_id" value="<?php echo hsc((string) $account->oci_vendor_id);?>" />
								<?php } ?>
							</div>
							<?php if ($account->protocol === 'cxml') { ?>
							<div class="col-md-6">
								<label class="form-label" for="punchout-outbound-<?php echo $aid;?>"><?php echo KText::_('PUNCHOUT_FIELD_OUTBOUND_URL', 'Address for documents');?></label>
								<input type="url" class="form-control cb-punchout-account-outbound-url" id="punchout-outbound-<?php echo $aid;?>" name="outbound_url" value="<?php echo hsc((string) $account->outbound_url);?>" placeholder="https://" />
								<div class="form-text"><?php echo KText::_('PUNCHOUT_ADMIN_OUTBOUND_HINT', 'Where the buyer\'s system takes order confirmations, ship notices and invoices. Empty with a network ID: the network account\'s address.');?></div>
							</div>
							<div class="col-md-3">
								<label class="form-label" for="punchout-outbound-identity-<?php echo $aid;?>"><?php echo KText::_('PUNCHOUT_FIELD_OUTBOUND_IDENTITY', 'Your identity there');?></label>
								<input type="text" class="form-control" id="punchout-outbound-identity-<?php echo $aid;?>" name="outbound_identity" value="<?php echo hsc((string) $account->outbound_identity);?>" />
							</div>
							<div class="col-md-3">
								<label class="form-label" for="punchout-outbound-secret-<?php echo $aid;?>"><?php echo KText::_('PUNCHOUT_FIELD_OUTBOUND_SECRET', 'Shared secret there');?></label>
								<input type="password" class="form-control" id="punchout-outbound-secret-<?php echo $aid;?>" name="outbound_secret" value="" autocomplete="new-password" placeholder="<?php echo hsc($account->has_outbound_secret ? KText::_('PUNCHOUT_ADMIN_SECRET_KEPT', 'set - leave empty to keep it') : '');?>" />
							</div>
							<div class="col-md-6">
								<span class="form-label d-block"><?php echo KText::_('PUNCHOUT_FIELD_OUTBOUND_DOCUMENTS', 'Documents to send');?></span>
								<?php foreach (array(ConfigboxPunchoutDocuments::TYPE_CONFIRMATION, ConfigboxPunchoutDocuments::TYPE_SHIP_NOTICE, ConfigboxPunchoutDocuments::TYPE_INVOICE) as $type) { ?>
									<div class="form-check form-check-inline">
										<input class="form-check-input" type="checkbox" id="punchout-doc-<?php echo $aid.'-'.hsc($type);?>" name="outbound_documents[]" value="<?php echo hsc($type);?>"<?php echo in_array($type, $account->wanted_documents, true) ? ' checked="checked"' : '';?> />
										<label class="form-check-label" for="punchout-doc-<?php echo $aid.'-'.hsc($type);?>"><?php echo hsc($this->documentTypes[$type]);?></label>
									</div>
								<?php } ?>
							</div>
							<?php } ?>
							<div class="col-md-6">
								<div class="form-check mt-md-4">
									<input type="hidden" name="orders_approved_upstream" value="0" />
									<input class="form-check-input" type="checkbox" id="punchout-upstream-<?php echo $aid;?>" name="orders_approved_upstream" value="1"<?php echo ((int) $account->orders_approved_upstream === 1) ? ' checked="checked"' : '';?> />
									<label class="form-check-label" for="punchout-upstream-<?php echo $aid;?>"><?php echo KText::_('PUNCHOUT_FIELD_APPROVED_UPSTREAM', 'Purchase orders are approved in the buyer\'s system');?></label>
								</div>
								<div class="form-text"><?php echo KText::_('PUNCHOUT_ADMIN_UPSTREAM_HINT', 'On: the company\'s limits in this shop do not apply again - the purchasing system ran its own approval. Off: an order above a limit waits for the company\'s approvers here.');?></div>
							</div>
						</div>
						</fieldset>
						<?php if ($this->mayChange) { ?>
						<div class="d-flex gap-2 mt-3">
							<button type="submit" class="btn btn-primary cb-punchout-account-save"><?php echo KText::_('Save');?></button>
						</div>
						<?php } ?>
					</form>
					<?php if ($this->mayChange && $account->protocol === 'cxml') { ?>
					<form method="post" action="<?php echo hsc($this->urlSendTest);?>" class="mt-2 cb-punchout-test-form">
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="account_id" value="<?php echo $aid;?>" />
						<button type="submit" class="btn btn-outline-secondary btn-sm cb-punchout-account-test"><?php echo KText::_('PUNCHOUT_ADMIN_SEND_TEST', 'Send a test document');?></button>
					</form>
					<?php } ?>
					<?php if ((int) $account->published) { ?>
					<div class="border-top mt-3 pt-3 cb-punchout-account-access">
						<?php if ($account->system_access_name !== null) { ?>
							<p class="small text-body-secondary mb-0 cb-punchout-account-of-access"><?php echo hsc(sprintf(KText::_('PUNCHOUT_ADMIN_OF_SYSTEM_ACCESS', 'Set up by the customer with the system access %s. Its secret is changed and the account is ended there, so the customer is told.'), $account->system_access_name));?>
								<a class="ajax-target-link" href="<?php echo hsc($this->urlSystems);?>"><?php echo KText::_('MACHINE_ACCESS_ADMIN_TITLE', 'System accesses');?></a></p>
						<?php } elseif ($this->mayChange) { ?>
							<div class="d-flex flex-wrap gap-2">
								<button type="button" class="btn btn-outline-secondary btn-sm cb-punchout-account-new-secret" data-cb-modal="#punchout-secret-modal" data-account-id="<?php echo $aid;?>" data-account-label="<?php echo hsc($account->title.' ('.$account->identity.')');?>"><?php echo KText::_('PUNCHOUT_ADMIN_NEW_SECRET', 'New secret');?></button>
								<button type="button" class="btn btn-outline-danger btn-sm cb-punchout-account-revoke" data-cb-modal="#punchout-revoke-modal" data-account-id="<?php echo $aid;?>" data-account-label="<?php echo hsc($account->title.' ('.$account->identity.')');?>"><?php echo KText::_('PUNCHOUT_ADMIN_REVOKE', 'Revoke');?></button>
							</div>
						<?php } ?>
					</div>
					<?php } ?>
				</div>
			</div>
		<?php } ?>
	</section>

	<?php // ---------------------------------------------------------------------- purchase orders ?>
	<section class="mb-4 cb-punchout-requests" id="punchout-requests">
		<h2 class="h5"><?php echo KText::_('PUNCHOUT_ADMIN_REQUESTS_TITLE', 'Purchase orders received');?></h2>
		<?php if (!$this->requests) { ?>
			<p class="text-body-secondary cb-punchout-requests-empty"><?php echo KText::_('PUNCHOUT_ADMIN_REQUESTS_EMPTY', 'No purchase order has come in yet.');?></p>
		<?php } else { ?>
		<div class="table-responsive">
			<table class="table table-sm align-middle cb-punchout-requests-table">
				<thead><tr>
					<th><?php echo KText::_('PUNCHOUT_ADMIN_COL_RECEIVED', 'Received');?></th>
					<th><?php echo KText::_('PUNCHOUT_ADMIN_COL_ACCOUNT', 'Account');?></th>
					<th><?php echo KText::_('PUNCHOUT_ADMIN_COL_PO', 'Purchase order');?></th>
					<th><?php echo KText::_('PUNCHOUT_ADMIN_COL_ANSWER', 'Answer');?></th>
					<th><?php echo KText::_('PUNCHOUT_ADMIN_COL_ORDER', 'Order');?></th>
				</tr></thead>
				<tbody>
				<?php foreach ($this->requests as $request) { ?>
					<tr class="cb-punchout-request-row" data-request-id="<?php echo (int) $request->id;?>">
						<td class="small text-nowrap"><?php echo hsc($time($request->received_at));?></td>
						<td class="small"><?php echo hsc((string) $request->account_title);?></td>
						<td><strong><?php echo hsc((string) $request->order_ref);?></strong> <span class="small text-body-secondary"><?php echo hsc(isset($requestTypes[$request->request_type]) ? $requestTypes[$request->request_type] : $request->request_type);?></span></td>
						<td><span class="badge <?php echo $codeBadge($request->status_code);?> cb-punchout-request-code"><?php echo (int) $request->status_code;?></span> <span class="small"><?php echo hsc((string) $request->message);?></span></td>
						<td class="small"><?php echo $request->order_id ? '#'.(int) $request->order_id : '–';?></td>
					</tr>
				<?php } ?>
				</tbody>
			</table>
		</div>
		<?php } ?>
	</section>

	<?php // ------------------------------------------------------------------- documents sent back ?>
	<section class="mb-4 cb-punchout-documents" id="punchout-documents">
		<h2 class="h5"><?php echo KText::_('PUNCHOUT_ADMIN_DOCUMENTS_TITLE', 'Documents sent to purchasing systems');?></h2>
		<p class="text-body-secondary small"><?php echo KText::_('PUNCHOUT_ADMIN_DOCUMENTS_INTRO', 'A document the purchasing system does not take is tried again: after 1 minute, 5 minutes, 30 minutes, 2 hours, 6 hours and a day. A refusal (4xx) is not tried again by itself.');?></p>
		<?php if (!$this->documents) { ?>
			<p class="text-body-secondary cb-punchout-documents-empty"><?php echo KText::_('PUNCHOUT_ADMIN_DOCUMENTS_EMPTY', 'No document has been sent yet.');?></p>
		<?php } else { ?>
		<div class="table-responsive">
			<table class="table table-sm align-middle cb-punchout-documents-table">
				<thead><tr>
					<th><?php echo KText::_('PUNCHOUT_ADMIN_COL_CREATED', 'Created');?></th>
					<th><?php echo KText::_('PUNCHOUT_ADMIN_COL_ACCOUNT', 'Account');?></th>
					<th><?php echo KText::_('PUNCHOUT_ADMIN_COL_DOCUMENT', 'Document');?></th>
					<th><?php echo KText::_('PUNCHOUT_ADMIN_COL_ORDER', 'Order');?></th>
					<th><?php echo KText::_('PUNCHOUT_ADMIN_COL_STATUS', 'Status');?></th>
					<th><?php echo KText::_('PUNCHOUT_ADMIN_COL_RESPONSE', 'Last answer');?></th>
					<th></th>
				</tr></thead>
				<tbody>
				<?php foreach ($this->documents as $doc) { ?>
					<tr class="cb-punchout-document-row" data-document-id="<?php echo (int) $doc->id;?>" data-status="<?php echo hsc($doc->status);?>">
						<td class="small text-nowrap"><?php echo hsc($time($doc->created_at));?></td>
						<td class="small"><?php echo hsc((string) $doc->account_title);?></td>
						<td><?php echo hsc(isset($this->documentTypes[$doc->document_type]) ? $this->documentTypes[$doc->document_type] : $doc->document_type);?><?php echo ($doc->occasion === 'reject') ? ' <span class="small text-body-secondary">('.KText::_('PUNCHOUT_DOC_REJECT', 'rejection').')</span>' : '';?></td>
						<td class="small"><?php echo $doc->order_number ? hsc($doc->order_number) : ($doc->order_id ? '#'.(int) $doc->order_id : '–');?></td>
						<td>
							<span class="badge <?php echo hsc(isset($docBadges[$doc->status]) ? $docBadges[$doc->status] : 'text-bg-secondary');?> cb-punchout-document-status"><?php echo hsc(isset($docStatuses[$doc->status]) ? $docStatuses[$doc->status] : $doc->status);?></span>
							<div class="small text-body-secondary"><?php echo sprintf(KText::_('PUNCHOUT_ADMIN_ATTEMPTS', 'Attempts: %s'), (int) $doc->attempts);?><?php echo ($doc->status === ConfigboxPunchoutDocuments::STATUS_RETRYING && $doc->next_attempt_at) ? ' · '.KText::_('PUNCHOUT_ADMIN_NEXT', 'next').' '.hsc($time($doc->next_attempt_at)) : '';?></div>
						</td>
						<td class="small"><?php echo $doc->http_status ? 'HTTP '.(int) $doc->http_status : '';?><?php echo $doc->cxml_status ? ' · cXML '.(int) $doc->cxml_status : '';?><?php if ((string) $doc->response_excerpt !== '') { ?><div class="text-body-secondary cb-punchout-document-response"><?php echo hsc(mb_strimwidth((string) $doc->response_excerpt, 0, 160, '…'));?></div><?php } ?></td>
						<td class="text-end">
							<?php if ($this->mayChange && $doc->status !== ConfigboxPunchoutDocuments::STATUS_SENT) { ?>
								<form method="post" action="<?php echo hsc($this->urlRetry);?>" class="cb-punchout-retry-form">
									<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
									<input type="hidden" name="document_id" value="<?php echo (int) $doc->id;?>" />
									<button type="submit" class="btn btn-sm btn-outline-primary cb-punchout-document-retry"><?php echo KText::_('PUNCHOUT_ADMIN_RETRY', 'Send again');?></button>
								</form>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
				</tbody>
			</table>
		</div>
		<?php } ?>
	</section>

	<?php if ($this->mayChange) { ?>
	<?php // The dialogs. configbox/punchoutAdmin opens them; each is a plain form that posts. ?>
	<?php if ($this->canCreate) { ?>
	<div class="modal cb-modal cb-punchout-modal" id="punchout-create-modal" tabindex="-1" aria-labelledby="punchout-create-title" aria-hidden="true">
		<div class="modal-dialog modal-dialog-centered">
			<form method="post" action="<?php echo hsc($this->urlCreateAccount);?>" class="modal-content cb-punchout-create-form">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<div class="modal-header">
					<h5 class="modal-title" id="punchout-create-title"><?php echo KText::_('PUNCHOUT_ADMIN_NEW_ACCOUNT', 'New PunchOut account');?></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('Cancel'));?>"></button>
				</div>
				<div class="modal-body">
					<div class="mb-3">
						<label class="form-label" for="punchout-create-customer"><?php echo KText::_('PUNCHOUT_FIELD_CUSTOMER', 'Customer');?></label>
						<select class="form-select cb-punchout-create-customer" id="punchout-create-customer" name="cb_user_id" required="required" data-picker-search-url="<?php echo hsc($this->urlSearchCustomers);?>" data-picker-min-chars="0" placeholder="<?php echo hsc(KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address'));?>">
							<option value=""></option>
						</select>
						<div class="form-text"><?php echo KText::_('PUNCHOUT_FIELD_CUSTOMER_HINT', 'Whoever arrives through the account shops as this customer, at this customer\'s prices.');?></div>
					</div>
					<div class="mb-3" role="radiogroup" aria-labelledby="punchout-create-protocol-label">
						<span class="form-label d-block" id="punchout-create-protocol-label"><?php echo KText::_('PUNCHOUT_FIELD_PROTOCOL', 'What the purchasing system speaks');?></span>
						<div class="form-check">
							<input class="form-check-input" type="radio" name="protocol" id="punchout-create-oci" value="oci" checked="checked" />
							<label class="form-check-label" for="punchout-create-oci"><?php echo KText::_('PUNCHOUT_PROTOCOL_OCI_LABEL', 'OCI - SAP SRM, SAP S/4HANA and others');?></label>
						</div>
						<div class="form-check">
							<input class="form-check-input" type="radio" name="protocol" id="punchout-create-cxml" value="cxml" />
							<label class="form-check-label" for="punchout-create-cxml"><?php echo KText::_('PUNCHOUT_PROTOCOL_CXML_LABEL', 'cXML - SAP Ariba, Coupa, Oracle, Jaggaer and others');?></label>
						</div>
					</div>
					<div class="mb-3">
						<label class="form-label" for="punchout-create-identity"><?php echo KText::_('PUNCHOUT_FIELD_IDENTITY', 'Identity');?></label>
						<input type="text" class="form-control font-monospace cb-punchout-create-identity" id="punchout-create-identity" name="identity" required="required" maxlength="190" autocomplete="off" />
						<div class="form-text"><?php echo KText::_('PUNCHOUT_FIELD_IDENTITY_HINT', 'What the purchasing system signs in as: the user name (OCI) or the sender identity (cXML). Agree on it with the customer.');?></div>
					</div>
					<div class="mb-0">
						<label class="form-label" for="punchout-create-title-field"><?php echo KText::_('PUNCHOUT_FIELD_TITLE', 'Name');?></label>
						<input type="text" class="form-control cb-punchout-create-title" id="punchout-create-title-field" name="title" maxlength="190" placeholder="<?php echo hsc(KText::_('PUNCHOUT_FIELD_TITLE_PLACEHOLDER', 'e.g. ACME Ariba'));?>" />
						<div class="form-text"><?php echo KText::_('PUNCHOUT_FIELD_TITLE_HINT', 'For your own list. Empty: the identity.');?></div>
					</div>
					<p class="small text-body-secondary mt-3 mb-0"><?php echo KText::_('PUNCHOUT_ADMIN_CREATE_SECRET_NOTE', 'The shop makes the secret and shows it once, with what to give the customer.');?></p>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo KText::_('Cancel');?></button>
					<button type="submit" class="btn btn-primary cb-punchout-create-submit" data-busy-label="<?php echo hsc(KText::_('PUNCHOUT_ADMIN_BUSY', 'One moment...'));?>"><?php echo KText::_('PUNCHOUT_ADMIN_CREATE', 'Set up the account');?></button>
				</div>
			</form>
		</div>
	</div>
	<?php } ?>

	<div class="modal cb-modal cb-punchout-modal" id="punchout-revoke-modal" tabindex="-1" aria-labelledby="punchout-revoke-title" aria-hidden="true">
		<div class="modal-dialog modal-dialog-centered">
			<form method="post" action="<?php echo hsc($this->urlRevokeAccount);?>" class="modal-content cb-punchout-revoke-form">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<input type="hidden" name="account_id" value="" class="cb-punchout-modal-account-id" />
				<div class="modal-header">
					<h5 class="modal-title" id="punchout-revoke-title"><?php echo KText::_('PUNCHOUT_ADMIN_REVOKE_TITLE', 'Revoke the PunchOut account?');?></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('Cancel'));?>"></button>
				</div>
				<div class="modal-body">
					<p class="fw-semibold cb-punchout-modal-account-label"></p>
					<p class="mb-0"><?php echo KText::_('PUNCHOUT_ADMIN_REVOKE_TEXT', 'The purchasing system can no longer sign in with this account, and this cannot be undone - for the customer to use PunchOut again, set up a new account. Its purchase orders and documents stay.');?></p>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo KText::_('Cancel');?></button>
					<button type="submit" class="btn btn-danger cb-punchout-revoke-submit" data-busy-label="<?php echo hsc(KText::_('PUNCHOUT_ADMIN_BUSY', 'One moment...'));?>"><?php echo KText::_('PUNCHOUT_ADMIN_REVOKE', 'Revoke');?></button>
				</div>
			</form>
		</div>
	</div>

	<div class="modal cb-modal cb-punchout-modal" id="punchout-secret-modal" tabindex="-1" aria-labelledby="punchout-secret-title" aria-hidden="true">
		<div class="modal-dialog modal-dialog-centered">
			<form method="post" action="<?php echo hsc($this->urlNewSecret);?>" class="modal-content cb-punchout-new-secret-form">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<input type="hidden" name="account_id" value="" class="cb-punchout-modal-account-id" />
				<div class="modal-header">
					<h5 class="modal-title" id="punchout-secret-title"><?php echo KText::_('PUNCHOUT_ADMIN_NEW_SECRET_TITLE', 'Give the account a new secret?');?></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('Cancel'));?>"></button>
				</div>
				<div class="modal-body">
					<p class="fw-semibold cb-punchout-modal-account-label"></p>
					<p><?php echo KText::_('PUNCHOUT_ADMIN_NEW_SECRET_TEXT', 'The shop makes a new secret and shows it once. The customer enters it in their purchasing system.');?></p>
					<label class="form-label" for="punchout-secret-overlap"><?php echo KText::_('PUNCHOUT_FIELD_OVERLAP', 'The old secret keeps working');?></label>
					<select class="form-select cb-punchout-secret-overlap-select" id="punchout-secret-overlap" name="overlap">
						<?php foreach ($this->overlapChoices as $hours) { ?>
							<option value="<?php echo (int) $hours * 3600;?>"<?php echo ($hours === 24) ? ' selected="selected"' : '';?>><?php echo ($hours === 0)
								? KText::_('PUNCHOUT_OVERLAP_NONE', 'No - it stops working now')
								: hsc(($hours === 1) ? KText::_('PUNCHOUT_OVERLAP_ONE_HOUR', 'for one more hour') : (($hours === 24) ? KText::_('PUNCHOUT_OVERLAP_ONE_DAY', 'for one more day') : sprintf(KText::_('PUNCHOUT_OVERLAP_DAYS', 'for %s more days'), $hours / 24)));?></option>
						<?php } ?>
					</select>
					<div class="form-text"><?php echo KText::_('PUNCHOUT_FIELD_OVERLAP_HINT', 'So the purchasing system can be switched over without a gap. Choose No if the old secret got into the wrong hands.');?></div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo KText::_('Cancel');?></button>
					<button type="submit" class="btn btn-primary cb-punchout-new-secret-submit" data-busy-label="<?php echo hsc(KText::_('PUNCHOUT_ADMIN_BUSY', 'One moment...'));?>"><?php echo KText::_('PUNCHOUT_ADMIN_NEW_SECRET', 'New secret');?></button>
				</div>
			</form>
		</div>
	</div>
	<?php } ?>

</div>
