<?php 
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewUser */
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="account-head">
		<h1 class="page-title"><?php echo KText::_('Your Account')?></h1>
		<?php echo ConfigboxUserHelper::getSignedInBarHtml();?>
	</div>

	<?php if ($this->isTemporaryAccount) { ?>
		<div class="account-temporary-notice">
			<p><?php echo KText::_('Your account is temporary, when you provide your address, we set you up with a permanent customer account and send your password via email.');?></p>
			<p><?php echo KText::_('If you already have an account, please login to see your account information and order history.');?></p>
		</div>
	<?php } ?>

	<div class="row">

		<div class="col-md-6">
			<h2><?php echo KText::_('Billing Address');?></h2>

			<table>
				<tr>
					<td class="key"><?php echo KText::_('Company');?>:</td>
					<td><?php echo hsc($this->customer->billing_company_name);?></td>
				</tr>

				<tr>
					<td class="key"><?php echo KText::_('First Name');?>:</td>
					<td><?php echo hsc($this->customer->billing_first_name);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('Last Name');?>:</td>
					<td><?php echo hsc($this->customer->billing_last_name);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('Address 1');?>:</td>
					<td><?php echo hsc($this->customer->billing_address_line_1);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('Address 2');?>:</td>
					<td><?php echo hsc($this->customer->billing_address_line_2);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('ZIP Code');?>:</td>
					<td><?php echo hsc($this->customer->billing_postal_code);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('City');?>:</td>
					<td><?php echo hsc($this->customer->billing_city);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('Country');?>:</td>
					<td><?php echo hsc($this->customer->billing_country_name);?></td>
				</tr>
				<?php if ($this->customer->billing_state_id) { ?>
				<tr>
					<td class="key"><?php echo KText::_('State');?>:</td>
					<td><?php echo hsc($this->customer->billing_state_name);?></td>
				</tr>
				<?php } ?>
				<tr>
					<td class="key"><?php echo KText::_('Email');?>:</td>
					<td><?php echo hsc($this->customer->billing_email);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('Phone');?>:</td>
					<td><?php echo hsc($this->customer->billing_phone);?></td>
				</tr>
			</table>
		</div>

		<div class="col-md-6">
			<h2><?php echo KText::_('Shipping Address');?></h2>

			<table>
				<tr>
					<td class="key"><?php echo KText::_('Company');?>:</td>
					<td><?php echo hsc($this->customer->shipping_company_name);?></td>
				</tr>

				<tr>
					<td class="key"><?php echo KText::_('First Name');?>:</td>
					<td><?php echo hsc($this->customer->shipping_first_name);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('Last Name');?>:</td>
					<td><?php echo hsc($this->customer->shipping_last_name);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('Address 1');?>:</td>
					<td><?php echo hsc($this->customer->shipping_address_line_1);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('Address 2');?>:</td>
					<td><?php echo hsc($this->customer->shipping_address_line_2);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('ZIP Code');?>:</td>
					<td><?php echo hsc($this->customer->shipping_postal_code);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('City');?>:</td>
					<td><?php echo hsc($this->customer->shipping_city);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('Country');?>:</td>
					<td><?php echo hsc($this->customer->shipping_country_name);?></td>
				</tr>
				<?php if ($this->customer->shipping_state_id) { ?>
				<tr>
					<td class="key"><?php echo KText::_('State');?>:</td>
					<td><?php echo hsc($this->customer->shipping_state_name);?></td>
				</tr>
				<?php } ?>
				<tr>
					<td class="key"><?php echo KText::_('Email');?>:</td>
					<td><?php echo hsc($this->customer->shipping_email);?></td>
				</tr>
				<tr>
					<td class="key"><?php echo KText::_('Phone');?>:</td>
					<td><?php echo hsc($this->customer->shipping_phone);?></td>
				</tr>
			</table>
		</div>

	</div>

	<div class="wrapper-buttons">
		<a rel="nofollow" href="<?php echo $this->urlEditForm;?>" class="btn btn-primary button-change-address trigger-change-address"><?php echo KText::_('Change');?></a>
	</div>

	<?php if (count($this->orderRecords)) { ?>

		<h2><?php echo KText::_('Order History');?></h2>

		<table class="table">
			<tr>
				<th class="orders-id"><?php echo KText::_('Order ID');?></th>
				<th class="orders-date"><?php echo KText::_('Date');?></th>
				<?php if (ConfigboxConfiguratorApiHelper::canSeePricing()) { ?>
					<th class="orders-total"><?php echo KText::_('Total');?></th>
				<?php } ?>
				<th class="orders-status"><?php echo KText::_('Status');?></th>
				<th class="orders-actions"><?php echo KText::_('Actions');?></th>
			</tr>

			<?php foreach ($this->orderRecords as $orderRecord) { ?>
				<tr class="order-status-<?php echo intval($orderRecord->status);?>">
					<td class="orders-id"><?php echo (int)$orderRecord->id;?></td>
					<td class="orders-date"><?php echo hsc( KenedoTimeHelper::getFormatted($orderRecord->created_on) );?></td>
					<?php if (ConfigboxConfiguratorApiHelper::canSeePricing()) { ?>
						<td class="orders-total"><?php echo cbprice($orderRecord->payableAmount);?></td>
					<?php } ?>
					<td class="orders-status"><?php echo hsc($orderRecord->statusString);?></td>
					<td class="orders-actions">

						<?php if ($orderRecord->toUserOrders) { ?>
							<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&view=userorder&order_id='.(int)$orderRecord->id);?>"><?php echo KText::_('Display')?></a>
						<?php } else { ?>
							<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&view=cart&cart_id='.(int)$orderRecord->cart_id);?>"><?php echo KText::_('Display')?></a>
						<?php } ?>

						<?php if (ConfigboxPermissionHelper::isPermittedAction('removeOrderRecord', $orderRecord)) { ?>
							<?php // A form, not a link: removing changes something and takes a POST with the form token (KenedoController request guards). ?>
							<form method="post" action="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=user&view=user&task=removeOrder', true);?>" class="form-remove-order d-inline">
								<input type="hidden" name="cid[]" value="<?php echo (int)$orderRecord->id;?>" />
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<button type="submit" class="btn btn-link p-0 align-baseline button-remove-order"><?php echo KText::_('Remove')?></button>
							</form>
						<?php } ?>

						<?php if ($orderRecord->invoice_released) { ?>
							<span class="download-invoice">
								<a href="<?php echo KLink::getRoute('index.php?option=com_configbox&controller=invoice&output_mode=view_only&order_id='.(int)$orderRecord->id, true);?>"><?php echo KText::_('Download Invoice')?></a>
							</span>
						<?php } ?>
					</td>
				</tr>
			<?php } ?>
		</table>
	<?php } ?>

