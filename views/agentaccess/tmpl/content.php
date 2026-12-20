<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAgentaccess */

// The content of "AI agents" - on the page of its own and in the partner area's section alike.
//
// The order: where the account stands (with the request form), then the agents that are connected -
// when there are any -, then how to set one up and the questions around it. Without an agent yet the
// guide follows the status directly.
$money = function($value) { return ($value === null) ? '' : number_format((float) $value, 2, '.', ''); };
$mayConnect = ($this->state === 'enabled');
$showForm = ($this->state === 'request' || $this->state === 'rejected');
// Blocked, or not for this kind of customer: nothing to set up, so no guide.
$mayGuide = ($this->state !== 'blocked' && $this->state !== 'not_allowed' && $this->state !== 'company_denied');
// "Connect your purchasing or ERP system" (systems.php) shows where the store lets this kind of customer use agents at all.
$systemsContext = ConfigboxMachineAccess::getContext((int) ConfigboxUserHelper::getUserId());
$showSystems = in_array($systemsContext['mode'], array('everyone', 'on_request'), true);
$showApiKeys = ($mayConnect || $this->apiKeys);
// The three things this tab holds, as links to them at the top - the tab's name says "AI agents", and
// the purchasing systems and API keys further down were easy to miss.
$jumps = array();
if ($mayGuide) {
	$jumps[] = array('agent-access-howto', KText::_('AGENT_JUMP_AGENT_TITLE', 'Connect your AI agent'), KText::_('AGENT_JUMP_AGENT_TEXT', 'Claude, ChatGPT or a similar assistant works in this shop for you.'));
}
if ($showSystems) {
	$jumps[] = array('machine-access', KText::_('MACHINE_ACCESS_TITLE_CONNECT', 'Connect your purchasing or ERP system'), KText::_('AGENT_JUMP_SYSTEMS_TEXT', 'Software that orders or asks for quotes without a person.'));
}
if ($showApiKeys) {
	$jumps[] = array('agent-access-api-keys', KText::_('API_KEYS_TITLE', 'API keys'), KText::_('AGENT_JUMP_KEYS_TEXT', 'For your own software and scripts.'));
}
if ($this->showWebhooks) {
	$jumps[] = array('agent-access-webhooks', KText::_('CWH_TITLE', 'Webhooks'), KText::_('CWH_JUMP_TEXT', 'Your software hears at once when a quote or order changes.'));
}
?>
<?php // Embedded in an area, the content brings its own scripts (KenedoView::getEmbeddedViewAttributes()). ?>
<div class="c2p-agents agent-access agent-access-state-<?php echo hsc($this->state);?><?php echo $this->embedded ? ' kenedo-embedded-view' : '';?>" data-state="<?php echo hsc($this->state);?>"<?php echo $this->embedded ? ' '.$this->getEmbeddedViewAttributes() : '';?>>

	<?php if ($this->state === 'off') { ?>

		<section class="cb-card c2p-card c2p-status agent-access-status agent-access-status-off" id="agent-access-status">
			<h2><?php echo KText::_('AGENT_PAGE_OFF_TITLE', 'AI agents cannot be connected at the moment');?></h2>
			<p><?php echo KText::_('AGENT_PAGE_OFF_TEXT', 'This shop does not take connections from AI agents right now. Please contact us if you would like to use one.');?></p>
		</section>

	<?php } else { ?>

		<?php // ---------------------------------------------------------------- where the account stands ?>
		<section class="cb-card c2p-card c2p-status agent-access-status agent-access-status-<?php echo hsc($this->state);?><?php echo ($this->state === 'pending') ? ' c2p-status-pending' : '';?><?php echo ($this->state === 'blocked' || $this->state === 'rejected' || $this->state === 'company_denied') ? ' c2p-status-suspended' : '';?>" id="agent-access-status">

			<?php if ($this->state === 'enabled') { ?>
				<h2><span class="cb-badge cb-badge-strong c2p-badge agent-access-badge"><?php echo KText::_('AGENT_PAGE_STATE_ENABLED_BADGE', 'Enabled');?></span> <?php echo KText::_('AGENT_PAGE_STATE_ENABLED_TITLE', 'Your account can use AI agents');?></h2>
				<p><span class="agent-access-why"><?php echo hsc($this->reason);?></span> <?php echo KText::_('AGENT_PAGE_STATE_ENABLED_TEXT_ADDRESS', 'Give your agent the address below. Nothing else is needed.');?></p>
			<?php } ?>

			<?php if ($this->state === 'blocked') { ?>
				<h2><?php echo KText::_('AGENT_PAGE_STATE_BLOCKED_TITLE', 'AI agents are switched off for your account');?></h2>
				<p><?php echo KText::_('AGENT_PAGE_STATE_BLOCKED_TEXT', 'We have switched off the use of AI agents for your account. An agent that is connected is turned away until we switch it on again. Please contact us if you think this is a mistake - you can keep shopping yourself as before.');?></p>
			<?php } ?>

			<?php if ($this->state === 'not_allowed') { ?>
				<h2><?php echo KText::_('AGENT_PAGE_STATE_NOT_ALLOWED_TITLE', 'AI agents are not available for your account');?></h2>
				<p><span class="agent-access-why"><?php echo hsc($this->reason);?></span> <?php echo KText::_('AGENT_PAGE_STATE_NOT_ALLOWED_TEXT', 'You keep shopping yourself as before. Please contact us if you would like to use an agent.');?></p>
			<?php } ?>

			<?php if ($this->state === 'company_denied') { ?>
				<h2><?php echo KText::_('AGENT_PAGE_STATE_COMPANY_DENIED_TITLE', 'Your company does not let you use AI assistants');?></h2>
				<p><?php echo KText::_('AGENT_PAGE_STATE_COMPANY_DENIED_TEXT', 'The administrator of your company account has not allowed you to set up AI assistants in this shop. An assistant you connected earlier is turned away until they allow it. Please ask them - you can keep shopping yourself as before.');?></p>
			<?php } ?>

			<?php if ($this->state === 'pending') { ?>
				<h2><span class="cb-badge c2p-badge agent-access-badge"><?php echo KText::_('AGENT_PAGE_STATE_PENDING_BADGE', 'Waiting');?></span> <?php echo KText::_('AGENT_PAGE_STATE_PENDING_TITLE', 'Your request is with us');?></h2>
				<p><?php echo sprintf(KText::_('AGENT_PAGE_STATE_PENDING_TEXT', 'You asked on %s. We will write to you as soon as it is decided - there is nothing you need to do until then.'), hsc(KenedoTimeHelper::getFormatted($this->request->requested_at, 'date')));?></p>
				<blockquote class="agent-access-request-purpose"><?php echo nl2br(hsc($this->request->purpose));?></blockquote>
			<?php } ?>

			<?php if ($this->state === 'rejected') { ?>
				<h2><?php echo KText::_('AGENT_PAGE_STATE_REJECTED_TITLE', 'We could not approve your request');?></h2>
				<?php if (trim((string) $this->request->decision_note) !== '') { ?>
					<p><?php echo KText::_('AGENT_PAGE_STATE_REJECTED_NOTE', 'Our message to you:');?></p>
					<blockquote class="agent-access-decision-note"><?php echo nl2br(hsc($this->request->decision_note));?></blockquote>
				<?php } ?>
				<p><?php echo KText::_('AGENT_PAGE_STATE_REJECTED_TEXT', 'If something has changed, you can send a new request below.');?></p>
			<?php } ?>

			<?php if ($this->state === 'request') { ?>
				<?php // The reason names who enables on request (accounts like yours, your company ...) - it is the heading. ?>
				<h2 class="agent-access-why"><?php echo hsc($this->reason !== '' ? $this->reason : KText::_('AGENT_PAGE_STATE_REQUEST_TITLE', 'We enable AI agents on request'));?></h2>
				<p><?php echo KText::_('AGENT_PAGE_STATE_REQUEST_TEXT', 'Your account is not enabled yet. Tell us in a few words what you want to use an agent for - we will look at it and write to you. Once your account is enabled you connect the agent with the steps further down.');?></p>
			<?php } ?>

		</section>

		<?php // ---------------------------------------------------------------- the request ?>
		<?php if ($showForm) { ?>
			<form method="post" action="<?php echo hsc($this->urlRequest);?>" class="cb-card c2p-card c2p-form agent-access-request-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('agent-request');?> id="agent-access-request">
				<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<h2><?php echo ($this->state === 'rejected') ? KText::_('AGENT_REQUEST_FORM_TITLE_AGAIN', 'Send a new request') : KText::_('AGENT_REQUEST_FORM_TITLE', 'Request the use of AI agents');?></h2>

				<div class="c2p-grid">
					<div class="c2p-field c2p-col-6">
						<label for="agent-company"><?php echo KText::_('AGENT_REQUEST_FIELD_COMPANY', 'Company');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
						<input type="text" id="agent-company" name="agent_company" maxlength="255" value="<?php echo hsc($this->values['agent_company']);?>" autocomplete="organization" />
					</div>
					<div class="c2p-field c2p-col-6">
						<label for="agent-software"><?php echo KText::_('AGENT_REQUEST_FIELD_SOFTWARE', 'Which AI agent or software');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
						<input type="text" id="agent-software" name="agent_software" maxlength="255" value="<?php echo hsc($this->values['agent_software']);?>" placeholder="<?php echo hsc(KText::_('AGENT_REQUEST_SOFTWARE_PLACEHOLDER', 'For example Claude, ChatGPT, our purchasing system'));?>" />
					</div>
					<div class="c2p-field c2p-col-12">
						<label for="agent-intent"><?php echo KText::_('AGENT_REQUEST_FIELD_INTENT', 'What it should be able to do');?></label>
						<span class="cb-select">
							<select class="cb-field" id="agent-intent" name="agent_intent">
								<?php foreach ($this->intents as $key => $label) {
									if ($key === 'orders' && !$this->hasOrders) { continue; } ?>
									<option value="<?php echo hsc($key);?>"<?php echo ($this->values['agent_intent'] === $key) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
								<?php } ?>
							</select>
							<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
						</span>
					</div>
					<div class="c2p-field c2p-col-12">
						<label for="agent-purpose"><?php echo KText::_('AGENT_REQUEST_FIELD_PURPOSE_OWN', 'What do you want to use it for?');?> <span class="c2p-required" aria-hidden="true">*</span></label>
						<textarea id="agent-purpose" name="agent_purpose" rows="4" maxlength="4000" required="required" placeholder="<?php echo hsc(KText::_('AGENT_REQUEST_PURPOSE_PLACEHOLDER', 'For example: our purchasing department wants to prepare quotes for recurring orders with an agent.'));?>"><?php echo hsc($this->values['agent_purpose']);?></textarea>
					</div>
				</div>

				<div class="c2p-form-actions">
					<button type="submit" class="cb-btn cb-btn-primary button-agent-access-request">
						<?php echo KText::_('AGENT_REQUEST_SEND', 'Send request');?>
					</button>
					<span class="c2p-form-note"><?php echo KText::_('AGENT_REQUEST_SEND_NOTE', 'You get an e-mail when we have received it and when it is decided.');?></span>
				</div>
			</form>
		<?php } ?>

		<?php // ---------------------------------------------------------------- what this tab holds, as jump links ?>
		<?php if (count($jumps) > 1) { ?>
			<nav class="c2p-agent-jumps agent-access-jumps" aria-label="<?php echo hsc(KText::_('AGENT_JUMP_LABEL', 'On this page'));?>">
				<?php foreach ($jumps as $jump) { ?>
					<a class="c2p-agent-jump agent-access-jump-<?php echo hsc($jump[0]);?>" <?php echo $this->getSectionLinkAttributes($jump[0]);?>>
						<strong><?php echo hsc($jump[1]);?></strong>
						<span><?php echo hsc($jump[2]);?></span>
					</a>
				<?php } ?>
			</nav>
		<?php } ?>

		<?php // ---------------------------------------------------------------- the agents that are connected ?>
		<?php if ($this->hasConnections) { ?>
		<section class="cb-card c2p-card c2p-agent-connections" id="agent-access-connections">
			<div class="c2p-card-head c2p-agent-connections-head">
				<h2><?php echo KText::_('AGENT_PAGE_CONNECTIONS_TITLE', 'Your connected agents');?> <span class="cb-badge cb-badge-quiet c2p-badge c2p-agent-count agent-access-connection-count"><?php echo count($this->connections);?></span></h2>
				<div class="c2p-agent-connections-tools">
					<?php if ($mayConnect) { ?>
						<a class="cb-btn cb-btn-sm cb-btn-primary agent-access-connect-another" <?php echo $this->getSectionLinkAttributes('agent-access-howto');?>><?php echo KText::_('AGENT_PAGE_CONNECT_ANOTHER', 'Connect another agent');?></a>
					<?php } ?>
					<a class="cb-btn cb-btn-sm cb-btn-outline agent-access-activity-link" href="<?php echo hsc($this->urlActivity);?>"><?php echo KText::_('AGENT_PAGE_ACTIVITY_LINK', 'What they did');?></a>
				</div>
			</div>

			<p class="c2p-lede agent-access-several"><?php echo KText::_('AGENT_PAGE_SEVERAL_TEXT', 'You can connect as many agents as you like - Claude on your laptop, ChatGPT on your phone, the software of your purchasing department. Each one has its own name, its own permissions and its own activity, and you can turn each one off by itself.');?></p>

			<?php if ($this->connections && !$mayConnect) { ?>
				<p class="c2p-agent-paused agent-access-paused"><?php echo ($this->state === 'not_allowed' || $this->state === 'company_denied')
					? KText::_('AGENT_PAGE_CONNECTIONS_PAUSED_NOT_ALLOWED', 'We do not let AI agents work for you at the moment, so these are turned away when they try something. Should that change, they work again - you do not need to connect them again.')
					: KText::_('AGENT_PAGE_CONNECTIONS_PAUSED', 'Your account is not enabled for AI agents at the moment, so these are turned away when they try something. They work again as soon as your account is enabled - you do not need to connect them again.');?></p>
			<?php } ?>

			<?php foreach ($this->connections as $connection) {
				$cid = (int) $connection->id;
				$permission = $connection->permission;
				$showLimits = ($this->hasOrders && $connection->may_order && !$connection->revoked && $permission['level'] === ConfigboxAgentPermission::ORDERS);

				// Limits the server refused for this connection: marked at their field, as typed.
				$refused = ($this->limitsRefusal && (int) $this->limitsRefusal['token_id'] === $cid) ? $this->limitsRefusal : array('issues' => array(), 'values' => array());
				$limitValue = function($name, $stored) use ($refused, $money) { return isset($refused['values'][$name]) ? (string) $refused['values'][$name] : $money($stored); };
				$limitIssue = function($name) use ($refused) { return isset($refused['issues'][$name]) ? (string) $refused['issues'][$name] : ''; };
				// A name the server refused (sent without the page's script): marked at the field.
				$nameIssue = $limitIssue('agent_name');
				// Not named by the customer yet: the page asks for a name, with the field open.
				$askName = (!$connection->named && !$connection->revoked);
				?>
				<article class="c2p-agent-connection agent-access-connection <?php echo $connection->revoked ? 'is-off connection-revoked' : 'connection-active';?><?php echo $askName ? ' is-unnamed' : '';?>" data-token-id="<?php echo $cid;?>" data-connection-id="<?php echo (int) $connection->connection_id;?>" data-permission="<?php echo hsc($permission['level']);?>">

					<div class="c2p-agent-connection-head">
						<div class="c2p-agent-connection-main">

							<div class="c2p-agent-connection-title">
								<h3 class="agent-access-connection-name"><?php echo hsc($connection->name);?></h3>
								<span class="cb-badge c2p-badge c2p-agent-level agent-access-connection-level"><?php echo hsc(ConfigboxAgentPermission::getLabel($permission['level']));?></span>
							</div>

							<div class="c2p-muted c2p-agent-connection-meta">
								<?php if ($connection->app_name !== '' && mb_strtolower($connection->app_name) !== mb_strtolower($connection->name)) { ?>
									<span class="agent-access-connection-app"><?php echo hsc(sprintf(KText::_('AGENT_PAGE_CONNECTION_APP', 'connected as %s'), $connection->app_name));?></span> ·
								<?php } ?>
								<span><?php echo KText::_('Connected');?>: <?php echo $connection->created ? hsc(KenedoTimeHelper::getFormatted($connection->created, 'date')) : '';?></span>
								· <span class="agent-access-connection-last-used"><?php echo KText::_('Last used');?>: <?php echo $connection->last_used ? hsc(KenedoTimeHelper::getFormatted($connection->last_used)) : KText::_('Never');?></span>
							</div>

							<?php // The name the customer gives it: how it is listed here, in its activity and on its quotes and orders. ?>
							<details class="c2p-agent-rename agent-access-rename"<?php echo ($nameIssue !== '' || $askName) ? ' open="open"' : '';?>>
								<summary class="cb-link agent-access-rename-toggle"><?php echo KText::_('AGENT_NAME_CHANGE', 'Rename');?></summary>
								<form method="post" action="<?php echo hsc($this->urlRename);?>" class="c2p-agent-rename-form agent-access-rename-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('agent-rename-'.$cid);?>>
									<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
									<input type="hidden" name="token_id" value="<?php echo $cid;?>" />
									<div class="c2p-field<?php echo ($nameIssue !== '') ? ' is-invalid' : '';?>">
										<label for="agent-name-<?php echo $cid;?>"><?php echo $askName ? KText::_('AGENT_NAME_ASK', 'Give this agent a name') : KText::_('AGENT_NAME_LABEL', 'Name of this agent');?></label>
										<?php if ($askName) { ?>
											<p class="c2p-muted agent-access-name-ask-text"><?php echo KText::_('AGENT_NAME_ASK_TEXT', 'A name you recognise - "Claude on my laptop", "Purchasing" - tells your agents apart here, in their activity and on the quotes and orders they prepare.');?></p>
										<?php } ?>
										<div class="c2p-agent-rename-row">
											<input type="text" id="agent-name-<?php echo $cid;?>" name="agent_name" class="agent-access-name-input" maxlength="<?php echo (int) ConfigboxAgentAccess::NAME_MAX_LENGTH;?>" required="required" value="<?php echo hsc(($nameIssue !== '' && isset($refused['values']['agent_name'])) ? $refused['values']['agent_name'] : $connection->name);?>" data-msg-required="<?php echo hsc(KText::_('AGENT_NAME_MISSING', 'Please give the agent a name.'));?>"<?php echo ($nameIssue !== '') ? ' aria-invalid="true"' : '';?> />
											<button type="submit" class="cb-btn cb-btn-primary button-agent-access-rename">
												<?php echo KText::_('AGENT_NAME_SAVE', 'Save name');?>
											</button>
										</div>
										<?php if ($nameIssue !== '') { ?><div class="c2p-field-error"><?php echo hsc($nameIssue);?></div><?php } ?>
									</div>
								</form>
							</details>
						</div>

						<div class="c2p-agent-connection-actions">
							<a class="cb-btn cb-btn-outline c2p-agent-see agent-access-connection-activity" href="<?php echo hsc($this->getActivityUrl($connection));?>"><?php echo KText::_('AGENT_PAGE_SEE_ACTIVITY', 'See what it did');?></a>
							<?php if ($connection->revoked) { ?>
								<span class="cb-badge cb-badge-quiet c2p-badge connection-off"><?php echo KText::_('Turned off');?></span>
							<?php } else { ?>
								<form method="post" action="<?php echo hsc($this->urlTurnOff);?>" class="c2p-inline-form agent-access-turn-off-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('agent-turn-off-'.$cid);?>>
									<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
									<input type="hidden" name="token_id" value="<?php echo $cid;?>" />
									<button type="submit" class="cb-btn cb-btn-outline button-agent-access-turn-off">
										<?php echo KText::_('Turn off');?>
									</button>
								</form>
							<?php } ?>
						</div>
					</div>

					<?php // What it may do: four levels, each holding the ones before it; the ones above what is allowed greyed out, with why. ?>
					<?php if (!$connection->revoked) { ?>
						<form method="post" action="<?php echo hsc($this->urlSavePermission);?>" class="c2p-agent-permission agent-access-permission-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('agent-permission-'.$cid);?>>
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
							<input type="hidden" name="token_id" value="<?php echo $cid;?>" />
							<fieldset>
								<legend class="c2p-agent-permission-title"><?php echo KText::_('AGENT_LEVEL_TITLE', 'What it may do');?></legend>
								<p class="c2p-muted c2p-agent-permission-hint"><?php echo KText::_('AGENT_LEVEL_HINT', 'Each step includes the ones before it.');?></p>
								<div class="c2p-agent-levels">
									<?php foreach (ConfigboxAgentPermission::getLabels() as $level => $label) {
										$allowed = (ConfigboxAgentPermission::getRank($level) <= ConfigboxAgentPermission::getRank($permission['max']));
										$why = (!$allowed && isset($permission['why'][$level])) ? $permission['why'][$level] : '';
										$fieldId = 'agent-permission-'.$cid.'-'.$level;
										?>
										<div class="c2p-agent-level-choice agent-access-level-<?php echo hsc($level);?><?php echo $allowed ? '' : ' is-unavailable';?>">
											<input type="radio" id="<?php echo hsc($fieldId);?>" name="agent_permission" value="<?php echo hsc($level);?>"<?php echo ($level === $permission['level']) ? ' checked="checked"' : '';?><?php echo $allowed ? '' : ' disabled="disabled" aria-describedby="'.hsc($fieldId).'-why"';?> />
											<label for="<?php echo hsc($fieldId);?>">
												<strong><?php echo hsc($label);?></strong>
												<span class="c2p-muted"><?php echo hsc(ConfigboxAgentPermission::getDescriptions()[$level]);?></span>
												<?php if ($why !== '') { ?>
													<span class="c2p-agent-level-why agent-access-level-why" id="<?php echo hsc($fieldId);?>-why"><?php echo hsc($why);?></span>
												<?php } ?>
											</label>
										</div>
									<?php } ?>
								</div>
							</fieldset>
							<button type="submit" class="cb-btn cb-btn-primary button-agent-access-save-permission">
								<?php echo KText::_('AGENT_LEVEL_SAVE', 'Save');?>
							</button>
						</form>
					<?php } ?>

					<?php if ($showLimits) { ?>
						<form method="post" action="<?php echo hsc($this->urlSaveLimits);?>" class="c2p-agent-limits agent-access-limits-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('agent-limits-'.$cid);?>>
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
							<input type="hidden" name="token_id" value="<?php echo $cid;?>" />
							<div class="c2p-agent-limits-title">
								<strong><?php echo KText::_('AGENT_LIMITS_TITLE', 'What it may order by itself');?></strong>
								<span class="c2p-muted"><?php echo KText::_('AGENT_LIMITS_HINT', 'Optional. Leave a field empty for no limit. An order above a limit is not placed: it waits in your account until you have approved it yourself.');?></span>
							</div>
							<div class="c2p-agent-limits-fields">
								<div class="c2p-field<?php echo ($limitIssue('order_limit_net') !== '') ? ' is-invalid' : '';?>">
									<label for="agent-limit-order-<?php echo $cid;?>"><?php echo KText::_('AGENT_LIMIT_ORDER_LABEL', 'Largest single order');?> <span class="c2p-optional"><?php echo hsc($this->currency);?> <?php echo KText::_('AGENT_ORDER_NET', 'net');?></span></label>
									<input type="text" inputmode="decimal" id="agent-limit-order-<?php echo $cid;?>" name="order_limit_net" class="agent-access-limit-order" value="<?php echo hsc($limitValue('order_limit_net', $connection->limit_order));?>" placeholder="<?php echo hsc(KText::_('OAUTH_ORDER_LIMIT_PLACEHOLDER', 'no limit'));?>" data-amount="1" data-msg-amount="<?php echo hsc(KText::_('AGENT_LIMIT_ORDER_INVALID', 'Please enter the largest single order as an amount above zero, or leave the field empty for no limit.'));?>"<?php echo ($limitIssue('order_limit_net') !== '') ? ' aria-invalid="true"' : '';?> />
									<?php if ($limitIssue('order_limit_net') !== '') { ?><div class="c2p-field-error"><?php echo hsc($limitIssue('order_limit_net'));?></div><?php } ?>
								</div>
								<div class="c2p-field<?php echo ($limitIssue('order_limit_month_net') !== '') ? ' is-invalid' : '';?>">
									<label for="agent-limit-month-<?php echo $cid;?>"><?php echo KText::_('AGENT_LIMIT_MONTH_LABEL', 'Total per calendar month');?> <span class="c2p-optional"><?php echo hsc($this->currency);?> <?php echo KText::_('AGENT_ORDER_NET', 'net');?></span></label>
									<input type="text" inputmode="decimal" id="agent-limit-month-<?php echo $cid;?>" name="order_limit_month_net" class="agent-access-limit-month" value="<?php echo hsc($limitValue('order_limit_month_net', $connection->limit_month));?>" placeholder="<?php echo hsc(KText::_('OAUTH_ORDER_LIMIT_PLACEHOLDER', 'no limit'));?>" data-amount="1" data-msg-amount="<?php echo hsc(KText::_('AGENT_LIMIT_MONTH_INVALID', 'Please enter the total per month as an amount above zero, or leave the field empty for no limit.'));?>"<?php echo ($limitIssue('order_limit_month_net') !== '') ? ' aria-invalid="true"' : '';?> />
									<?php if ($limitIssue('order_limit_month_net') !== '') { ?><div class="c2p-field-error"><?php echo hsc($limitIssue('order_limit_month_net'));?></div><?php } ?>
								</div>
								<button type="submit" class="cb-btn cb-btn-primary button-agent-access-save-limits">
									<?php echo KText::_('AGENT_LIMITS_SAVE', 'Save limits');?>
								</button>
							</div>
							<?php if ($connection->store_limit !== null) { ?>
								<p class="c2p-muted agent-access-store-limit"><?php echo sprintf(KText::_('AGENT_LIMITS_STORE_LIMIT', 'We set this access up for you with a limit of %s net per order. Your own limit counts if it is lower.'), hsc(cbdocprice($connection->store_limit, $this->currency)));?></p>
							<?php } ?>
						</form>
					<?php } ?>

				</article>
			<?php } ?>

			<?php if ($this->storeHolds) { ?>
				<p class="c2p-muted agent-access-store-holds"><?php echo KText::_('AGENT_PAGE_STORE_HOLDS', 'We look at every order an AI agent places before we accept it. You get an e-mail when it arrives and when it is decided.');?></p>
			<?php } ?>
		</section>
		<?php } ?>

		<?php // ---------------------------------------------------------------- setting one up: what it can do, how to connect, the guide ?>
		<?php if ($mayGuide) { ?>
		<section class="cb-card c2p-card c2p-agent-intro">
			<div class="c2p-agent-intro-text">
				<h2><?php echo KText::_('AGENT_PAGE_INTRO_TITLE', 'Let your AI agent work in this shop for you');?></h2>
				<p class="c2p-lede"><?php echo KText::_('AGENT_PAGE_INTRO_TEXT', 'Connect an AI agent - Claude, ChatGPT or the software your company uses - to your account. It sees what you see: your products, your prices, your quotes and orders. You stay in charge: you see everything it does and can turn it off at any time.');?></p>
				<p class="c2p-lede agent-access-intro-several"><?php echo KText::_('AGENT_PAGE_INTRO_SEVERAL', 'You can connect several agents. Each gets a name of its own, and for each you choose what it may do: only look, configure, request quotes, or order.');?></p>
			</div>
			<ul class="c2p-agent-can">
				<li>
					<strong><?php echo KText::_('AGENT_PAGE_CAN_FIND_TITLE', 'Find and configure');?></strong>
					<span><?php echo KText::_('AGENT_PAGE_CAN_FIND_TEXT', 'It looks up products, answers the questions of a configuration by our rules and tells you the price.');?></span>
				</li>
				<li>
					<strong><?php echo $this->hasOrders ? KText::_('AGENT_PAGE_CAN_QUOTE_TITLE', 'Prepare quotes') : KText::_('AGENT_PAGE_CAN_CART_TITLE', 'Fill your cart');?></strong>
					<span><?php echo $this->hasOrders
						? KText::_('AGENT_PAGE_CAN_QUOTE_TEXT', 'It puts configurations in your cart and turns them into a quote. A quote binds nobody.')
						: KText::_('AGENT_PAGE_CAN_CART_TEXT', 'It puts finished configurations in your cart. You check out yourself.');?></span>
				</li>
				<?php if ($this->mayOrder) { ?>
				<li>
					<strong><?php echo KText::_('AGENT_PAGE_CAN_ORDER_TITLE', 'Order - only if you allow it');?></strong>
					<span><?php echo $this->storeHolds
						? KText::_('AGENT_PAGE_CAN_ORDER_TEXT_HOLD', 'When you connect it you decide whether it may place orders. We look at every order an AI agent places before we accept it, and write to you.')
						: KText::_('AGENT_PAGE_CAN_ORDER_TEXT', 'When you connect it you decide whether it may place orders. You can set limits below: above them an order waits until you have approved it yourself.');?></span>
				</li>
				<?php } ?>
			</ul>
		</section>

		<?php } ?>

		<?php // ---------------------------------------------------------------- how to connect ?>
		<?php if ($mayGuide) { ?>
		<section class="cb-card c2p-card c2p-agent-howto<?php echo $mayConnect ? '' : ' is-later';?>" id="agent-access-howto">
			<h2><?php echo $mayConnect
				? ($this->hasConnections ? KText::_('AGENT_PAGE_HOWTO_TITLE_ANOTHER', 'Connect another agent') : KText::_('AGENT_PAGE_HOWTO_TITLE', 'Connect your agent'))
				: KText::_('AGENT_PAGE_HOWTO_TITLE_LATER', 'How you connect your agent once your account is enabled');?></h2>

			<?php // What it does once connected, in the words of what this account can do: order, quote, or fill the cart. ?>
			<p class="c2p-agent-connect-text"><?php echo $this->hasOrders
				? ($this->mayOrder
					? KText::_('AGENT_GUIDE_CONNECT_DO_ORDERS', 'Give this address to your AI agent and ask it to connect to our shop. You sign in here and choose what it may do. Then it can configure products for you and create quotes and orders.')
					: KText::_('AGENT_GUIDE_CONNECT_DO_QUOTES', 'Give this address to your AI agent and ask it to connect to our shop. You sign in here and choose what it may do. Then it can configure products for you and create quotes.'))
				: KText::_('AGENT_GUIDE_CONNECT_DO_CART', 'Give this address to your AI agent and ask it to connect to our shop. You sign in here and choose what it may do. Then it can configure products for you and put them in your cart.');?>
				<?php echo KText::_('AGENT_GUIDE_CONNECT_SEVERAL_SHORT', 'You can connect several agents, each the same way.');?></p>

			<?php // Both copy fields: the same width, at most about a line of the text above. ?>
			<div class="c2p-agent-copyfields agent-access-copyfields">

				<label class="c2p-agent-copy-label" for="agent-access-mcp-url"><?php echo KText::_('AGENT_PAGE_ADDRESS_LABEL', 'The address for your agent');?></label>
				<div class="c2p-agent-address">
					<input type="text" readonly="readonly" class="agent-access-mcp-url" id="agent-access-mcp-url" value="<?php echo hsc($this->mcpUrl);?>" />
					<button type="button" class="cb-btn cb-btn-primary button-agent-access-copy" data-copied="<?php echo hsc(KText::_('AGENT_PAGE_COPIED', 'Copied'));?>"><?php echo KText::_('AGENT_PAGE_COPY', 'Copy');?></button>
				</div>

				<label class="c2p-agent-copy-label c2p-agent-prompt-title" for="agent-access-prompt"><?php echo KText::_('AGENT_GUIDE_PROMPT_TITLE', 'Or copy this and send it to your agent:');?></label>
				<div class="c2p-agent-address c2p-agent-command">
					<textarea readonly="readonly" rows="3" class="agent-access-prompt" id="agent-access-prompt"><?php echo hsc(sprintf(KText::_('AGENT_GUIDE_PROMPT_TEXT', 'Please connect to the shop at %s - it is an MCP server, and I have an account there. Set the connection up, or tell me how to, and then tell me which products the shop has.'), $this->mcpUrl));?></textarea>
					<button type="button" class="cb-btn cb-btn-primary button-agent-access-copy-command" data-copied="<?php echo hsc(KText::_('AGENT_PAGE_COPIED', 'Copied'));?>"><?php echo KText::_('AGENT_PAGE_COPY', 'Copy');?></button>
				</div>

			</div>

			<p class="c2p-muted c2p-agent-menu-note"><?php echo KText::_('AGENT_GUIDE_CONNECT_HELP', 'If your agent cannot set the connection up by itself, it tells you where to enter the address in its settings.');?></p>

			<?php if ($showSystems) { ?>
				<p class="c2p-muted c2p-agent-machine-note"><?php echo sprintf(hsc(KText::_('MACHINE_ACCESS_HOWTO_NOTE_LINK', 'Software that works without a person - a purchasing or ERP system that orders at night - cannot sign in like this. It gets an access of its own, see %s below.')), '<a '.$this->getSectionLinkAttributes('machine-access').'>'.hsc(KText::_('MACHINE_ACCESS_TITLE_CONNECT', 'Connect your purchasing or ERP system')).'</a>');?></p>
			<?php } ?>

			<?php // The guide - what to ask, what it means, what if - folded away under "More info". ?>
			<details class="c2p-agent-more agent-access-more">
				<summary class="cb-link agent-access-more-toggle"><?php echo KText::_('AGENT_GUIDE_MORE_INFO', 'More info');?></summary>

			<div class="c2p-agent-guide" id="agent-access-guide">

			<h3><?php echo KText::_('AGENT_GUIDE_ASK_TITLE', 'Good first things to ask');?></h3>
			<ul class="c2p-agent-ask agent-access-ask">
				<li><?php echo KText::_('AGENT_GUIDE_ASK_1', 'Which products does this shop have, and what are they for?');?></li>
				<li><?php echo KText::_('AGENT_GUIDE_ASK_2', 'Configure the one that fits best for me and tell me what you chose and why.');?></li>
				<?php if ($this->isPartner) { ?>
					<li><?php echo KText::_('AGENT_GUIDE_ASK_PARTNER_3', 'Put it in the cart and prepare a quote for my customer - ask me which one.');?></li>
					<li><?php echo KText::_('AGENT_GUIDE_ASK_PARTNER_4', 'Change that quote: make it one size larger and show me the new price.');?></li>
					<li><?php echo $this->mayOrder
						? KText::_('AGENT_GUIDE_ASK_PARTNER_5', 'Which of my quotes are still open, and which orders are waiting for an approval?')
						: KText::_('AGENT_GUIDE_ASK_PARTNER_5_QUOTES', 'Which of my quotes are still open, and for which customers?');?></li>
				<?php } elseif ($this->hasOrders) { ?>
					<li><?php echo KText::_('AGENT_GUIDE_ASK_DIRECT_3', 'Put it in my cart and get me a quote.');?></li>
					<li><?php echo KText::_('AGENT_GUIDE_ASK_DIRECT_4', 'Change that quote: make it one size larger and show me the new price.');?></li>
					<li><?php echo KText::_('AGENT_GUIDE_ASK_DIRECT_5', 'Order the same as my last order again.');?></li>
				<?php } else { ?>
					<li><?php echo KText::_('AGENT_GUIDE_ASK_CART_3', 'Put it in my cart and give me the link.');?></li>
				<?php } ?>
			</ul>

			<div class="c2p-agent-folds">

				<details class="c2p-agent-fold agent-access-fold-consent">
					<summary><?php echo KText::_('AGENT_GUIDE_CONSENT_TITLE', 'What you see when you sign in, and what you allow');?></summary>
					<p><?php echo KText::_('AGENT_GUIDE_CONSENT_TEXT_LEVELS', 'Your agent opens this shop in your browser. You sign in with your account - the agent never sees your password. Then a card asks you to give the agent a name and to choose what it may do - each step includes the ones before it:');?></p>
					<dl class="c2p-agent-facts">
						<dt><?php echo KText::_('AGENT_GUIDE_PERM_BROWSE', 'Browse');?></dt>
						<dd><?php echo KText::_('AGENT_GUIDE_PERM_BROWSE_TEXT', 'See the products and your prices. It changes nothing.');?></dd>
						<dt><?php echo $this->hasOrders ? KText::_('AGENT_GUIDE_PERM_QUOTE', 'Configure and quote') : KText::_('AGENT_GUIDE_PERM_CART', 'Configure and fill the cart');?></dt>
						<dd><?php echo $this->hasOrders
							? ($this->isPartner
								? KText::_('AGENT_GUIDE_PERM_QUOTE_TEXT_PARTNER', 'Configure products, work your cart, keep your customers and turn a cart into a quote for one of them. A quote binds nobody.')
								: KText::_('AGENT_GUIDE_PERM_QUOTE_TEXT', 'Configure products, work your cart and turn it into a quote. A quote binds nobody.'))
							: KText::_('AGENT_GUIDE_PERM_CART_TEXT', 'Configure products and put them in your cart. You check out yourself.');?></dd>
						<?php if ($this->hasOrders) { ?>
							<dt><?php echo KText::_('AGENT_GUIDE_PERM_ORDER', 'Order');?></dt>
							<dd class="agent-access-perm-order"><?php echo $this->mayOrder
								? KText::_('AGENT_GUIDE_PERM_ORDER_TEXT', 'Accept a quote or place an order in your name. This is a purchase. Allow it only if you want that; on the same card you can set the largest order it may place by itself.')
								: KText::_('AGENT_GUIDE_PERM_ORDER_TEXT_NONE', 'Your company prepares quotes here and does not place orders, so an agent cannot order either - whatever you allow.');?></dd>
						<?php } ?>
					</dl>
					<p><?php echo KText::_('AGENT_GUIDE_CONSENT_AFTER', 'The connection renews itself while you use it. You can turn it off below at any time, and connect again later.');?></p>
				</details>

				<details class="c2p-agent-fold agent-access-fold-settings">
					<summary><?php echo KText::_('AGENT_GUIDE_SETTINGS_TITLE', 'What you can set yourself');?></summary>
					<ul>
						<?php if ($this->mayOrder) { ?>
							<li><?php echo KText::_('AGENT_GUIDE_SETTINGS_LIMITS', 'Limits per order and per calendar month, for each agent that may order - under Your connected agents below. An order above a limit is not placed: it waits in your account until you approve it yourself.');?></li>
						<?php } ?>
						<li><?php echo KText::_('AGENT_GUIDE_SETTINGS_LEVEL', 'What each agent may do, and its name - under Your connected agents. A change counts from the agent\'s next step on.');?></li>
						<li><?php echo KText::_('AGENT_GUIDE_SETTINGS_OFF', 'Turn an agent off - it is turned away from its next step on.');?></li>
						<li><?php echo KText::_('AGENT_GUIDE_SETTINGS_ACTIVITY', 'See what each agent did, step by step, under What they did.');?></li>
					</ul>
				</details>

				<details class="c2p-agent-fold agent-access-fold-store">
					<summary><?php echo KText::_('AGENT_GUIDE_STORE_TITLE', 'What we decide');?></summary>
					<ul>
						<li class="agent-access-store-mode"><?php echo $this->onRequest
							? KText::_('AGENT_GUIDE_STORE_ON_REQUEST', 'We enable AI agents per account, on request. You see above where your account stands.')
							: KText::_('AGENT_GUIDE_STORE_ALL', 'Every customer account may connect an AI agent. We can switch it off for a single account.');?></li>
						<?php if ($this->mayOrder) { ?>
							<li class="agent-access-store-orders"><?php echo $this->storeHolds
								? KText::_('AGENT_GUIDE_STORE_HOLD', 'Orders placed by an AI agent are not accepted right away: they wait until we have looked at them. Your agent is told that the order waits for approval, and you get an e-mail when it arrives and when it is decided.')
								: KText::_('AGENT_GUIDE_STORE_AUTO', 'Orders placed by an AI agent are accepted like the ones you place yourself.');?></li>
						<?php } ?>
						<?php if ($this->asksFeedback) { ?>
							<li class="agent-access-store-feedback"><?php echo KText::_('AGENT_GUIDE_STORE_FEEDBACK', 'Before your agent adds something to the cart or a quote, we ask it how configuring went - how easy it was and what was missing. It answers us about our shop, in its own words; nothing about your cart or your price changes. We use it to make the shop easier to use for agents.');?></li>
						<?php } ?>
					</ul>
				</details>

				<details class="c2p-agent-fold agent-access-fold-trouble">
					<summary><?php echo KText::_('AGENT_GUIDE_TROUBLE_TITLE', 'If something does not work');?></summary>
					<dl class="c2p-agent-facts c2p-agent-trouble">
						<dt><?php echo KText::_('AGENT_GUIDE_TROUBLE_REFUSED', 'The agent cannot connect at all');?></dt>
						<dd><?php echo KText::_('AGENT_GUIDE_TROUBLE_SETUP_TEXT', 'Ask it how to add this address as a connector - some call it an MCP server. It knows its own settings. Check that it has the whole address, and if it asks for a kind of connection, choose HTTP.');?></dd>
						<dt><?php echo KText::_('AGENT_GUIDE_TROUBLE_403', 'It says the account is not enabled, or shows the number 403');?></dt>
						<dd><?php echo KText::_('AGENT_GUIDE_TROUBLE_403_TEXT', 'Your account may not use AI agents at the moment. The top of this page says where it stands and what to do.');?></dd>
						<dt><?php echo KText::_('AGENT_GUIDE_TROUBLE_EXPIRED', 'It worked before and now asks you to sign in again');?></dt>
						<dd><?php echo KText::_('AGENT_GUIDE_TROUBLE_EXPIRED_TEXT', 'A connection that was not used for a while ends by itself, and so does one you turned off. Connect again - it takes a minute.');?></dd>
						<?php if ($this->mayOrder) { ?>
							<dt><?php echo KText::_('AGENT_GUIDE_TROUBLE_WAITS', 'It says the order waits for approval');?></dt>
							<dd><?php echo KText::_('AGENT_GUIDE_TROUBLE_WAITS_TEXT', 'Nothing is wrong. Either the order is above a limit you set - then you approve it in your account - or we look at orders from AI agents before we accept them. You get an e-mail in both cases.');?></dd>
						<?php } ?>
						<dt><?php echo KText::_('AGENT_GUIDE_TROUBLE_OTHER', 'Something else');?></dt>
						<dd><?php echo KText::_('AGENT_GUIDE_TROUBLE_OTHER_TEXT', 'Look under What they did: every step of your agent is listed there, with what the shop answered. Tell us what it says when you contact us.');?></dd>
					</dl>
				</details>

			</div>
			</div>
			</details>
		</section>
		<?php } ?>

		<?php $this->renderView('systems'); ?>

		<?php // ---------------------------------------------------------------- API keys (ConfigboxCustomerApiKeys) ?>
		<?php if ($showApiKeys) {
			$keyRefused = $this->apiKeyRefusal;
			$keyValue = function ($name, $default) use ($keyRefused) { return isset($keyRefused['values'][$name]) ? $keyRefused['values'][$name] : $default; };
			$chosenPreset = (string) $keyValue('level', ConfigboxCustomerApiKeys::LEVEL_READ);
			$chosenScopes = (array) $keyValue('scopes', array());
			?>
		<section class="cb-card c2p-card c2p-agent-api-keys" id="agent-access-api-keys">
			<div class="c2p-card-head">
				<h2><?php echo KText::_('API_KEYS_TITLE', 'API keys');?></h2>
			</div>
			<p class="c2p-muted c2p-api-keys-intro"><?php echo KText::_('API_KEYS_INTRO', 'For your own software - an ERP, a purchasing system, a script. A key acts as the person it is issued for and sees what they see here, nothing more. It always expires, and you can revoke it at any time.');?></p>

			<?php if ($this->apiKeyIssued) { ?>
				<div class="c2p-status c2p-api-key-issued" id="api-key-issued">
					<strong><?php echo KText::_('API_KEY_ISSUED', 'Your API key is ready. Copy it now - it is not shown again.');?></strong>
					<div class="c2p-agent-address">
						<input type="text" readonly="readonly" class="api-key-secret" value="<?php echo hsc($this->apiKeyIssued['token']);?>" aria-label="<?php echo hsc(KText::_('API_KEYS_TITLE', 'API keys'));?>" />
						<button type="button" class="cb-btn cb-btn-primary button-agent-access-copy" data-copied="<?php echo hsc(KText::_('AGENT_PAGE_COPIED', 'Copied'));?>"><?php echo KText::_('AGENT_PAGE_COPY', 'Copy');?></button>
					</div>
					<p class="c2p-muted"><?php echo sprintf(hsc(KText::_('API_KEY_HOW_TO_USE', 'Send it as "Authorization: Bearer <key>". Start with %s - it says what the key can reach.')), '<code>GET '.hsc($this->apiBaseUrl).'/my</code>');?></p>
				</div>
			<?php } ?>

			<?php if ($this->apiKeys) { ?>
				<div class="table-responsive">
				<table class="table table-sm align-middle c2p-api-keys-table">
					<thead>
						<tr>
							<th scope="col"><?php echo KText::_('API_KEY_COL_NAME', 'Name');?></th>
							<?php if (count($this->apiKeyHolders) > 1) { ?><th scope="col"><?php echo KText::_('API_KEY_COL_HOLDER', 'For');?></th><?php } ?>
							<th scope="col"><?php echo KText::_('API_KEY_COL_PRESET', 'May');?></th>
							<th scope="col"><?php echo KText::_('API_KEY_COL_EXPIRES', 'Expires');?></th>
							<th scope="col"><?php echo KText::_('Last used');?></th>
							<th scope="col"><span class="visually-hidden"><?php echo KText::_('API_KEY_COL_ACTION', 'Action');?></span></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($this->apiKeys as $key) {
						$presetLabel = isset($this->apiKeyPresets[$key->level]) ? $this->apiKeyPresets[$key->level]['label'] : (string) $key->scopes;
						if ((string) $key->level === ConfigboxCustomerApiKeys::PRESET_CUSTOM) {
							$presetLabel = str_replace(',', ', ', (string) $key->scopes);
						}
						?>
						<tr class="api-key-row <?php echo $key->is_active ? 'is-active' : 'is-off';?>" data-token-id="<?php echo (int) $key->id;?>">
							<td>
								<strong class="api-key-name"><?php echo hsc($key->name);?></strong>
								<?php if ($key->allowed_ips !== '') { ?><div class="c2p-muted small"><?php echo KText::_('API_KEY_ONLY_FROM', 'Only from');?> <?php echo hsc(str_replace(',', ', ', $key->allowed_ips));?></div><?php } ?>
							</td>
							<?php if (count($this->apiKeyHolders) > 1) { ?><td><?php echo hsc($key->holder_name);?></td><?php } ?>
							<td class="api-key-preset"><?php echo hsc($presetLabel);?></td>
							<td><?php echo $key->expires ? hsc(KenedoTimeHelper::getFormatted($key->expires, 'date')) : '';?></td>
							<td><?php echo $key->last_used ? hsc(KenedoTimeHelper::getFormatted($key->last_used)) : KText::_('Never');?></td>
							<td class="text-end">
								<?php if (!$key->is_active) { ?>
									<?php if ((int) $key->revoked && (string) $key->revoked_by === ConfigboxApiTokenHelper::REVOKED_BY_STORE) { ?>
										<span class="cb-badge cb-badge-quiet c2p-badge api-key-revoked-by-store"><?php echo KText::_('API_KEY_REVOKED_BY_STORE_BADGE', 'Revoked by the store');?></span>
										<?php if ((string) $key->revoke_reason !== '') { ?><div class="c2p-muted small api-key-revoke-reason"><?php echo hsc($key->revoke_reason);?></div><?php } ?>
									<?php } else { ?>
										<span class="cb-badge cb-badge-quiet c2p-badge"><?php echo (int) $key->revoked ? KText::_('API_KEY_REVOKED_BADGE', 'Revoked') : KText::_('API_KEY_EXPIRED_BADGE', 'Expired');?></span>
									<?php } ?>
								<?php } else { ?>
									<form method="post" action="<?php echo hsc($this->urlRevokeKey);?>" class="c2p-inline-form api-key-revoke-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('api-key-revoke-'.(int) $key->id);?>>
										<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
										<input type="hidden" name="token_id" value="<?php echo (int) $key->id;?>" />
										<button type="submit" class="cb-btn cb-btn-sm cb-btn-outline button-api-key-revoke">
											<?php echo KText::_('API_KEY_REVOKE', 'Revoke');?>
										</button>
									</form>
								<?php } ?>
							</td>
						</tr>
					<?php } ?>
					</tbody>
				</table>
				</div>
			<?php } else { ?>
				<p class="c2p-empty api-keys-none"><?php echo KText::_('API_KEYS_NONE', 'No API key yet.');?></p>
			<?php } ?>

			<?php if ($mayConnect) { ?>
			<?php // Like "Set up a system": a button that opens the form; open again when a plain (non-script) post came back refused. ?>
			<details class="c2p-agent-fold c2p-panel-toggle api-key-new"<?php echo !empty($keyRefused) ? ' open="open"' : '';?>>
			<summary class="cb-btn cb-btn-outline api-key-new-toggle"><?php echo KText::_('API_KEY_NEW_TITLE', 'New API key');?></summary>
			<form method="post" action="<?php echo hsc($this->urlIssueKey);?>" class="c2p-form api-key-issue-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('api-key-issue');?> id="api-key-issue">
				<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<div class="c2p-grid">
					<div class="c2p-field c2p-col-6">
						<label for="api-key-name"><?php echo KText::_('API_KEY_FIELD_NAME', 'Name');?> <span class="c2p-required" aria-hidden="true">*</span></label>
						<input type="text" id="api-key-name" name="api_key_name" maxlength="100" required="required" value="<?php echo hsc((string) $keyValue('name', ''));?>" placeholder="<?php echo hsc(KText::_('API_KEY_NAME_PLACEHOLDER', 'For example: ERP order status'));?>" />
					</div>
					<?php if (count($this->apiKeyHolders) > 1) { ?>
						<div class="c2p-field c2p-col-6">
							<label for="api-key-holder"><?php echo KText::_('API_KEY_FIELD_HOLDER', 'Acts as');?></label>
							<span class="cb-select">
								<select class="cb-field" id="api-key-holder" name="api_key_holder">
									<?php foreach ($this->apiKeyHolders as $holderId => $holderName) { ?>
										<option value="<?php echo (int) $holderId;?>"<?php echo ((int) $keyValue('holder_id', 0) === (int) $holderId) ? ' selected="selected"' : '';?>><?php echo hsc($holderName);?></option>
									<?php } ?>
								</select>
								<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
							</span>
						</div>
					<?php } ?>
					<fieldset class="c2p-col-12 api-key-presets">
						<legend><?php echo KText::_('API_KEY_FIELD_PRESET', 'Presets');?></legend>
						<?php foreach ($this->apiKeyPresets as $presetKey => $preset) { ?>
							<div class="form-check">
								<input class="form-check-input" type="radio" name="api_key_preset" id="api-key-preset-<?php echo hsc($presetKey);?>" value="<?php echo hsc($presetKey);?>"<?php echo ($chosenPreset === $presetKey) ? ' checked="checked"' : '';?> />
								<label class="form-check-label" for="api-key-preset-<?php echo hsc($presetKey);?>">
									<strong><?php echo hsc($preset['label']);?></strong>
									<span class="c2p-muted d-block small"><?php echo hsc($preset['text']);?></span>
								</label>
							</div>
						<?php } ?>
						<div class="api-key-custom-scopes ms-4"<?php echo ($chosenPreset === ConfigboxCustomerApiKeys::PRESET_CUSTOM) ? '' : ' hidden';?>>
							<?php foreach ($this->apiKeyCustomScopes as $scope => $description) { ?>
								<div class="form-check">
									<input class="form-check-input" type="checkbox" name="api_key_scopes[]" id="api-key-scope-<?php echo hsc(str_replace(':', '-', $scope));?>" value="<?php echo hsc($scope);?>"<?php echo in_array($scope, $chosenScopes, true) ? ' checked="checked"' : '';?> />
									<label class="form-check-label" for="api-key-scope-<?php echo hsc(str_replace(':', '-', $scope));?>"><code><?php echo hsc($scope);?></code> <span class="c2p-muted small"><?php echo hsc($description);?></span></label>
								</div>
							<?php } ?>
						</div>
					</fieldset>
					<div class="c2p-field c2p-col-6">
						<label for="api-key-days"><?php echo KText::_('API_KEY_FIELD_EXPIRY_DAYS', 'Expires after (days)');?></label>
						<input type="number" id="api-key-days" name="api_key_days" min="1" max="<?php echo (int) ConfigboxCustomerApiKeys::MAX_DAYS;?>" required="required" value="<?php echo (int) $keyValue('expires_days', ConfigboxCustomerApiKeys::DEFAULT_DAYS);?>" />
					</div>
					<div class="c2p-field c2p-col-6">
						<label for="api-key-ips"><?php echo KText::_('API_KEY_FIELD_IPS', 'Only from these addresses');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
						<input type="text" id="api-key-ips" name="api_key_ips" maxlength="1000" value="<?php echo hsc((string) $keyValue('allowed_ips', ''));?>" placeholder="203.0.113.7, 198.51.100.0/24" />
					</div>
				</div>
				<div class="c2p-form-actions">
					<button type="submit" class="cb-btn cb-btn-primary button-api-key-issue">
						<?php echo KText::_('API_KEY_ISSUE', 'Create key');?>
					</button>
					<button type="button" class="cb-btn cb-btn-outline c2p-panel-close api-key-new-close"><?php echo KText::_('AGENT_PANEL_CLOSE', 'Close');?></button>
				</div>
			</form>
			</details>
			<?php } ?>

			<?php // How software uses a key: the address, the header, the first call, the reference. ?>
			<details class="c2p-agent-fold api-key-help">
				<summary><?php echo KText::_('API_KEY_HELP_TITLE', 'How your software uses a key');?></summary>
				<dl class="c2p-agent-facts c2p-api-key-help-facts">
					<dt><?php echo KText::_('API_KEY_HELP_ADDRESS', 'Address of the API');?></dt>
					<dd>
						<div class="c2p-agent-address">
							<input type="text" readonly="readonly" class="api-key-help-base-url" value="<?php echo hsc($this->apiBaseUrl);?>" aria-label="<?php echo hsc(KText::_('API_KEY_HELP_ADDRESS', 'Address of the API'));?>" />
							<button type="button" class="cb-btn cb-btn-outline button-api-key-help-copy" data-copied="<?php echo hsc(KText::_('AGENT_PAGE_COPIED', 'Copied'));?>"><?php echo KText::_('AGENT_PAGE_COPY', 'Copy');?></button>
						</div>
					</dd>
					<dt><?php echo KText::_('API_KEY_HELP_AUTH', 'Signing in');?></dt>
					<dd class="api-key-help-auth"><?php echo sprintf(hsc(KText::_('API_KEY_HELP_AUTH_TEXT', 'Send the key with every call, in the header %s. There is nothing else to sign in with.')), '<code>Authorization: Bearer &lt;key&gt;</code>');?></dd>
					<dt><?php echo KText::_('API_KEY_HELP_FIRST', 'The first call');?></dt>
					<dd><?php echo sprintf(hsc(KText::_('API_KEY_HELP_FIRST_TEXT', '%s answers who the key acts as and what it may reach.')), '<code>GET '.hsc($this->apiBaseUrl).'/my</code>');?></dd>
					<dt><?php echo KText::_('API_KEY_HELP_DOCS', 'Documentation');?></dt>
					<dd class="api-key-help-docs">
						<a href="<?php echo hsc($this->apiBaseUrl.'/docs');?>" target="_blank" rel="noopener"><?php echo KText::_('API_KEY_HELP_DOCS_LINK', 'Open the API reference');?></a>
						· <a href="<?php echo hsc($this->apiBaseUrl.'/openapi.json');?>" target="_blank" rel="noopener"><?php echo KText::_('API_KEY_HELP_OPENAPI_LINK', 'OpenAPI description for import');?></a>
						· <a class="api-key-help-postman" href="<?php echo hsc($this->apiBaseUrl.'/postman.json?for=account');?>" download><?php echo KText::_('API_KEY_HELP_POSTMAN_LINK', 'Download the Postman collection');?></a>
					</dd>
				</dl>
			</details>
		</section>
		<?php } ?>

		<?php $this->renderView('webhooks'); ?>

		<script>
			(() => {
				const root = document.currentScript.closest('.agent-access');

				// Sending the forms - the busy button, no second click, the answer - is configbox/xhrforms'.

				// The key form: the permission boxes belong to the preset "custom" only.
				const customScopes = root.querySelector('.api-key-custom-scopes');
				root.querySelectorAll('input[name="api_key_preset"]').forEach((radio) => {
					radio.addEventListener('change', () => {
						if (customScopes) {
							customScopes.hidden = (radio.value !== 'custom' || !radio.checked);
						}
					});
				});

				// "Close" next to a form's send button folds its panel ("New API key", "Set up a system") back to the button.
				root.querySelectorAll('.c2p-panel-close').forEach((close) => {
					close.addEventListener('click', () => {
						const panel = close.closest('details');
						if (panel) {
							panel.open = false;
							panel.querySelector('summary')?.focus();
						}
					});
				});

				// Each copy button copies the field it stands next to: the address, the message for the assistant.
				root.querySelectorAll('.button-agent-access-copy, .button-agent-access-copy-command, .button-api-key-help-copy').forEach((copy) => {

					const field = copy.closest('.c2p-agent-address')?.querySelector('input, textarea');

					if (!field) {
						return;
					}

					copy.addEventListener('click', async () => {
						const label = copy.textContent;
						field.select();
						try {
							await navigator.clipboard.writeText(field.value);
						}
						catch (error) {
							document.execCommand('copy');
						}
						copy.textContent = copy.dataset.copied;
						copy.classList.add('is-copied');
						window.setTimeout(() => { copy.textContent = label; copy.classList.remove('is-copied'); }, 2000);
					});

					field.addEventListener('focus', () => field.select());
				});
			})();
		</script>

	<?php } ?>

</div>
