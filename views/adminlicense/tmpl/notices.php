<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Licence notices (ConfigboxLicense::getNotices() / getNotLicensedNotice()), rendered by
 * ConfigboxLicense::renderNotices() - on the dashboard, the licence screen, an add-on's screens and in
 * place of an add-on's screen or settings group. Back office only.
 *
 * @var array[] $notices
 * @var bool $asCard The "not in your licence" card in place of a screen
 */
$alertClasses = array('info' => 'alert-info', 'warning' => 'alert-warning', 'danger' => 'alert-danger');
?>
<div class="cb-licence-notices" data-form-token="<?php echo hsc(ConfigboxFormTokenHelper::getToken());?>">
	<?php foreach ($notices as $notice) { ?>
		<div class="alert <?php echo $alertClasses[$notice['level']] ?? 'alert-info';?> cb-licence-notice cb-licence-notice-<?php echo hsc($notice['key']);?><?php echo $asCard ? ' cb-licence-card' : '';?>" role="status" data-notice="<?php echo hsc($notice['key']);?>"<?php echo $notice['addon'] !== '' ? ' data-addon="'.hsc($notice['addon']).'"' : '';?>>
			<div class="cb-licence-notice-body">
				<strong class="d-block cb-licence-notice-title"><?php echo hsc($notice['title']);?></strong>
				<?php if ($notice['text'] !== '') { ?>
					<span class="d-block cb-licence-notice-text"><?php echo hsc($notice['text']);?></span>
				<?php } ?>
			</div>
			<?php if (count($notice['buttons'])) { ?>
				<div class="d-flex flex-wrap gap-2 mt-2 cb-licence-notice-buttons">
					<?php foreach ($notice['buttons'] as $i => $button) { ?>
						<?php if (strpos($button['class'], 'trigger-') === 0) { ?>
							<button type="button" class="btn btn-sm <?php echo $i === 0 ? 'btn-primary' : 'btn-outline-secondary';?> <?php echo hsc($button['class']);?>">
								<span class="cb-licence-idle"><?php echo hsc($button['label']);?></span>
								<span class="cb-licence-busy" hidden><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo ($button['class'] === 'trigger-licence-check-now') ? KText::_('LICENCE_CHECKING', 'Checking …') : KText::_('LICENCE_WORKING', 'One moment …');?></span>
							</button>
						<?php } else { ?>
							<a class="btn btn-sm <?php echo $i === 0 ? 'btn-primary' : 'btn-outline-primary';?> <?php echo hsc($button['class']);?>" href="<?php echo hsc($button['url']);?>" target="_blank" rel="noopener"><?php echo hsc($button['label']);?></a>
						<?php } ?>
					<?php } ?>
				</div>
			<?php } ?>
		</div>
	<?php } ?>
</div>