<?php
/**
 * CONNECTED ASSISTANTS. A customer can grant an AI assistant a standing credential to shop as them,
 * so this is where they see what it has been doing and turn it off. Shown only when they actually
 * have one - an empty panel about a feature you are not using is noise on every other visit.
 */
?>
<?php
// The way to "Account security": password, authenticator app, backup codes, passkeys.
$securityUser = ConfigboxUserHelper::getUser();
if ($securityUser && (int) $securityUser->is_temporary === 0 && !empty($securityUser->platform_user_id) && ConfigboxAccountSecurity::isAvailable()) { ?>
	<p class="account-security-link-wrapper">
		<a class="account-security-link" href="<?php echo ConfigboxAccountSecurity::getPageUrl();?>"><?php echo KText::_('ACCOUNT_SECURITY_TITLE', 'Account security');?></a>
		<span class="account-security-link-note text-muted"><?php echo KText::_('ACCOUNT_SECURITY_LINK_NOTE', 'Password, authenticator app, backup codes and passkeys.');?></span>
	</p>
<?php } ?>

<?php
// The way to "AI agents": what an assistant can do here, how to connect one, the request where the
// store enables accounts on request, and the limits of a connection.
$agentUser = ConfigboxUserHelper::getUser();
if ($agentUser && (int) $agentUser->is_temporary === 0 && ConfigboxAgentAccess::isSwitchedOn()) { ?>
	<p class="agent-access-link-wrapper">
		<a class="agent-access-link" href="<?php echo KLink::getRoute(ConfigboxAgentAccess::getPageLink(), false);?>"><?php echo KText::_('AGENT_ACCOUNT_LINK', 'Use an AI assistant with your account');?></a>
		<span class="agent-access-link-note text-muted"><?php echo KText::_('AGENT_ACCOUNT_LINK_NOTE', 'How to connect one, and what it may do.');?></span>
	</p>
<?php } ?>

