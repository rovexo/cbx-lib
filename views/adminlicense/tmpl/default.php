<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdminlicense */
$licence = ($this->entitlement !== null && isset($this->entitlement['licence'])) ? $this->entitlement['licence'] : array();
$domains = ($this->entitlement !== null && isset($this->entitlement['domains'])) ? $this->entitlement['domains'] : array();
?>
<div <?php echo $this->getViewAttributes();?> data-form-token="<?php echo hsc(ConfigboxFormTokenHelper::getToken());?>">

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
		<div class="cb-task-buttons">
			<?php if ($this->isEnforced) { ?>
				<button type="button" class="btn btn-primary trigger-licence-check-now">
					<span class="cb-licence-idle"><?php echo KText::_('LICENCE_BUTTON_CHECK_NOW', 'Check now');?></span>
					<span class="cb-licence-busy" hidden><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('LICENCE_CHECKING', 'Checking …');?></span>
				</button>
			<?php } ?>
			<?php if ($this->portalUrl !== '') { ?>
				<a class="btn btn-outline-secondary cb-licence-portal-link" href="<?php echo hsc($this->portalUrl);?>" target="_blank" rel="noopener"><?php echo KText::_('LICENCE_BUTTON_PORTAL', 'Open the client portal');?></a>
			<?php } ?>
		</div>
	</div>

	<div class="cb-licence-feedback" role="status" aria-live="polite"></div>

	<?php echo ConfigboxLicense::renderNotices($this->notices);?>

	<section class="card mb-4 cb-licence-summary">
		<div class="card-body">
			<h2 class="h5 card-title">
				<?php echo KText::_('LICENCE_SECTION_LICENCE', 'Your licence');?>
				<span class="badge <?php echo hsc($this->stateBadge);?> cb-licence-state" data-state="<?php echo hsc($this->state);?>"><?php echo hsc($this->stateLabel);?></span>
			</h2>
			<dl class="row mb-0 cb-licence-facts">
				<dt class="col-sm-4"><?php echo KText::_('SETTINGS_GROUP_LICENCE_KEY', 'Licence key');?></dt>
				<dd class="col-sm-8 cb-licence-key-ending"><?php echo ($this->licenseKey !== '') ? hsc("\u{2027}\u{2027}\u{2027}\u{2027}".KenedoPropertySecret::getEnding($this->licenseKey)) : KText::_('LICENCE_NO_KEY', 'No key entered yet');?></dd>

				<?php if (!empty($licence['holder'])) { ?>
					<dt class="col-sm-4"><?php echo KText::_('LICENCE_HOLDER', 'Licence holder');?></dt>
					<dd class="col-sm-8"><?php echo hsc($licence['holder']);?></dd>
				<?php } ?>

				<?php if (!empty($licence['termEnd'])) { ?>
					<dt class="col-sm-4"><?php echo KText::_('LICENCE_TERM', 'Term');?></dt>
					<dd class="col-sm-8 cb-licence-term"><?php echo hsc(ConfigboxLicense::formatDate($licence['termStart'] ?? '').' – '.ConfigboxLicense::formatDate($licence['termEnd']));?>
						<?php if (isset($licence['renews']) && !$licence['renews']) { ?>
							<span class="text-body-secondary">(<?php echo KText::_('LICENCE_NOT_RENEWING', 'not renewing');?>)</span>
						<?php } ?>
					</dd>
				<?php } ?>

				<dt class="col-sm-4"><?php echo KText::_('LICENCE_THIS_SITE', 'This site');?></dt>
				<dd class="col-sm-8 cb-licence-role"><?php echo hsc(ConfigboxLicense::getSiteHost());?> <span class="badge text-bg-secondary" data-role="<?php echo hsc($this->domainRole);?>"><?php echo hsc($this->domainRoleLabel);?></span></dd>

				<?php if (!empty($domains['primary']) && $this->domainRole !== 'primary') { ?>
					<dt class="col-sm-4"><?php echo KText::_('LICENCE_PRIMARY_DOMAIN', 'Licensed live site');?></dt>
					<dd class="col-sm-8"><?php echo hsc($domains['primary']);?></dd>
				<?php } ?>

				<dt class="col-sm-4"><?php echo KText::_('LICENCE_LAST_CHECK', 'Last checked');?></dt>
				<dd class="col-sm-8 cb-licence-last-check"><?php echo hsc($this->isEnforced ? $this->lastCheck : KText::_('LICENCE_NOT_LIVE_HINT', 'Licences are not checked yet - every add-on is available.'));?></dd>
			</dl>
		</div>
	</section>

	<section class="card mb-4 cb-licence-addons">
		<div class="card-body">
			<h2 class="h5 card-title"><?php echo KText::_('LICENCE_SECTION_ADDONS', 'Add-ons');?></h2>
			<p class="text-body-secondary small"><?php echo KText::_('LICENCE_ADDONS_INTRO', 'Everything else in CBX is part of your licence. When an add-on ends, its screens are hidden and its data is kept - it is all back when the add-on returns.');?></p>
			<div class="table-responsive">
				<table class="table align-middle mb-0">
					<thead>
						<tr>
							<th scope="col" class="w-25"><?php echo KText::_('LICENCE_COLUMN_ADDON', 'Add-on');?></th>
							<th scope="col"><?php echo KText::_('LICENCE_COLUMN_STATUS', 'Status');?></th>
							<th scope="col" class="text-end"><span class="visually-hidden"><?php echo KText::_('LICENCE_COLUMN_ACTIONS', 'Actions');?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($this->addons as $row) { ?>
							<tr class="cb-licence-addon" data-addon="<?php echo hsc($row['id']);?>" data-licensed="<?php echo $row['licensed'] ? '1' : '0';?>">
								<th scope="row"><?php echo hsc($row['name']);?></th>
								<td>
									<?php if ($row['licensed']) { ?>
										<span class="badge text-bg-success"><?php echo KText::_('LICENCE_ADDON_ON', 'In your licence');?></span>
										<?php if ($row['sourceLabel'] !== '') { ?>
											<span class="text-body-secondary small"><?php echo hsc($row['sourceLabel']);?></span>
										<?php } ?>
										<?php if ($row['daysLeft'] !== null) { ?>
											<span class="small cb-licence-days-left"><?php echo hsc(str_replace('{days}', (string) $row['daysLeft'], KText::_('LICENCE_DAYS_LEFT', '{days} days left')));?></span>
										<?php } elseif ($row['until'] !== '') { ?>
											<span class="text-body-secondary small"><?php echo hsc(str_replace('{date}', $row['until'], KText::_('LICENCE_UNTIL', 'until {date}')));?></span>
										<?php } ?>
									<?php } else { ?>
										<span class="badge text-bg-secondary"><?php echo KText::_('LICENCE_NOT_IN_LICENCE_SHORT', 'Not in your licence');?></span>
										<?php if ($row['ended'] !== '') { ?>
											<span class="text-body-secondary small"><?php echo hsc(str_replace('{date}', $row['ended'], KText::_('LICENCE_ENDED_ON', 'ended on {date}')));?></span>
										<?php } ?>
									<?php } ?>
								</td>
								<td class="text-end"><div class="d-flex flex-wrap gap-2 justify-content-end">
									<?php if ($row['canExport']) { ?>
										<a class="btn btn-sm btn-outline-secondary cb-licence-export" href="<?php echo hsc($row['exportUrl']);?>"><?php echo KText::_('LICENCE_BUTTON_EXPORT', 'Download the data of this add-on');?></a>
									<?php } ?>
									<?php if (!$row['licensed'] && $row['previewUrl'] !== '') { ?>
										<a class="btn btn-sm btn-primary cb-licence-try-free" href="<?php echo hsc($row['previewUrl']);?>" target="_blank" rel="noopener"><?php echo KText::_('LICENCE_BUTTON_TRY_FREE', 'Try free for 4 weeks');?></a>
									<?php } ?>
									<?php if ($row['orderUrl'] !== '' && (!$row['licensed'] || $row['source'] === 'preview')) { ?>
										<a class="btn btn-sm <?php echo $row['licensed'] ? 'btn-primary cb-licence-keep-it' : 'btn-outline-primary cb-licence-order';?>" href="<?php echo hsc($row['orderUrl']);?>" target="_blank" rel="noopener"><?php echo $row['licensed'] ? KText::_('LICENCE_BUTTON_KEEP_IT', 'Keep it') : hsc(str_replace('{addon}', $row['name'], KText::_('LICENCE_BUTTON_ORDER', 'Order {addon}')));?></a>
									<?php } ?>
								</div></td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
		</div>
	</section>

	<section class="card mb-4 cb-licence-key-form">
		<div class="card-body">
			<h2 class="h5 card-title"><?php echo KText::_('SETTINGS_GROUP_LICENCE_KEY', 'Licence key');?></h2>
			<form action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&output_mode=view_only', false));?>" method="post" class="d-flex gap-2 flex-wrap">
				<?php // The stored key is never put into the page: the placeholder says that one is stored and how it ends. ?>
				<input class="form-control w-auto flex-grow-1" type="text" name="license_key" autocomplete="off" aria-label="<?php echo hsc(KText::_('SETTINGS_GROUP_LICENCE_KEY', 'Licence key'));?>" placeholder="<?php echo hsc(($this->licenseKey !== '') ? sprintf(KText::_('KENEDO_SECRET_STORED_REPLACE_HINT', 'Stored - ends in %s. Enter a new key to replace it.'), "\u{2027}\u{2027}\u{2027}\u{2027}".KenedoPropertySecret::getEnding($this->licenseKey)) : KText::_('Please enter your license key.'));?>" value="" />
				<a class="btn btn-primary trigger-store-license-key"><?php echo KText::_('Save');?></a>
				<input type="hidden" name="option" value="<?php echo hsc($this->component);?>" />
				<input type="hidden" name="controller" value="<?php echo hsc($this->controllerName);?>" />
				<input type="hidden" name="task" value="storeLicenseKey" />

				<input type="hidden"
					   id="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenName());?>"
					   name="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenName());?>"
					   value="<?php echo hsc(KenedoPlatform::p()->getCsrfTokenValue());?>" />
			</form>
		</div>
	</section>

</div>
