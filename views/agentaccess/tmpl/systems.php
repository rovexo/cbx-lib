<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Connect your purchasing or ERP system" - the part of the AI agents section where a company's administrator
 * (a sales partner's person, a customer for themselves) asks for or sets up an access for software
 * that works without a person, and finds the values to enter in it. Rendered by content.php (renderView(), so it can be overridden alone); reads
 * what it needs itself (ConfigboxMachineAccess), so the view stays as it is.
 *
 * Nothing is shown where the store does not allow AI agents for the account's kind of customer.
 *
 * @var $this ConfigboxViewAgentaccess
 */
$cbUserId = (int) ConfigboxUserHelper::getUserId();
$context = ConfigboxMachineAccess::getContext($cbUserId);

if (!in_array($context['mode'], array('everyone', 'on_request'), true)) {
	return;
}

$accesses = ConfigboxMachineAccess::getForContext($context, $cbUserId);
$secrets = ConfigboxMachineAccess::takeParkedSecrets();
$statuses = ConfigboxMachineAccess::getStatuses();
$powers = ConfigboxMachineAccess::getPowers();
$punchoutChoices = ConfigboxMachineAccess::getPunchoutChoices();
$instant = ($context['mode'] === 'everyone');
// A refused plain (non-script) form comes back with what was typed - ConfigboxControllerMachineaccess::FORM_SESSION_KEY.
$form = (array) KSession::get('machine_access_form', array());
KSession::delete('machine_access_form');
$formValue = function($name, $default = '') use ($form) { return isset($form[$name]) ? (string) $form[$name] : $default; };
$money = function($value) { return ($value === null) ? '' : number_format((float) $value, 2, '.', ''); };
$url = function($task) { return KLink::getRoute(ConfigboxMachineAccess::getTaskLink($task), false); };
$checkUrl = KLink::getRoute(ConfigboxMachineAccess::getTaskLink('check').'&output_mode=view_only&format=raw', false);
$badge = array('active' => 'cb-badge-strong', 'declined' => 'cb-badge-quiet', 'revoked' => 'cb-badge-quiet');
$currency = isset($this->currency) ? (string) $this->currency : '';

// How long a replaced secret keeps working, as the company chooses when it creates the new one.
$overlaps = array(
	0      => KText::_('MACHINE_ACCESS_OVERLAP_NONE', 'The old one stops at once'),
	3600   => KText::_('MACHINE_ACCESS_OVERLAP_1H', 'The old one works for 1 more hour'),
	86400  => KText::_('MACHINE_ACCESS_OVERLAP_1D', 'The old one works for 1 more day'),
	259200 => KText::_('MACHINE_ACCESS_OVERLAP_3D', 'The old one works for 3 more days'),
	604800 => KText::_('MACHINE_ACCESS_OVERLAP_7D', 'The old one works for 7 more days'),
);
$overlapSelect = function($id) use ($overlaps) {
	?>
	<label class="visually-hidden" for="<?php echo hsc($id);?>"><?php echo KText::_('MACHINE_ACCESS_OVERLAP_LABEL', 'The secret it replaces');?></label>
	<span class="cb-select">
		<select name="overlap" id="<?php echo hsc($id);?>" class="cb-field machine-access-overlap">
			<?php foreach ($overlaps as $seconds => $label) { ?>
				<option value="<?php echo (int) $seconds;?>"<?php echo ($seconds === 86400) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
			<?php } ?>
		</select>
		<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
	</span>
	<?php
};
$isFuture = function($datetime) { return !empty($datetime) && strcmp((string) $datetime, KenedoTimeHelper::getFormattedOnly('now', 'datetime')) > 0; };
$copyField = function($cls, $value, $label) {
	?>
	<div class="c2p-agent-address c2p-machine-value">
		<input type="text" readonly="readonly" class="<?php echo hsc($cls);?>" value="<?php echo hsc($value);?>" aria-label="<?php echo hsc($label);?>" />
		<button type="button" class="cb-btn cb-btn-outline button-machine-copy" data-copied="<?php echo hsc(KText::_('AGENT_PAGE_COPIED', 'Copied'));?>"><?php echo KText::_('AGENT_PAGE_COPY', 'Copy');?></button>
	</div>
	<?php
};
?>
<section class="cb-card c2p-card c2p-machine-access" id="machine-access" data-check-url="<?php echo hsc($checkUrl);?>">

	<h2><?php echo KText::_('MACHINE_ACCESS_TITLE_CONNECT', 'Connect your purchasing or ERP system');?></h2>
	<?php if (count($punchoutChoices) > 1) { ?>
		<p class="c2p-lede"><?php echo KText::_('MACHINE_ACCESS_INTRO', 'Software that works without a person - a purchasing system, an ERP that orders at night, an agent on your own servers - gets an access of its own. It signs in with a client ID and a secret, and with PunchOut your buyers shop here from your purchasing system. It is bound to your company, not to a person: it stays when people come and go.');?></p>
	<?php } else { ?>
		<p class="c2p-lede"><?php echo KText::_('MACHINE_ACCESS_INTRO_NO_PUNCHOUT', 'Software that works without a person - an ERP that orders at night, an agent on your own servers - gets an access of its own. It signs in with a client ID and a secret. It is bound to your company, not to a person: it stays when people come and go.');?></p>
	<?php } ?>

	<?php if (!$context['mayManage']) { ?>
		<p class="c2p-muted machine-access-not-admin"><?php echo hsc(($context['reason'] !== '') ? $context['reason'] : KText::_('MACHINE_ACCESS_NOT_OFFERED', 'This shop does not set up accesses for systems for your account.'));?></p>
	<?php } ?>

	<?php foreach ($accesses as $access) {
		$aid = (int) $access->id;
		$values = ($access->status === ConfigboxMachineAccess::STATUS_ACTIVE) ? ConfigboxMachineAccess::getSetupValues($access) : null;
		$shown = isset($secrets[$aid]) ? (array) $secrets[$aid] : array();
		$lastUsed = ($access->status === ConfigboxMachineAccess::STATUS_ACTIVE) ? ConfigboxMachineAccess::getLastUsed($access) : null;
		$canAct = $context['mayManage'];
		?>
		<div class="c2p-machine-item machine-access-item machine-access-status-<?php echo hsc($access->status);?>" data-access-id="<?php echo $aid;?>">

			<div class="c2p-agent-connection-head">
				<div>
					<strong class="machine-access-name"><?php echo hsc($access->name);?></strong>
					<span class="cb-badge c2p-badge <?php echo hsc(isset($badge[$access->status]) ? $badge[$access->status] : '');?> machine-access-status"><?php echo hsc(isset($statuses[$access->status]) ? $statuses[$access->status] : $access->status);?></span>
					<div class="c2p-muted"><?php echo hsc(isset($powers[$access->powers]) ? $powers[$access->powers] : $access->powers);?><?php echo $access->software ? ' · '.hsc($access->software) : '';?></div>
					<div class="c2p-muted">
						<?php echo KText::_('MACHINE_ACCESS_FIELD_REQUESTED_BY', 'Asked by');?> <?php echo hsc($access->requested_by_name);?>, <?php echo hsc(KenedoTimeHelper::getFormatted($access->requested_at, 'date'));?>
						<?php if ($lastUsed !== null || $access->status === ConfigboxMachineAccess::STATUS_ACTIVE) { ?>
							· <?php echo KText::_('Last used');?>: <?php echo $lastUsed ? hsc(KenedoTimeHelper::getFormatted($lastUsed)) : KText::_('Never');?>
						<?php } ?>
					</div>
				</div>
				<?php if ($canAct && in_array($access->status, array(ConfigboxMachineAccess::STATUS_ACTIVE, ConfigboxMachineAccess::STATUS_PENDING), true)) { ?>
					<form method="post" action="<?php echo hsc($url('revoke'));?>" class="c2p-inline-form machine-access-revoke-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('machine-revoke-'.$aid, sprintf(KText::_('MACHINE_ACCESS_REVOKE_CONFIRM', 'End the access of %s? The system cannot sign in any more.'), $access->name));?>>
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="access_id" value="<?php echo $aid;?>" />
						<button type="submit" class="cb-btn cb-btn-outline button-machine-revoke">
							<?php echo ($access->status === ConfigboxMachineAccess::STATUS_PENDING) ? KText::_('MACHINE_ACCESS_WITHDRAW', 'Withdraw the request') : KText::_('MACHINE_ACCESS_REVOKE', 'End access');?>
						</button>
					</form>
				<?php } ?>
			</div>

			<?php if ($access->status === ConfigboxMachineAccess::STATUS_PENDING) { ?>
				<p class="c2p-muted machine-access-pending-note"><?php echo KText::_('MACHINE_ACCESS_PENDING_TEXT', 'Your request is with us. We write to you and to the technical contact as soon as it is decided; then you create the secret here.');?></p>
			<?php } ?>

			<?php if ($access->status === ConfigboxMachineAccess::STATUS_DECLINED) { ?>
				<p class="machine-access-declined-note"><?php echo KText::_('MACHINE_ACCESS_DECLINED_TEXT', 'We could not approve this request.');?> <?php echo hsc((string) $access->decision_note);?></p>
			<?php } ?>

			<?php if ($shown) { ?>
				<div class="c2p-machine-secret machine-access-secret" role="status">
					<strong><?php echo KText::_('MACHINE_ACCESS_SECRET_ONCE', 'Copy the secret now - it is shown only this once. Keep it like a password.');?></strong>
					<?php if (!empty($shown['secret'])) {
						$secretLabel = ($access->auth_method === ConfigboxMachineAccess::AUTH_API_KEY) ? KText::_('MACHINE_ACCESS_VALUE_API_KEY', 'API key') : KText::_('MACHINE_ACCESS_VALUE_SECRET', 'Client secret'); ?>
						<label><?php echo hsc($secretLabel);?></label>
						<?php $copyField('machine-access-secret-value', $shown['secret'], $secretLabel); ?>
					<?php } ?>
					<?php if (!empty($shown['punchoutSecret'])) { ?>
						<label><?php echo ($access->punchout_protocol === 'oci') ? KText::_('MACHINE_ACCESS_VALUE_OCI_PASSWORD', 'PunchOut password (PASSWORD)') : KText::_('MACHINE_ACCESS_VALUE_CXML_SECRET', 'PunchOut shared secret (SharedSecret)');?></label>
						<?php $copyField('machine-access-punchout-secret-value', $shown['punchoutSecret'], KText::_('MACHINE_ACCESS_VALUE_CXML_SECRET', 'PunchOut shared secret (SharedSecret)')); ?>
					<?php } ?>
				</div>
			<?php } ?>

			<?php if ($values) { ?>
				<?php if (empty($access->secret_set_at) && !$shown) { ?>
					<p class="c2p-agent-paused machine-access-needs-secret"><?php echo KText::_('MACHINE_ACCESS_NEEDS_SECRET', 'Approved. Create the secret now and enter it with the values below in your system.');?></p>
				<?php } ?>

				<details class="c2p-agent-fold machine-access-values"<?php echo (empty($access->secret_set_at) || $shown) ? ' open="open"' : '';?>>
					<summary><?php echo KText::_('MACHINE_ACCESS_VALUES_TITLE', 'What to enter in your system');?></summary>
					<dl class="c2p-agent-facts c2p-machine-values">
						<dt><?php echo KText::_('MACHINE_ACCESS_VALUE_TOKEN_URL', 'Token URL (OAuth 2.0, client credentials)');?></dt>
						<dd><?php $copyField('machine-access-token-url', $values['tokenUrl'], 'Token URL'); ?></dd>
						<dt><?php echo KText::_('MACHINE_ACCESS_VALUE_CLIENT_ID', 'Client ID');?></dt>
						<dd><?php $copyField('machine-access-client-id', $values['clientId'], 'Client ID'); ?></dd>
						<dt><?php echo KText::_('MACHINE_ACCESS_VALUE_AUTH', 'How the secret is sent');?></dt>
						<?php if ($values['authMethod'] === ConfigboxMachineAccess::AUTH_KEY) { ?>
							<dd class="machine-access-auth"><?php echo hsc(sprintf(KText::_('MACHINE_ACCESS_VALUE_AUTH_KEY_TEXT', 'private_key_jwt: the system signs a JWT with its private key (%s) and sends it as client_assertion, with client_assertion_type urn:ietf:params:oauth:client-assertion-type:jwt-bearer. iss and sub: the client ID; aud: the token URL; exp at most one hour ahead; a new jti every time.'), $values['algorithms']));?></dd>
						<?php } elseif ($values['authMethod'] === ConfigboxMachineAccess::AUTH_API_KEY) { ?>
							<dd class="machine-access-auth"><?php echo hsc(sprintf(KText::_('MACHINE_ACCESS_VALUE_AUTH_API_KEY_TEXT', 'API key in the header %s with every call - no token to fetch. In a Power Automate custom connector: security type "API Key", parameter label of your choice, parameter name %s, location Header.'), $values['apiKeyHeader'], $values['apiKeyHeader']));?></dd>
						<?php } else { ?>
							<dd class="machine-access-auth"><?php echo KText::_('MACHINE_ACCESS_VALUE_AUTH_TEXT', 'In the Authorization header (Basic) or in the body as client_secret. Grant type client_credentials.');?></dd>
						<?php } ?>
						<dt><?php echo KText::_('MACHINE_ACCESS_VALUE_SCOPE', 'Scope');?></dt>
						<dd><?php $copyField('machine-access-scope', $values['scope'], 'Scope'); ?></dd>
						<dt><?php echo KText::_('MACHINE_ACCESS_VALUE_MCP', 'MCP server (for agents)');?></dt>
						<dd><?php $copyField('machine-access-mcp-url', $values['mcpUrl'], 'MCP'); ?></dd>
						<dt><?php echo KText::_('MACHINE_ACCESS_VALUE_RESOURCE', 'Resource / audience');?></dt>
						<dd class="machine-access-resource"><code><?php echo hsc($values['resource']);?></code></dd>
						<?php if ($values['punchout']) { ?>
							<dt><?php echo ($values['punchout']['protocol'] === 'oci') ? KText::_('MACHINE_ACCESS_VALUE_OCI_URL', 'PunchOut catalog URL (OCI)') : KText::_('MACHINE_ACCESS_VALUE_CXML_URL', 'PunchOut setup URL (cXML)');?></dt>
							<dd><?php $copyField('machine-access-punchout-url', $values['punchout']['url'], 'PunchOut URL'); ?></dd>
							<dt><?php echo ($values['punchout']['protocol'] === 'oci') ? KText::_('MACHINE_ACCESS_VALUE_OCI_USER', 'User name (USERNAME)') : KText::_('MACHINE_ACCESS_VALUE_CXML_IDENTITY', 'Sender identity (Sender Identity; any domain)');?></dt>
							<dd><?php $copyField('machine-access-punchout-identity', $values['punchout']['identity'], 'Identity'); ?></dd>
							<dt><?php echo KText::_('MACHINE_ACCESS_VALUE_RETURN', 'Where the cart goes back to');?></dt>
							<dd class="machine-access-return"><?php echo ($values['punchout']['protocol'] === 'oci') ? KText::_('MACHINE_ACCESS_VALUE_RETURN_OCI', 'Your system sends HOOK_URL with every entry - nothing to set here.') : KText::_('MACHINE_ACCESS_VALUE_RETURN_CXML', 'Your system sends BrowserFormPost with every PunchOutSetupRequest - nothing to set here.');?></dd>
						<?php } ?>
						<dt><?php echo KText::_('MACHINE_ACCESS_VALUE_TEST', 'Try it from the command line');?></dt>
						<dd><?php $copyField('machine-access-test-command', ConfigboxMachineAccess::getTestCommand($access), 'curl'); ?></dd>
					</dl>
				</details>

				<?php if ($isFuture($access->secret_prev_until) && $access->auth_method === ConfigboxMachineAccess::AUTH_SECRET) { ?>
					<p class="c2p-muted machine-access-prev-secret"><?php echo hsc(sprintf(KText::_('MACHINE_ACCESS_PREV_SECRET_ENDS', 'The previous secret still works and ends at %s.'), KenedoTimeHelper::getFormatted($access->secret_prev_until)));?></p>
				<?php } ?>
				<?php if ($isFuture($access->punchout_prev_until)) { ?>
					<p class="c2p-muted machine-access-prev-punchout-secret"><?php echo hsc(sprintf(KText::_('MACHINE_ACCESS_PREV_PUNCHOUT_SECRET_ENDS', 'The previous PunchOut secret still works and ends at %s.'), KenedoTimeHelper::getFormatted($access->punchout_prev_until)));?></p>
				<?php } ?>

				<?php if ($canAct) { ?>
				<div class="c2p-form-actions machine-access-actions">
					<?php if ($access->auth_method === ConfigboxMachineAccess::AUTH_SECRET || empty($access->secret_set_at)) { ?>
					<form method="post" action="<?php echo hsc($url('secret'));?>" class="c2p-inline-form machine-access-secret-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('machine-secret-'.$aid, empty($access->secret_set_at) ? '' : KText::_('MACHINE_ACCESS_NEW_SECRET_CONFIRM_OVERLAP', 'Create a new secret? The old one works for the time you chose.'));?>>
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="access_id" value="<?php echo $aid;?>" />
						<input type="hidden" name="which" value="client" />
						<?php if (!empty($access->secret_set_at)) { $overlapSelect('machine-overlap-'.$aid); } ?>
						<button type="submit" class="cb-btn <?php echo empty($access->secret_set_at) ? 'cb-btn-primary' : 'cb-btn-outline';?> button-machine-secret">
							<?php echo empty($access->secret_set_at) ? KText::_('MACHINE_ACCESS_CREATE_SECRET', 'Create the secret') : KText::_('MACHINE_ACCESS_NEW_SECRET', 'New secret');?>
						</button>
					</form>
					<?php } elseif ($access->auth_method === ConfigboxMachineAccess::AUTH_API_KEY) { ?>
					<form method="post" action="<?php echo hsc($url('secret'));?>" class="c2p-inline-form machine-access-api-key-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('machine-api-key-'.$aid, KText::_('MACHINE_ACCESS_NEW_API_KEY_CONFIRM', 'Create a new API key? The old one stops working at once.'));?>>
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="access_id" value="<?php echo $aid;?>" />
						<input type="hidden" name="which" value="api_key" />
						<button type="submit" class="cb-btn cb-btn-outline button-machine-api-key">
							<?php echo KText::_('MACHINE_ACCESS_NEW_API_KEY', 'New API key');?>
						</button>
					</form>
					<?php } ?>
					<?php if ($values['punchout']) { ?>
						<form method="post" action="<?php echo hsc($url('secret'));?>" class="c2p-inline-form machine-access-punchout-secret-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('machine-po-secret-'.$aid, KText::_('MACHINE_ACCESS_NEW_PUNCHOUT_SECRET_CONFIRM_OVERLAP', 'Create a new PunchOut secret? The old one works for the time you chose.'));?>>
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
							<input type="hidden" name="access_id" value="<?php echo $aid;?>" />
							<input type="hidden" name="which" value="punchout" />
							<?php $overlapSelect('machine-po-overlap-'.$aid); ?>
							<button type="submit" class="cb-btn cb-btn-outline button-machine-punchout-secret">
								<?php echo KText::_('MACHINE_ACCESS_NEW_PUNCHOUT_SECRET', 'New PunchOut secret');?>
							</button>
						</form>
					<?php } ?>
					<button type="button" class="cb-btn cb-btn-outline button-machine-check" data-access-id="<?php echo $aid;?>" data-busy="<?php echo hsc(KText::_('MACHINE_ACCESS_CHECKING', 'Checking...'));?>">
						<span class="button-label"><?php echo KText::_('MACHINE_ACCESS_CHECK', 'Check the setup');?></span>
					</button>
				</div>
				<ul class="c2p-machine-checks machine-access-checks" hidden="hidden" aria-live="polite"></ul>

				<?php if (!empty($access->secret_set_at)) { ?>
				<details class="c2p-agent-fold machine-access-signin"<?php echo $form && isset($form['signin_'.$aid]) ? ' open="open"' : '';?>>
					<summary><?php echo KText::_('MACHINE_ACCESS_SIGNIN_TITLE', 'How the system signs in');?>: <span class="machine-access-signin-current"><?php echo hsc(array(
						ConfigboxMachineAccess::AUTH_SECRET  => KText::_('MACHINE_ACCESS_SIGNIN_SECRET', 'Client ID and secret'),
						ConfigboxMachineAccess::AUTH_KEY     => KText::_('MACHINE_ACCESS_SIGNIN_KEY', 'Client ID and a key (private_key_jwt)'),
						ConfigboxMachineAccess::AUTH_API_KEY => KText::_('MACHINE_ACCESS_SIGNIN_API_KEY', 'API key (for Power Automate and similar)'),
					)[$access->auth_method] ?? $access->auth_method);?></span></summary>
					<form method="post" action="<?php echo hsc($url('signin'));?>" class="c2p-form machine-access-signin-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('machine-signin-'.$aid);?>>
						<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="access_id" value="<?php echo $aid;?>" />
						<p class="c2p-muted"><?php echo KText::_('MACHINE_ACCESS_SIGNIN_HINT', 'Choose what your system supports. When you switch, what it used before stops working at once.');?></p>
						<?php $methods = array(
							ConfigboxMachineAccess::AUTH_SECRET  => array(KText::_('MACHINE_ACCESS_SIGNIN_SECRET', 'Client ID and secret'), KText::_('MACHINE_ACCESS_SIGNIN_SECRET_HINT', 'The usual way. A new secret is created and shown once.')),
							ConfigboxMachineAccess::AUTH_KEY     => array(KText::_('MACHINE_ACCESS_SIGNIN_KEY', 'Client ID and a key (private_key_jwt)'), KText::_('MACHINE_ACCESS_SIGNIN_KEY_HINT', 'No shared secret: the system keeps its private key, you register the public key or the address of its key set.')),
							ConfigboxMachineAccess::AUTH_API_KEY => array(KText::_('MACHINE_ACCESS_SIGNIN_API_KEY', 'API key (for Power Automate and similar)'), KText::_('MACHINE_ACCESS_SIGNIN_API_KEY_HINT', 'For connectors that cannot fetch a token. The key is created and shown once; it works until you replace it.')),
						); ?>
						<div class="c2p-field">
							<label for="machine-signin-<?php echo $aid;?>"><?php echo KText::_('MACHINE_ACCESS_SIGNIN_FIELD', 'Sign in with');?></label>
							<span class="cb-select">
								<select id="machine-signin-<?php echo $aid;?>" name="auth_method" class="cb-field machine-access-signin-method">
									<?php foreach ($methods as $method => $text) { ?>
										<option value="<?php echo hsc($method);?>"<?php echo ($access->auth_method === $method) ? ' selected="selected"' : '';?>><?php echo hsc($text[0]);?></option>
									<?php } ?>
								</select>
								<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
							</span>
							<ul class="c2p-muted machine-access-signin-methods">
								<?php foreach ($methods as $method => $text) { ?>
									<li><strong><?php echo hsc($text[0]);?>:</strong> <?php echo hsc($text[1]);?></li>
								<?php } ?>
							</ul>
						</div>
						<div class="c2p-field machine-access-key-fields">
							<label for="machine-pem-<?php echo $aid;?>"><?php echo KText::_('MACHINE_ACCESS_FIELD_PUBLIC_KEY', 'Public key');?> <span class="c2p-optional"><?php echo KText::_('MACHINE_ACCESS_FIELD_PUBLIC_KEY_HINT', 'PEM, RSA 2048+ or EC P-256/P-384 - for the key method');?></span></label>
							<textarea id="machine-pem-<?php echo $aid;?>" name="public_key_pem" rows="4" class="machine-access-pem font-monospace" placeholder="-----BEGIN PUBLIC KEY-----"></textarea>
							<label for="machine-jwks-<?php echo $aid;?>"><?php echo KText::_('MACHINE_ACCESS_FIELD_JWKS', 'Or the address of its key set (JWKS)');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
							<input type="url" id="machine-jwks-<?php echo $aid;?>" name="jwks_url" class="machine-access-jwks" placeholder="https://" />
						</div>
						<div class="c2p-form-actions">
							<button type="submit" class="cb-btn cb-btn-primary button-machine-signin">
								<?php echo KText::_('MACHINE_ACCESS_SIGNIN_SAVE', 'Switch');?>
							</button>
						</div>
					</form>
				</details>
				<?php } ?>

				<form method="post" action="<?php echo hsc($url('settings'));?>" class="c2p-agent-limits machine-access-settings-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('machine-settings-'.$aid);?>>
					<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					<input type="hidden" name="access_id" value="<?php echo $aid;?>" />
					<div class="c2p-agent-limits-title">
						<strong><?php echo KText::_('MACHINE_ACCESS_SETTINGS_TITLE', 'Limits and addresses');?></strong>
						<span class="c2p-muted"><?php echo ($access->kind === ConfigboxMachineAccess::KIND_COMPANY)
							? KText::_('MACHINE_ACCESS_LIMITS_HINT_COMPANY', 'Optional. An order above a limit is not placed: it waits for your company\'s approvers, like a buyer\'s order.')
							: (($access->kind === ConfigboxMachineAccess::KIND_PARTNER)
								? KText::_('MACHINE_ACCESS_LIMITS_HINT_PARTNER', 'Optional. An order above a limit is not placed: it waits until one of your colleagues approves it.')
								: KText::_('MACHINE_ACCESS_LIMITS_HINT_PERSONAL', 'Optional. An order above a limit is not placed: it waits in your account until you approve it.'));?></span>
					</div>
					<div class="c2p-agent-limits-fields">
						<?php if ($access->powers === ConfigboxMachineAccess::POWER_ORDERS) { ?>
							<div class="c2p-field">
								<label for="machine-limit-order-<?php echo $aid;?>"><?php echo KText::_('MACHINE_ACCESS_FIELD_LIMIT_ORDER', 'Largest single order');?> <span class="c2p-optional"><?php echo hsc($currency);?> <?php echo KText::_('AGENT_ORDER_NET', 'net');?></span></label>
								<input type="text" inputmode="decimal" id="machine-limit-order-<?php echo $aid;?>" name="order_limit_net" class="machine-access-limit-order" value="<?php echo hsc($money($access->order_limit_net));?>" placeholder="<?php echo hsc(KText::_('OAUTH_ORDER_LIMIT_PLACEHOLDER', 'no limit'));?>" data-amount="1" data-msg-amount="<?php echo hsc(KText::_('MACHINE_ACCESS_LIMIT_INVALID', 'Please enter an amount above zero, or leave the field empty for no limit.'));?>" />
							</div>
							<div class="c2p-field">
								<label for="machine-limit-month-<?php echo $aid;?>"><?php echo KText::_('MACHINE_ACCESS_FIELD_LIMIT_MONTH', 'Total per calendar month');?> <span class="c2p-optional"><?php echo hsc($currency);?> <?php echo KText::_('AGENT_ORDER_NET', 'net');?></span></label>
								<input type="text" inputmode="decimal" id="machine-limit-month-<?php echo $aid;?>" name="order_limit_month_net" class="machine-access-limit-month" value="<?php echo hsc($money($access->order_limit_month_net));?>" placeholder="<?php echo hsc(KText::_('OAUTH_ORDER_LIMIT_PLACEHOLDER', 'no limit'));?>" data-amount="1" data-msg-amount="<?php echo hsc(KText::_('MACHINE_ACCESS_LIMIT_INVALID', 'Please enter an amount above zero, or leave the field empty for no limit.'));?>" />
							</div>
						<?php } ?>
						<div class="c2p-field c2p-machine-ip-field">
							<label for="machine-ip-<?php echo $aid;?>"><?php echo KText::_('MACHINE_ACCESS_FIELD_IP', 'Only from these addresses');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
							<textarea id="machine-ip-<?php echo $aid;?>" name="ip_allowlist" rows="2" class="machine-access-ip" placeholder="203.0.113.7&#10;198.51.100.0/24"><?php echo hsc((string) $access->ip_allowlist);?></textarea>
						</div>
						<button type="submit" class="cb-btn cb-btn-primary button-machine-save-settings">
							<?php echo KText::_('MACHINE_ACCESS_SAVE', 'Save');?>
						</button>
					</div>
				</form>
				<?php } ?>
			<?php } ?>

		</div>
	<?php } ?>

	<?php if ($context['mayManage']) { ?>
		<details class="c2p-agent-fold c2p-panel-toggle machine-access-request"<?php echo $form ? ' open="open"' : '';?>>
			<summary class="cb-btn cb-btn-outline machine-access-request-toggle"><?php echo $instant ? KText::_('MACHINE_ACCESS_SET_UP', 'Set up a system') : KText::_('MACHINE_ACCESS_ASK', 'Ask for an access for a system');?></summary>

			<form method="post" action="<?php echo hsc($url('request'));?>" class="c2p-form machine-access-request-form"<?php echo ConfigboxXhrFormHelper::getFormAttributes('machine-request');?>>
				<?php echo ConfigboxXhrFormHelper::getSummaryHtml();?>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

				<p class="c2p-muted machine-access-form-intro"><?php echo $instant
					? KText::_('MACHINE_ACCESS_FORM_INSTANT', 'The access is set up as soon as you send this form. The secret is shown once, right here.')
					: KText::_('MACHINE_ACCESS_FORM_REQUEST', 'We look at every request and write to you and to the technical contact. Once it is approved you create the secret here.');?></p>

				<div class="c2p-grid">
					<div class="c2p-field c2p-col-6">
						<label for="machine-name"><?php echo KText::_('MACHINE_ACCESS_FIELD_NAME', 'Name of the access');?> <span class="c2p-required" aria-hidden="true">*</span></label>
						<input type="text" id="machine-name" name="machine_name" maxlength="<?php echo ConfigboxMachineAccess::NAME_MAX_LENGTH;?>" required="required" value="<?php echo hsc($formValue('name'));?>" placeholder="<?php echo hsc(KText::_('MACHINE_ACCESS_NAME_PLACEHOLDER', 'For example: SAP purchasing'));?>" />
					</div>
					<div class="c2p-field c2p-col-6">
						<label for="machine-software"><?php echo KText::_('MACHINE_ACCESS_FIELD_SOFTWARE', 'Which software');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
						<input type="text" id="machine-software" name="machine_software" maxlength="255" value="<?php echo hsc($formValue('software'));?>" placeholder="<?php echo hsc(KText::_('MACHINE_ACCESS_SOFTWARE_PLACEHOLDER', 'SAP Ariba, Coupa, Dynamics 365, our own ERP...'));?>" />
					</div>
					<div class="c2p-field c2p-col-12">
						<label for="machine-purpose"><?php echo KText::_('MACHINE_ACCESS_FIELD_PURPOSE', 'What it should do');?> <span class="c2p-required" aria-hidden="true">*</span></label>
						<textarea id="machine-purpose" name="machine_purpose" rows="3" maxlength="4000" required="required" placeholder="<?php echo hsc(KText::_('MACHINE_ACCESS_PURPOSE_PLACEHOLDER', 'For example: our ERP orders replacement parts every night when the stock runs low.'));?>"><?php echo hsc($formValue('purpose'));?></textarea>
					</div>
					<div class="c2p-field c2p-col-6">
						<label for="machine-contact-name"><?php echo KText::_('MACHINE_ACCESS_FIELD_CONTACT_NAME', 'Technical contact');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
						<input type="text" id="machine-contact-name" name="machine_contact_name" maxlength="255" value="<?php echo hsc($formValue('contact_name'));?>" />
					</div>
					<div class="c2p-field c2p-col-6">
						<label for="machine-contact-email"><?php echo KText::_('MACHINE_ACCESS_FIELD_CONTACT_EMAIL', 'E-mail of the technical contact');?> <span class="c2p-required" aria-hidden="true">*</span></label>
						<input type="email" id="machine-contact-email" name="machine_contact_email" maxlength="255" required="required" value="<?php echo hsc($formValue('contact_email'));?>" />
					</div>
					<div class="c2p-field c2p-col-6">
						<label for="machine-powers"><?php echo KText::_('MACHINE_ACCESS_FIELD_POWERS', 'What it may do');?></label>
						<span class="cb-select">
							<select class="cb-field" id="machine-powers" name="machine_powers">
								<?php foreach ($powers as $key => $label) {
									if ($key === ConfigboxMachineAccess::POWER_ORDERS && !$context['mayOrder']) { continue; } ?>
									<option value="<?php echo hsc($key);?>"<?php echo ($formValue('powers', 'quotes') === $key) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
								<?php } ?>
							</select>
							<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
						</span>
					</div>
					<div class="c2p-field c2p-col-6">
						<label for="machine-volume"><?php echo KText::_('MACHINE_ACCESS_FIELD_VOLUME', 'Expected volume');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
						<input type="text" id="machine-volume" name="machine_volume" maxlength="255" value="<?php echo hsc($formValue('volume'));?>" placeholder="<?php echo hsc(KText::_('MACHINE_ACCESS_VOLUME_PLACEHOLDER', 'For example: 20 orders a month'));?>" />
					</div>
					<div class="c2p-field c2p-col-6">
						<label for="machine-limit-order"><?php echo KText::_('MACHINE_ACCESS_FIELD_LIMIT_ORDER', 'Largest single order');?> <span class="c2p-optional"><?php echo hsc($currency);?> <?php echo KText::_('AGENT_ORDER_NET', 'net');?> · <?php echo KText::_('MACHINE_ACCESS_ONLY_ORDERS', 'when it may order');?></span></label>
						<input type="text" inputmode="decimal" id="machine-limit-order" name="machine_order_limit_net" value="<?php echo hsc($formValue('order_limit_net'));?>" placeholder="<?php echo hsc(KText::_('OAUTH_ORDER_LIMIT_PLACEHOLDER', 'no limit'));?>" data-amount="1" data-msg-amount="<?php echo hsc(KText::_('MACHINE_ACCESS_LIMIT_INVALID', 'Please enter an amount above zero, or leave the field empty for no limit.'));?>" />
					</div>
					<div class="c2p-field c2p-col-6">
						<label for="machine-limit-month"><?php echo KText::_('MACHINE_ACCESS_FIELD_LIMIT_MONTH', 'Total per calendar month');?> <span class="c2p-optional"><?php echo hsc($currency);?> <?php echo KText::_('AGENT_ORDER_NET', 'net');?> · <?php echo KText::_('MACHINE_ACCESS_ONLY_ORDERS', 'when it may order');?></span></label>
						<input type="text" inputmode="decimal" id="machine-limit-month" name="machine_order_limit_month_net" value="<?php echo hsc($formValue('order_limit_month_net'));?>" placeholder="<?php echo hsc(KText::_('OAUTH_ORDER_LIMIT_PLACEHOLDER', 'no limit'));?>" data-amount="1" data-msg-amount="<?php echo hsc(KText::_('MACHINE_ACCESS_LIMIT_INVALID', 'Please enter an amount above zero, or leave the field empty for no limit.'));?>" />
					</div>
					<?php if (count($punchoutChoices) > 1) { ?>
					<div class="c2p-field c2p-col-6">
						<label for="machine-punchout"><?php echo KText::_('MACHINE_ACCESS_FIELD_PUNCHOUT', 'PunchOut');?></label>
						<span class="cb-select">
							<select class="cb-field" id="machine-punchout" name="machine_punchout">
								<?php foreach ($punchoutChoices as $key => $label) { ?>
									<option value="<?php echo hsc($key);?>"<?php echo ($formValue('punchout') === $key) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
								<?php } ?>
							</select>
							<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
						</span>
					</div>
					<?php } ?>
					<div class="c2p-field c2p-col-6">
						<label for="machine-ip"><?php echo KText::_('MACHINE_ACCESS_FIELD_IP', 'Only from these addresses');?> <span class="c2p-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
						<textarea id="machine-ip" name="machine_ip_allowlist" rows="2" placeholder="203.0.113.7&#10;198.51.100.0/24"><?php echo hsc($formValue('ip_allowlist'));?></textarea>
					</div>
				</div>

				<div class="c2p-form-actions">
					<button type="submit" class="cb-btn cb-btn-primary button-machine-request">
						<?php echo $instant ? KText::_('MACHINE_ACCESS_SET_UP_SEND', 'Set up the access') : KText::_('AGENT_REQUEST_SEND', 'Send request');?>
					</button>
					<button type="button" class="cb-btn cb-btn-outline c2p-panel-close machine-access-request-close"><?php echo KText::_('AGENT_PANEL_CLOSE', 'Close');?></button>
				</div>
			</form>
		</details>
	<?php } ?>

	<script>
		(() => {
			const root = document.currentScript.closest('.c2p-machine-access');

			root.querySelectorAll('.button-machine-copy').forEach((copy) => {
				const field = copy.closest('.c2p-machine-value')?.querySelector('input');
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

			// "Check the setup": the gates the system's calls pass, asked now.
			root.querySelectorAll('.button-machine-check').forEach((button) => {
				const list = button.closest('.machine-access-item').querySelector('.machine-access-checks');
				const label = button.querySelector('.button-label');
				const idle = label.textContent;
				button.addEventListener('click', async () => {
					button.disabled = true;
					button.classList.add('is-busy');
					label.textContent = button.dataset.busy;
					try {
						const url = new URL(root.dataset.checkUrl, window.location.href);
						url.searchParams.set('access_id', button.dataset.accessId);
						const response = await fetch(url.toString(), {credentials: 'same-origin'});
						const answer = await response.json();
						list.replaceChildren(...(answer.checks ?? []).map((check) => {
							const item = document.createElement('li');
							item.className = check.ok ? 'is-ok' : 'is-problem';
							item.textContent = (check.ok ? '✓ ' : '✗ ') + check.label + (check.text ? ' - ' + check.text : '');
							return item;
						}));
						list.hidden = false;
					}
					finally {
						button.disabled = false;
						button.classList.remove('is-busy');
						label.textContent = idle;
					}
				});
			});
		})();
	</script>

</section>