<?php if (count($this->apiConnections)) { ?>

	<h2 class="api-connections-heading"><?php echo KText::_('Connected assistants');?></h2>

	<p class="api-connections-intro"><?php echo KText::_('These AI assistants can act in this store as you. Turning one off takes effect immediately.');?></p>

	<table class="table api-connections">
		<tr>
			<th class="connection-name"><?php echo KText::_('Assistant');?></th>
			<th class="connection-can"><?php echo KText::_('Can');?></th>
			<th class="connection-since"><?php echo KText::_('Connected');?></th>
			<th class="connection-last-used"><?php echo KText::_('Last used');?></th>
			<th class="connection-actions"></th>
		</tr>
		<?php foreach ($this->apiConnections as $connection) { ?>
			<tr class="<?php echo $connection->revoked ? 'connection-revoked' : 'connection-active';?>">
				<td class="connection-name">
					<?php echo hsc($connection->name);?>
					<?php if (!empty($connection->self_named)) { ?>
						<?php // A client that registered itself picked this name; nobody at the store checked it. ?>
						<small class="connection-self-named d-block text-muted"><?php echo KText::_('API_CONNECTION_SELF_NAMED', 'Name given by the application itself');?></small>
					<?php } ?>
				</td>
				<td class="connection-can">
					<?php
					// The scope string is the machine's vocabulary; say it the way the consent screen did.
					echo hsc(strpos((string) $connection->scopes, 'storefront:write') !== false
						? KText::_('Browse, configure and use your cart')
						: KText::_('Browse products and see your prices'));
					?>
				</td>
				<td class="connection-since"><?php echo $connection->created ? hsc(KenedoTimeHelper::getFormatted($connection->created)) : '';?></td>
				<td class="connection-last-used"><?php echo $connection->last_used ? hsc(KenedoTimeHelper::getFormatted($connection->last_used)) : KText::_('Never');?></td>
				<td class="connection-actions">
					<?php if ($connection->revoked) { ?>
						<span class="connection-off"><?php echo KText::_('Turned off');?></span>
					<?php } else { ?>
						<form method="post" action="<?php echo hsc($this->urlRevokeToken);?>" class="form-revoke-token">
							<input type="hidden" name="option" value="com_configbox" />
							<input type="hidden" name="controller" value="user" />
							<input type="hidden" name="task" value="revokeApiToken" />
							<input type="hidden" name="token_id" value="<?php echo (int) $connection->id;?>" />
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
							<button type="submit" class="btn btn-secondary button-revoke-token"><?php echo KText::_('Turn off');?></button>
						</form>
					<?php } ?>
				</td>
			</tr>
		<?php } ?>
	</table>

	<?php // What the assistants did - the customer's own part of the agent activity log. ?>
	<h3 class="api-activity-heading"><?php echo KText::_('AGENTLOG_TITLE', 'Agent activity');?></h3>

	<?php echo $this->apiActivity;?>

<?php } ?>

</div>