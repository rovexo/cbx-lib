<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The tab "For the software vendor": what sending does here, then the wishes by where they stand.
 */
$relay = $this->relay;
?>
<?php if ($relay || $this->selectionActions) { ?>
	<div class="cbr-strip" data-cbr-strip>
		<?php if ($relay) { ?>
		<section class="cbr-note cbr-note--info cadv-relay" data-cbr-relay="<?php echo $relay['enabled'] ? 'on' : 'off';?>">
			<span class="cbr-note-icon fa fa-eye" aria-hidden="true"></span>
			<div class="cbr-note-text">
				<?php if ($relay['enabled']) { ?>
					<strong><?php echo KText::_('RECOMMENDATIONS_RELAY_ON', 'These go to the software vendor by themselves.');?></strong>
					<p><?php echo KText::_('RECOMMENDATIONS_RELAY_ON_TEXT', 'New and changed ones are sent after each analysis.');?>
				<?php } else { ?>
					<strong><?php echo KText::_('RECOMMENDATIONS_RELAY_OFF', 'Nothing leaves your store unless you send it.');?></strong>
					<p><?php echo KText::_('RECOMMENDATIONS_RELAY_OFF_TEXT', 'These are wishes for CBX itself. Automatic sending is off.');?>
				<?php } ?>
				<?php if ($this->canEditSettings) { ?>
					<a href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminconfig', false).'#property-name-ai_start');?>"><?php echo KText::_('Change the setting');?></a>
				<?php } ?></p>
				<?php if ($relay['enabled'] && $relay['lastError'] !== '') { ?>
					<p class="cbr-bad"><?php echo KText::_('RECOMMENDATIONS_RELAY_FAILED', 'The last attempt failed:');?> <?php echo hsc($relay['lastError']);?></p>
				<?php } elseif ($relay['lastAt'] !== '') { ?>
					<p><?php echo hsc(sprintf(KText::_('RECOMMENDATIONS_RELAY_LAST', 'Last sent on %1$s: %2$s'), $this->formatTime($relay['lastAt']), ($relay['lastCount'] !== '') ? $relay['lastCount'] : '0'));?></p>
				<?php } ?>
				<?php if ($relay['enabled'] && $relay['retryAfter'] !== '' && $relay['retryAfter'] > gmdate('Y-m-d H:i:s')) { ?>
					<p><?php echo hsc(sprintf(KText::_('RECOMMENDATIONS_RELAY_RETRY', 'The vendor asked to wait. The next attempt is after %s.'), $this->formatTime($relay['retryAfter'])));?></p>
				<?php } ?>
				<?php if ($relay['rejected'] > 0) { ?>
					<p class="cbr-bad"><?php echo hsc(sprintf(KText::_('RECOMMENDATIONS_RELAY_REFUSED', 'The vendor did not take %s of them. They are not sent again until they change.'), $relay['rejected']));?></p>
				<?php } ?>
				<p class="cbr-bad cadv-relay-error" role="alert" hidden></p>
			</div>
			<?php echo $this->getBusyButton(KText::_('RECOMMENDATIONS_RELAY_PREVIEW', 'See what would be sent'), array('type' => 'button', 'class' => 'btn btn-outline-secondary cbr-button', 'data-cadv-relay-preview' => ''), '', KText::_('Collecting…'));?>
		</section>
		<?php } else { ?>
			<?php $this->renderView('selectionhint');?>
		<?php } ?>
		<?php $this->renderView('selection');?>
	</div>
<?php } ?>

<?php if ($relay) { ?>
	<?php $this->renderView('relay');?>
<?php } ?>

<?php $this->renderView('pills');?>

<?php $this->renderView('list');?>
