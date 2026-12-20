<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdmincustomerwebhooks */
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo KText::_('CWH_ADMIN_TITLE', 'Customer webhooks');?></h1>
	</div>

	<?php echo $this->contentAfterTitle;?>

	<div class="cb-customer-webhooks">

		<p class="cb-customer-webhooks-intro"><?php echo KText::_('CWH_ADMIN_INTRO', 'Webhooks your customers and sales partners set up themselves, in the AI agents tab of their account or through the API. Each delivery carries only what that account sees in its own area. You can pause one - the customer then cannot switch it on again - or delete it.');?></p>

		<p class="form-text cb-customer-webhooks-setting">
			<?php echo $this->enabled
				? hsc(sprintf(KText::_('CWH_ADMIN_SETTING_ON', 'Customers may set up webhooks, up to %s each.'), $this->max))
				: KText::_('CWH_ADMIN_SETTING_OFF', 'Customers may not set up webhooks at the moment - the ones below get no deliveries.');?>
			<a href="<?php echo hsc($this->urlSettings);?>"><?php echo KText::_('CWH_ADMIN_SETTING_LINK', 'Change it in the settings');?></a>
			· <a href="<?php echo hsc($this->urlStoreWebhooks);?>"><?php echo KText::_('CWH_ADMIN_STORE_LINK', 'Your own webhooks');?></a>
			· <a class="cb-customer-webhooks-data-shapes" href="<?php echo hsc(ConfigboxCustomerWebhookDocs::getPageUrl());?>" target="_blank" rel="noopener"><?php echo KText::_('CWH_ADMIN_REFERENCE_LINK', 'Data shapes of what they receive');?></a>
		</p>

		<div class="alert alert-danger cb-customer-webhooks-error" role="alert" hidden></div>

		<?php if (!$this->webhooks) { ?>
			<p class="cb-customer-webhooks-none"><?php echo KText::_('CWH_ADMIN_NONE', 'No customer has set up a webhook yet.');?></p>
		<?php } else { ?>
			<div class="table-responsive">
			<table class="table table-sm align-middle cb-customer-webhooks-table">
				<thead>
					<tr>
						<th scope="col"><?php echo KText::_('CWH_ADMIN_COL_OWNER', 'Customer');?></th>
						<th scope="col"><?php echo KText::_('CWH_ADMIN_COL_URL', 'Address');?></th>
						<th scope="col"><?php echo KText::_('CWH_ADMIN_COL_EVENTS', 'Events');?></th>
						<th scope="col"><?php echo KText::_('CWH_ADMIN_COL_STATE', 'State');?></th>
						<th scope="col"><?php echo KText::_('CWH_LAST_DELIVERY', 'Last delivery');?></th>
						<th scope="col"><span class="visually-hidden"><?php echo KText::_('API_KEY_COL_ACTION', 'Action');?></span></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ($this->webhooks as $hook) {
					$active = ((int) $hook->is_active === 1);
					?>
					<tr class="cb-customer-webhook" data-id="<?php echo (int) $hook->id;?>" data-active="<?php echo $active ? '1' : '0';?>">
						<td>
							<strong><?php echo hsc($hook->owner_name);?></strong>
							<?php if ((string) $hook->owner_company !== '') { ?><div class="form-text"><?php echo hsc($hook->owner_company);?></div><?php } ?>
							<?php if (!empty($hook->with_partner)) { ?><div class="form-text"><?php echo KText::_('CWH_ADMIN_WITH_PARTNER', 'Includes the sales partner\'s customers');?></div><?php } ?>
						</td>
						<td class="cb-customer-webhook-url"><code><?php echo hsc($hook->url);?></code><div class="form-text"><?php echo hsc($hook->title);?></div></td>
						<td>
							<?php foreach ($hook->event_keys as $key) { ?>
								<span class="badge cb-webhook-event-chip cb-customer-webhook-chip" title="<?php echo hsc($key);?>"><?php echo hsc(isset($this->eventLabels[$key]) ? $this->eventLabels[$key] : $key);?></span>
							<?php } ?>
						</td>
						<td class="cb-customer-webhook-state">
							<?php if ($active) { ?>
								<span class="badge text-bg-success"><?php echo KText::_('CWH_STATE_ACTIVE', 'Active');?></span>
							<?php } else { ?>
								<span class="badge text-bg-warning"><?php echo KText::_('CWH_STATE_PAUSED', 'Paused');?></span>
								<div class="form-text"><?php
									$by = (string) $hook->paused_by;
									echo ($by === ConfigboxCustomerWebhooks::PAUSED_STORE) ? KText::_('CWH_ADMIN_PAUSED_BY_STORE', 'by you')
										: (($by === ConfigboxCustomerWebhooks::PAUSED_AUTO) ? KText::_('CWH_ADMIN_PAUSED_BY_AUTO', 'after repeated failures') : KText::_('CWH_ADMIN_PAUSED_BY_OWNER', 'by the customer'));
								?></div>
							<?php } ?>
						</td>
						<td>
							<?php if ($hook->last_delivery_at) { ?>
								<?php echo hsc(KenedoTimeHelper::getFormatted($hook->last_delivery_at));?>
								<div class="form-text"><?php echo ((string) $hook->last_delivery_status === ConfigboxWebhookHelper::STATUS_OK) ? KText::_('CWH_LOG_DELIVERED', 'Delivered')
									: (((int) $hook->consecutive_failures > 1) ? hsc(sprintf(KText::_('CWH_ADMIN_FAILED_IN_ROW', 'Failed - %s in a row'), (int) $hook->consecutive_failures)) : KText::_('CWH_ADMIN_FAILED', 'Failed'));?></div>
							<?php } else { ?>
								<span class="form-text"><?php echo KText::_('CWH_LAST_NONE', 'none yet');?></span>
							<?php } ?>
						</td>
						<td class="text-end text-nowrap">
							<button type="button" class="btn btn-sm btn-outline-secondary trigger-customer-webhook" data-task="<?php echo $active ? 'pauseWebhook' : 'resumeWebhook';?>">
								<span class="cb-idle"><?php echo $active ? KText::_('CWH_PAUSE', 'Pause') : KText::_('CWH_RESUME', 'Switch on again');?></span>
								<span class="cb-busy-label"><?php echo KText::_('CWH_ADMIN_BUSY', 'One moment…');?></span>
							</button>
							<button type="button" class="btn btn-sm btn-outline-danger trigger-customer-webhook" data-task="deleteWebhook" data-confirm="<?php echo hsc(KText::_('CWH_ADMIN_DELETE_CONFIRM', 'Delete this customer\'s webhook? Nothing more is sent to it, and its delivery log goes too.'));?>">
								<span class="cb-idle"><?php echo KText::_('CWH_DELETE', 'Delete');?></span>
								<span class="cb-busy-label"><?php echo KText::_('CWH_ADMIN_BUSY', 'One moment…');?></span>
							</button>
						</td>
					</tr>
				<?php } ?>
				</tbody>
			</table>
			</div>
		<?php } ?>

	</div>

</div>
