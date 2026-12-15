<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyApprovalrecipients
 *
 * One list of accounts per kind of approval, the first for every kind that names nobody of its own.
 * Add picks any account of the site (searchable), Remove takes one off. A kind without people of its
 * own says that those of every kind decide it.
 *
 * Once after the move to accounts only (3.8.285): what was converted and which addresses were
 * dropped (ConfigboxApprovalRecipients::getConversionNotice()).
 */

$name = $this->propertyName;
$config = ConfigboxApprovalRecipients::getConfig();
$rows = KenedoPropertyApprovalrecipients::getRows();
$notice = ConfigboxApprovalRecipients::getConversionNotice();

if ($notice['converted'] || $notice['dropped']) {
	ConfigboxApprovalRecipients::clearConversionNotice();
}
?>
<div class="cb-approval-recipients">
	<input type="hidden" name="<?php echo hsc($name.'[__sent]');?>" value="1" />

	<?php if ($notice['converted'] || $notice['dropped']) { ?>
		<div class="alert alert-warning cb-approval-recipients-notice" role="status">
			<p class="mb-2"><?php echo KText::_('APPROVALS_RECIPIENTS_CONVERTED_INTRO', 'Approvals are now decided by user accounts only. E-mail addresses and website groups that were named here before were changed as follows. This note is shown once.');?></p>
			<?php if ($notice['converted']) { ?>
				<p class="mb-1 fw-semibold"><?php echo KText::_('APPROVALS_RECIPIENTS_CONVERTED_ACCOUNTS', 'Now listed with their account - they can decide:');?></p>
				<ul class="mb-2 cb-approval-recipients-converted">
					<?php foreach ($notice['converted'] as $item) { ?>
						<li><?php echo hsc(ConfigboxApprovalRecipients::getAccountLabel((object) $item));?></li>
					<?php } ?>
				</ul>
			<?php } ?>
			<?php if ($notice['dropped']) { ?>
				<p class="mb-1 fw-semibold"><?php echo KText::_('APPROVALS_RECIPIENTS_DROPPED', 'Removed - no account of your website has these addresses:');?></p>
				<ul class="mb-0 cb-approval-recipients-dropped">
					<?php foreach ($notice['dropped'] as $email) { ?>
						<li><?php echo hsc($email);?></li>
					<?php } ?>
				</ul>
			<?php } ?>
		</div>
	<?php } ?>

	<div class="cb-approval-recipients-rows">
		<?php foreach ($rows as $row => $rowLabel) {
			$isDefault = ($row === ConfigboxApprovalRecipients::DEFAULT_ROW);
			?>
			<section class="cb-approval-recipients-row" data-row="<?php echo hsc($row);?>">
				<input type="hidden" name="<?php echo hsc($name.'[__rows][]');?>" value="<?php echo hsc($row);?>" />
				<h4 class="cb-approval-recipients-kind"><?php echo hsc($rowLabel);?></h4>
				<?php
				$accountListIds = isset($config[$row]) ? $config[$row]['users'] : array();
				$accountListInput = $name.'['.$row.'][users][]';
				$accountListLabel = $rowLabel;
				$accountListEmpty = $isDefault
					? KText::_('APPROVALS_RECIPIENTS_NOBODY_YET', 'Nobody yet. Add the people who decide.')
					: KText::_('APPROVALS_RECIPIENTS_FALLBACK_EVERY_KIND', 'Nobody of its own: the people of every kind decide.');
				$accountListDomId = 'cb-approval-recipients-'.$row;
				include __DIR__.'/accountlist.php';
				?>
			</section>
		<?php } ?>
	</div>
	<p class="form-text"><?php echo KText::_('APPROVALS_RECIPIENTS_HINT_ACCOUNTS', 'Everybody listed can approve and decline, gets one e-mail for each new request in their own language and finds it on the Approvals page. Whoever decides first decides. Changes count once you save.');?></p>
</div>
