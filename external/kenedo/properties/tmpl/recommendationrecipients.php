<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyRecommendationrecipients
 *
 * One list of accounts per audience of the recommendations (the list of Settings › Approvals,
 * accountlist.php). Once after the move from e-mail contacts (3.8.290): which addresses became
 * accounts and which were dropped.
 */

$name = $this->propertyName;
$config = ConfigboxRecommendationWorkflow::getRecipientConfig();
$rows = KenedoPropertyRecommendationrecipients::getRows();
$notice = ConfigboxRecommendationWorkflow::getConversionNotice();

if ($notice['converted'] || $notice['dropped']) {
	ConfigboxRecommendationWorkflow::clearConversionNotice();
}
?>
<div class="cb-approval-recipients cb-recommendation-recipients">
	<input type="hidden" name="<?php echo hsc($name.'[__sent]');?>" value="1" />

	<?php if ($notice['converted'] || $notice['dropped']) { ?>
		<div class="alert alert-warning cb-recommendation-recipients-notice" role="status">
			<p class="mb-2"><?php echo KText::_('RECOMMENDATION_RECIPIENTS_CONVERTED_INTRO', 'Recommendations now go to user accounts. The e-mail contacts named here before were changed as follows. This note is shown once.');?></p>
			<?php if ($notice['converted']) { ?>
				<p class="mb-1 fw-semibold"><?php echo KText::_('RECOMMENDATION_RECIPIENTS_CONVERTED_ACCOUNTS', 'Now listed with their account:');?></p>
				<ul class="mb-2 cb-recommendation-recipients-converted">
					<?php foreach ($notice['converted'] as $email) { ?>
						<li><?php echo hsc($email);?></li>
					<?php } ?>
				</ul>
			<?php } ?>
			<?php if ($notice['dropped']) { ?>
				<p class="mb-1 fw-semibold"><?php echo KText::_('RECOMMENDATION_RECIPIENTS_DROPPED', 'Removed - no account of your website has these addresses:');?></p>
				<ul class="mb-0 cb-recommendation-recipients-dropped">
					<?php foreach ($notice['dropped'] as $email) { ?>
						<li><?php echo hsc($email);?></li>
					<?php } ?>
				</ul>
			<?php } ?>
		</div>
	<?php } ?>

	<div class="cb-approval-recipients-rows">
		<?php foreach ($rows as $row => $rowLabel) { ?>
			<section class="cb-approval-recipients-row" data-row="<?php echo hsc($row);?>">
				<h4 class="cb-approval-recipients-kind"><?php echo hsc($rowLabel);?></h4>
				<?php
				$accountListIds = isset($config[$row]) ? $config[$row]['users'] : array();
				$accountListInput = $name.'['.$row.'][users][]';
				$accountListLabel = $rowLabel;
				$accountListEmpty = KText::_('RECOMMENDATION_RECIPIENTS_NOBODY_YET', 'Nobody yet. Add the people who act on these.');
				$accountListDomId = 'cb-recommendation-recipients-'.$row;
				$accountListBackOfficeHint = true;
				include __DIR__.'/accountlist.php';
				$accountListBackOfficeHint = false;
				?>
			</section>
		<?php } ?>
	</div>
	<?php if (ConfigboxBackOfficeAccounts::getOfferedNote() !== '') { ?>
		<p class="form-text"><?php echo hsc(ConfigboxBackOfficeAccounts::getOfferedNote());?></p>
	<?php } ?>
	<p class="form-text"><?php echo KText::_('RECOMMENDATION_RECIPIENTS_HINT', 'Without a supervisor, everybody listed sees the recommendations of their group in the back office, can take them, work on them and complete them, and gets a daily e-mail when new ones come in. With a supervisor, these are the people the supervisor hands them to first. Changes count once you save.');?></p>
</div>
