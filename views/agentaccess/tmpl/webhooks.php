<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAgentaccess */

// "Webhooks" in the AI agents tab (ConfigboxCustomerWebhooks): the person's webhooks with their state
// and delivery log, the button that opens the form for a new one, and how a receiver checks a delivery.
// Loaded from content.php with renderView('webhooks'), so a store overrides it in
// customization/templates/agentaccess/webhooks.php. The developer reference it links to is $this->webhookDocsUrl
// (view webhookdocs); the receiver samples come from ConfigboxCustomerWebhookDocs::getSample().
if (!$this->showWebhooks) {
	return;
}

$hookRefused = $this->webhookRefusal;
$hookIssues = (isset($hookRefused['issues']) && is_array($hookRefused['issues'])) ? $hookRefused['issues'] : array();
$hookValues = (isset($hookRefused['values']) && is_array($hookRefused['values'])) ? $hookRefused['values'] : array('url' => '', 'title' => '', 'events' => array());
$hookChosen = isset($hookValues['events']) ? (array) $hookValues['events'] : array();
$eventLabel = function ($key) {
	return isset($this->webhookEvents[$key]) ? $this->webhookEvents[$key]['label'] : (($key === ConfigboxWebhookEvents::TEST) ? KText::_('CWH_EVT_TEST', 'Test event') : $key);
};
$when = function ($value) {
	return $value ? KenedoTimeHelper::getFormatted($value) : '';
};
$eventGroups = array();
foreach ($this->webhookEvents as $key => $event) {
	$eventGroups[$event['group']][$key] = $event;
}
$atMax = (count($this->webhooks) >= $this->webhookMax);
?>
<section class="cb-card c2p-card c2p-agent-webhooks" id="agent-access-webhooks">
	<div class="c2p-card-head">
		<h2><?php echo KText::_('CWH_TITLE', 'Webhooks');?> <?php if ($this->webhooks) { ?><span class="cb-badge cb-badge-quiet c2p-badge c2p-agent-count webhook-count"><?php echo count($this->webhooks);?></span><?php } ?></h2>
		<?php if ($this->webhookDocsUrl !== '') { ?>
			<a class="cb-btn cb-btn-sm cb-btn-outline c2p-webhook-docs-link webhook-docs-link" href="<?php echo hsc($this->webhookDocsUrl);?>" target="_blank" rel="noopener"><?php echo KText::_('CWH_DOCS_LINK', 'Documentation for developers');?></a>
		<?php } ?>
	</div>
	<p class="c2p-muted c2p-webhooks-intro"><?php echo KText::_('CWH_INTRO', 'Your software hears from us at once when something happens to your quotes and orders - no need to ask every few minutes. We send each event as a signed message to an address of yours. It carries what you see here in your account, nothing more.');?></p>

	<?php if (!$this->mayWebhooks && $this->webhooks) { ?>
		<p class="c2p-agent-paused webhooks-unavailable"><?php echo KText::_('CWH_UNAVAILABLE', 'Webhooks are not available for your account at the moment, so nothing is sent to these. You can still delete them.');?></p>
	<?php } ?>

	<?php if ($this->webhookCreated) { ?>
		<div class="c2p-status c2p-api-key-issued c2p-webhook-created" id="webhook-created">
			<strong><?php echo KText::_('CWH_SECRET_SHOWN_ONCE', 'Your webhook is set up. This is its signing secret - copy it now, it is not shown again.');?></strong>
			<div class="c2p-agent-address">
				<input type="text" readonly="readonly" class="webhook-secret" value="<?php echo hsc($this->webhookCreated['secret']);?>" aria-label="<?php echo hsc(KText::_('CWH_SECRET_LABEL', 'Signing secret'));?>" />
				<button type="button" class="cb-btn cb-btn-primary button-agent-access-copy" data-copied="<?php echo hsc(KText::_('AGENT_PAGE_COPIED', 'Copied'));?>"><?php echo KText::_('AGENT_PAGE_COPY', 'Copy');?></button>
			</div>
			<p class="c2p-muted"><?php echo sprintf(hsc(KText::_('CWH_SECRET_USE', 'Your receiver uses it to check that a message comes from us: see %s below. Then send the test event to try it.')), '<a '.$this->getSectionLinkAttributes('webhook-help').'>'.hsc(KText::_('CWH_HELP_TITLE', 'How your receiver checks a delivery')).'</a>');?></p>
			<?php if ($this->webhookDocsUrl !== '') { ?><p class="c2p-muted c2p-webhook-docs-hint"><?php echo KText::_('CWH_DOCS_HINT', 'For your developers: every event, field and header, and what the receiver answers.');?> <a class="webhook-docs-link" href="<?php echo hsc($this->webhookDocsUrl);?>" target="_blank" rel="noopener"><?php echo KText::_('CWH_DOCS_LINK', 'Documentation for developers');?></a></p><?php } ?>
		</div>
	<?php } ?>

	<?php if ($this->webhooks) { ?>
		<div class="c2p-webhook-list">
		<?php foreach ($this->webhooks as $hook) {
			$hid = (int) $hook->id;
			$active = ((int) $hook->is_active === 1);
			$test = ($this->webhookTest && (int) $this->webhookTest['id'] === $hid) ? $this->webhookTest : null;
			$waiting = 0;
			foreach ($hook->log as $delivery) {
				if (in_array((string) $delivery->status, array(ConfigboxWebhookHelper::STATUS_PENDING, ConfigboxWebhookHelper::STATUS_FAILED), true)) {
					$waiting++;
				}
			}
			?>
			<article class="c2p-webhook webhook-item <?php echo $active ? 'is-active' : 'is-paused';?>" data-webhook-id="<?php echo $hid;?>">

				<div class="c2p-webhook-head">
					<div class="c2p-webhook-main">
						<div class="c2p-agent-connection-title">
							<h3 class="webhook-name"><?php echo hsc($hook->title);?></h3>
							<?php if ($active) { ?>
								<span class="cb-badge cb-badge-strong c2p-badge webhook-state"><?php echo KText::_('CWH_STATE_ACTIVE', 'Active');?></span>
							<?php } else { ?>
								<span class="cb-badge c2p-badge webhook-state"><?php echo KText::_('CWH_STATE_PAUSED', 'Paused');?></span>
							<?php } ?>
						</div>
						<div class="c2p-webhook-url webhook-url"><code><?php echo hsc($hook->url);?></code></div>
						<div class="c2p-muted c2p-webhook-meta">
							<span class="webhook-last"><?php echo KText::_('CWH_LAST_DELIVERY', 'Last delivery');?>:
								<?php if (!$hook->last_delivery_at) { ?>
									<?php echo KText::_('CWH_LAST_NONE', 'none yet');?>
								<?php } elseif ((string) $hook->last_delivery_status === ConfigboxWebhookHelper::STATUS_OK) { ?>
									<span class="c2p-webhook-ok"><?php echo hsc(sprintf(KText::_('CWH_LAST_OK', 'delivered %s'), $when($hook->last_delivery_at)));?></span>
								<?php } else { ?>
									<span class="c2p-webhook-failed"><?php echo hsc(sprintf(KText::_('CWH_LAST_FAILED', 'failed %s'), $when($hook->last_delivery_at)));?></span>
								<?php } ?>
							</span>
							<?php if ($waiting) { ?> · <span class="webhook-waiting"><?php echo hsc(sprintf(KText::_('CWH_WAITING', '%s waiting to be sent'), $waiting));?></span><?php } ?>
						</div>
					</div>

					<div class="c2p-webhook-actions">
						<?php if ($this->mayWebhooks) { ?>
							<form method="post" action="<?php echo hsc($this->urlTestWebhook);?>" class="c2p-inline-form webhook-test-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('webhook-test-'.$hid);?>>
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<input type="hidden" name="webhook_id" value="<?php echo $hid;?>" />
								<button type="submit" class="cb-btn cb-btn-sm cb-btn-outline button-webhook-test">
									<?php echo KText::_('CWH_SEND_TEST', 'Send test event');?>
								</button>
							</form>
						<?php } ?>
						<?php if ($active) { ?>
							<form method="post" action="<?php echo hsc($this->urlPauseWebhook);?>" class="c2p-inline-form webhook-pause-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('webhook-pause-'.$hid);?>>
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<input type="hidden" name="webhook_id" value="<?php echo $hid;?>" />
								<button type="submit" class="cb-btn cb-btn-sm cb-btn-outline button-webhook-pause">
									<?php echo KText::_('CWH_PAUSE', 'Pause');?>
								</button>
							</form>
						<?php } elseif ($this->mayWebhooks && (string) $hook->paused_by !== ConfigboxCustomerWebhooks::PAUSED_STORE) { ?>
							<form method="post" action="<?php echo hsc($this->urlResumeWebhook);?>" class="c2p-inline-form webhook-resume-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('webhook-resume-'.$hid);?>>
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<input type="hidden" name="webhook_id" value="<?php echo $hid;?>" />
								<button type="submit" class="cb-btn cb-btn-sm cb-btn-primary button-webhook-resume">
									<?php echo KText::_('CWH_RESUME', 'Switch on again');?>
								</button>
							</form>
						<?php } ?>
						<form method="post" action="<?php echo hsc($this->urlDeleteWebhook);?>" class="c2p-inline-form webhook-delete-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('webhook-delete-'.$hid, KText::_('CWH_DELETE_CONFIRM', 'Delete this webhook? Nothing more is sent to it, and its delivery log goes too.'));?>>
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
							<input type="hidden" name="webhook_id" value="<?php echo $hid;?>" />
							<button type="submit" class="cb-btn cb-btn-sm cb-btn-outline cb-btn-danger button-webhook-delete">
								<?php echo KText::_('CWH_DELETE', 'Delete');?>
							</button>
						</form>
					</div>
				</div>

				<?php if (!$active) { ?>
					<p class="c2p-webhook-notice webhook-paused-note webhook-paused-<?php echo hsc((string) $hook->paused_by);?>"><?php
						if ((string) $hook->paused_by === ConfigboxCustomerWebhooks::PAUSED_AUTO) {
							echo hsc(sprintf(KText::_('CWH_PAUSED_AUTO', 'We paused it on %s because your receiver did not take %s deliveries in a row. Fix the receiver, send the test event, then switch it on again - what waited is sent then.'), $when($hook->paused_at), ConfigboxCustomerWebhooks::PAUSE_AFTER_FAILURES));
						}
						elseif ((string) $hook->paused_by === ConfigboxCustomerWebhooks::PAUSED_STORE) {
							echo KText::_('CWH_PAUSED_STORE', 'We paused this webhook. Please contact us to switch it on again.');
						}
						else {
							echo hsc(sprintf(KText::_('CWH_PAUSED_OWNER_HELD', 'You paused it. Events are kept for it for %s days and sent once you switch it on again.'), ConfigboxCustomerWebhooks::getHoldDays()));
						}
					?></p>
				<?php } ?>

				<?php if ($test) { ?>
					<p class="c2p-webhook-notice webhook-test-result <?php echo $test['ok'] ? 'is-ok' : 'is-failed';?>" role="status"><?php echo hsc($test['message']);?><?php if (!$test['ok'] && trim((string) $test['excerpt']) !== '') { ?> <span class="c2p-muted">(<?php echo hsc(mb_substr((string) $test['excerpt'], 0, 160));?>)</span><?php } ?></p>
				<?php } ?>

				<details class="c2p-agent-fold webhook-events">
					<summary><?php echo hsc(sprintf(KText::_('CWH_EVENTS_COUNT', 'Events it gets (%s)'), count($hook->event_keys)));?></summary>
					<ul>
						<?php foreach ($hook->event_keys as $key) { ?>
							<li><?php echo hsc($eventLabel($key));?> <code class="c2p-muted"><?php echo hsc($key);?></code></li>
						<?php } ?>
					</ul>
				</details>

				<details class="c2p-agent-fold webhook-log">
					<summary><?php echo hsc(sprintf(KText::_('CWH_LOG_TITLE', 'Delivery log (%s)'), count($hook->log)));?></summary>
					<?php if (!$hook->log) { ?>
						<p class="c2p-muted webhook-log-empty"><?php echo KText::_('CWH_LOG_EMPTY', 'Nothing sent yet. Send the test event to try it.');?></p>
					<?php } else { ?>
						<div class="table-responsive">
						<table class="table table-sm align-middle c2p-webhook-log-table">
							<thead>
								<tr>
									<th scope="col"><?php echo KText::_('CWH_LOG_TIME', 'Time');?></th>
									<th scope="col"><?php echo KText::_('CWH_LOG_EVENT', 'Event');?></th>
									<th scope="col"><?php echo KText::_('CWH_LOG_ANSWER', 'Answer');?></th>
									<th scope="col"><?php echo KText::_('CWH_LOG_STATE', 'State');?></th>
								</tr>
							</thead>
							<tbody>
							<?php foreach ($hook->log as $delivery) {
								$status = (string) $delivery->status;
								?>
								<tr class="webhook-log-row webhook-log-<?php echo hsc($status);?>">
									<td><?php echo hsc($when($delivery->last_attempt_at ?: $delivery->created_at));?></td>
									<td><?php echo hsc($eventLabel((string) $delivery->event));?></td>
									<td class="webhook-log-http"><?php echo ($delivery->response_status !== null) ? 'HTTP '.(int) $delivery->response_status : (((int) $delivery->attempts > 0) ? KText::_('CWH_NO_ANSWER', 'no answer') : '');?></td>
									<td class="webhook-log-state"><?php
										if ($status === ConfigboxWebhookHelper::STATUS_OK) {
											echo '<span class="c2p-webhook-ok">'.KText::_('CWH_LOG_DELIVERED', 'Delivered').'</span>';
										}
										elseif ($status === ConfigboxWebhookHelper::STATUS_EXPIRED) {
											echo '<span class="c2p-webhook-failed">'.hsc(sprintf(KText::_('CWH_LOG_EXPIRED', 'Not sent - waited more than %s days'), ConfigboxCustomerWebhooks::getHoldDays())).'</span>';
										}
										elseif ($status === ConfigboxWebhookHelper::STATUS_DEAD) {
											echo '<span class="c2p-webhook-failed">'.hsc(sprintf(KText::_('CWH_LOG_DEAD', 'Given up after %s tries'), (int) $delivery->attempts)).'</span>';
										}
										elseif ($status === ConfigboxWebhookHelper::STATUS_FAILED) {
											echo '<span class="c2p-webhook-failed">'.hsc($active
												? sprintf(KText::_('CWH_LOG_RETRY', 'Failed, try %s - next try %s'), (int) $delivery->attempts, $when($delivery->next_attempt_at))
												: sprintf(KText::_('CWH_LOG_RETRY_PAUSED', 'Failed, try %s - waits while paused'), (int) $delivery->attempts)).'</span>';
										}
										else {
											echo hsc($active ? KText::_('CWH_LOG_PENDING', 'Waiting to be sent') : KText::_('CWH_LOG_PENDING_PAUSED', 'Waits while paused'));
										}
									?></td>
								</tr>
							<?php } ?>
							</tbody>
						</table>
						</div>
					<?php } ?>
				</details>

			</article>
		<?php } ?>
		</div>
	<?php } else { ?>
		<p class="c2p-empty webhooks-none"><?php echo KText::_('CWH_NONE', 'No webhook yet.');?></p>
	<?php } ?>

	<?php if ($this->mayWebhooks) { ?>
		<?php if ($atMax) { ?>
			<p class="c2p-muted webhooks-at-max"><?php echo hsc(sprintf(KText::_('CWH_AT_MAX', 'You have %s webhooks, the most we allow. Delete one to add another.'), $this->webhookMax));?></p>
		<?php } else { ?>
		<?php // Like "New API key": a button that opens the form; open again when a plain (non-script) post came back refused. ?>
		<details class="c2p-agent-fold c2p-panel-toggle webhook-new"<?php echo !empty($hookRefused) ? ' open="open"' : '';?>>
			<summary class="cb-btn cb-btn-outline webhook-new-toggle"><?php echo KText::_('CWH_NEW', 'New webhook');?></summary>
			<form method="post" action="<?php echo hsc($this->urlCreateWebhook);?>" class="c2p-form webhook-create-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('webhook-create');?> id="webhook-create">
				<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<div class="c2p-grid">
					<div class="c2p-field c2p-col-8<?php echo isset($hookIssues['webhook_url']) ? ' is-invalid' : '';?>">
						<label for="webhook-url"><?php echo KText::_('CWH_FIELD_URL', 'Address of your receiver');?> <span class="c2p-required" aria-hidden="true">*</span></label>
						<input type="url" id="webhook-url" name="webhook_url" maxlength="2000" required="required" inputmode="url" value="<?php echo hsc((string) ($hookValues['url'] ?? ''));?>" placeholder="https://erp.example.com/hooks/shop" data-msg-required="<?php echo hsc(KText::_('CWH_URL_HTTPS', 'Please enter a complete address that starts with https://.'));?>"<?php echo isset($hookIssues['webhook_url']) ? ' aria-invalid="true"' : '';?> />
						<?php if (isset($hookIssues['webhook_url'])) { ?><div class="c2p-field-error"><?php echo hsc($hookIssues['webhook_url']);?></div><?php } ?>
						<span class="c2p-field-hint"><?php echo KText::_('CWH_FIELD_URL_HINT', 'https only, and reachable from the internet.');?></span>
					</div>
					<div class="c2p-field c2p-col-4<?php echo isset($hookIssues['webhook_name']) ? ' is-invalid' : '';?>">
						<label for="webhook-name"><?php echo KText::_('CWH_FIELD_NAME', 'Name');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
						<input type="text" id="webhook-name" name="webhook_name" maxlength="100" value="<?php echo hsc((string) ($hookValues['title'] ?? ''));?>" placeholder="<?php echo hsc(KText::_('CWH_FIELD_NAME_PLACEHOLDER', 'For example: ERP orders'));?>" />
						<?php if (isset($hookIssues['webhook_name'])) { ?><div class="c2p-field-error"><?php echo hsc($hookIssues['webhook_name']);?></div><?php } ?>
					</div>
					<fieldset class="c2p-col-12 webhook-event-choices<?php echo isset($hookIssues['webhook_events[]']) ? ' is-invalid' : '';?>">
						<legend><?php echo KText::_('CWH_FIELD_EVENTS', 'What your software is told about');?> <span class="c2p-required" aria-hidden="true">*</span></legend>
						<div class="c2p-webhook-groups">
						<?php foreach ($eventGroups as $group => $events) { ?>
							<div class="c2p-webhook-group">
								<strong class="c2p-webhook-group-title"><?php echo hsc($group);?></strong>
								<?php foreach ($events as $key => $event) {
									$fieldId = 'webhook-event-'.str_replace(array('.', '_'), '-', $key);
									?>
									<div class="form-check">
										<input class="form-check-input" type="checkbox" name="webhook_events[]" id="<?php echo hsc($fieldId);?>" value="<?php echo hsc($key);?>"<?php echo in_array($key, $hookChosen, true) ? ' checked="checked"' : '';?> />
										<label class="form-check-label" for="<?php echo hsc($fieldId);?>">
											<?php echo hsc($event['label']);?>
											<span class="c2p-muted d-block small"><?php echo hsc($event['text']);?></span>
										</label>
									</div>
								<?php } ?>
							</div>
						<?php } ?>
						</div>
						<?php if (isset($hookIssues['webhook_events[]'])) { ?><div class="c2p-field-error"><?php echo hsc($hookIssues['webhook_events[]']);?></div><?php } ?>
					</fieldset>
				</div>
				<div class="c2p-form-actions">
					<button type="submit" class="cb-btn cb-btn-primary button-webhook-create">
						<?php echo KText::_('CWH_CREATE', 'Create webhook');?>
					</button>
					<button type="button" class="cb-btn cb-btn-outline c2p-panel-close webhook-new-close"><?php echo KText::_('AGENT_PANEL_CLOSE', 'Close');?></button>
				</div>
			</form>
		</details>
		<?php } ?>
	<?php } ?>

	<?php // How a receiver checks a delivery: the headers, the HMAC, two complete receivers (the same files the developer reference shows - a test runs them against a real delivery). ?>
	<details class="c2p-agent-fold webhook-help" id="webhook-help">
		<summary><?php echo KText::_('CWH_HELP_TITLE', 'How your receiver checks a delivery');?></summary>
		<dl class="c2p-agent-facts c2p-webhook-help-facts">
			<dt><?php echo KText::_('CWH_HELP_WHAT', 'What arrives');?></dt>
			<dd><?php echo KText::_('CWH_HELP_WHAT_TEXT', 'A POST with a JSON body: the event, an id that stays the same when we send it again, the time, and the quote or order exactly as our API shows it to you. Answer with any 2xx status within 5 seconds. Otherwise we try again - after 1 minute, 5 minutes, 30 minutes, 2 hours, 12 hours and a day.');?></dd>
			<dt><?php echo KText::_('CWH_HELP_HEADERS', 'The headers');?></dt>
			<dd><?php echo sprintf(hsc(KText::_('CWH_HELP_HEADERS_ALL', '%s names the event, %s the webhook, %s the delivery - the same on every try - and %s the try. %s carries the signature.')), '<code>X-CBX-Event</code>', '<code>X-CBX-Webhook</code>', '<code>X-CBX-Delivery</code>', '<code>X-CBX-Attempt</code>', '<code>X-CBX-Signature: t=&lt;time&gt;,v1=&lt;signature&gt;</code>');?></dd>
			<dt><?php echo KText::_('CWH_HELP_SIGNATURE', 'Checking the signature');?></dt>
			<dd><?php echo KText::_('CWH_HELP_SIGNATURE_TEXT', 'v1 is an HMAC-SHA256 in hex, made with your signing secret over the time, a dot and the raw body - exactly as it arrived. Compute it yourself and compare. Refuse a message whose time is more than 5 minutes off, and handle each id only once.');?></dd>
		</dl>
		<pre class="c2p-webhook-code webhook-code-php" data-sample="php"><code><?php echo hsc(ConfigboxCustomerWebhookDocs::getSample('php'));?></code></pre>
		<pre class="c2p-webhook-code webhook-code-node" data-sample="node"><code><?php echo hsc(ConfigboxCustomerWebhookDocs::getSample('node'));?></code></pre>
		<?php if ($this->webhookDocsUrl !== '') { ?><p class="c2p-muted c2p-webhook-docs-hint"><?php echo KText::_('CWH_DOCS_HINT', 'For your developers: every event, field and header, and what the receiver answers.');?> <a class="webhook-docs-link" href="<?php echo hsc($this->webhookDocsUrl);?>" target="_blank" rel="noopener"><?php echo KText::_('CWH_DOCS_LINK', 'Documentation for developers');?></a></p><?php } ?>
	</details>
</section>
