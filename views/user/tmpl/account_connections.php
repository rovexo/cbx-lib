<?php
defined('CB_VALID_ENTRY') or die();
/**
 * CONNECTED ASSISTANTS. A customer can grant an AI assistant a standing credential to shop as them, so this is
 * where they see what it has been doing and turn it off. Shown only when they actually have one - an empty panel
 * about a feature you are not using is noise on every other visit.
 * @var $this ConfigboxViewUser
 */
if (!count($this->apiConnections)) {
	return;
}
?>
<section class="cb-account-section cb-account-connections" aria-labelledby="cb-account-connections-title">

	<h2 class="cb-title api-connections-heading" id="cb-account-connections-title"><?php echo KText::_('Connected assistants');?></h2>

	<p class="cb-account-intro api-connections-intro"><?php echo KText::_('These AI assistants can act in this store as you. Turning one off takes effect immediately.');?></p>

	<div class="cb-card cb-account-table-card">
		<table class="cb-account-table api-connections">
			<thead>
				<tr>
					<th scope="col" class="connection-name"><?php echo KText::_('Assistant');?></th>
					<th scope="col" class="connection-can"><?php echo KText::_('Can');?></th>
					<th scope="col" class="connection-since"><?php echo KText::_('Connected');?></th>
					<th scope="col" class="connection-last-used"><?php echo KText::_('Last used');?></th>
					<th scope="col" class="connection-actions"><span class="visually-hidden"><?php echo KText::_('Actions');?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->apiConnections as $connection) { ?>
					<tr class="<?php echo $connection->revoked ? 'connection-revoked' : 'connection-active';?>">
						<td class="connection-name">
							<?php echo hsc($connection->name);?>
							<?php if (!empty($connection->self_named)) { ?>
								<?php // A client that registered itself picked this name; nobody at the store checked it. ?>
								<small class="connection-self-named"><?php echo KText::_('API_CONNECTION_SELF_NAMED', 'Name given by the application itself');?></small>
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
								<span class="cb-badge cb-badge-quiet connection-off"><?php echo KText::_('Turned off');?></span>
							<?php } else { ?>
								<form method="post" action="<?php echo hsc($this->urlRevokeToken);?>" class="form-revoke-token">
									<input type="hidden" name="option" value="com_configbox" />
									<input type="hidden" name="controller" value="user" />
									<input type="hidden" name="task" value="revokeApiToken" />
									<input type="hidden" name="token_id" value="<?php echo (int) $connection->id;?>" />
									<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
									<button type="submit" class="cb-btn cb-btn-outline cb-btn-sm button-revoke-token"><?php echo KText::_('Turn off');?></button>
								</form>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>

	<?php // What the assistants did - the customer's own part of the agent activity log. ?>
	<h3 class="cb-title api-activity-heading"><?php echo KText::_('AGENTLOG_TITLE', 'Agent activity');?></h3>

	<?php echo $this->apiActivity;?>

</section>
