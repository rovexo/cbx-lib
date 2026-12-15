<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * What is shared with the software vendor - one of the sections under the backlog. Came over from
 * the Conversation Insights screen when that was merged into this one.
 */
?>
	<?php // The vendor-relay transparency block. The research-backed rule: an opt-in whose
	      // payload can be INSPECTED is one people actually turn on - so the exact envelope is
	      // one click away, before and after opting in, and the last run's outcome is always
	      // on screen. ?>
	<div class="cadv-panel cadv-relay">

		<div class="cadv-panel-head">
			<h2><?php echo KText::_('Sharing with the software vendor');?></h2>
			<p class="cadv-panel-hint"><?php echo KText::_('The recommendations addressed to the software vendor - feature proposals and capability gaps, with the visitor quotes that back them - can be sent to the vendor automatically after each analysis run. Strictly opt-in; the preview shows the exact data that would leave this site.');?></p>
		</div>

		<div class="cadv-relay-status">
			<?php if ($this->relay['enabled']) { ?>
				<span class="cadv-chip cadv-hue-selection"><?php echo KText::_('sending is ON');?></span>
				<span class="cadv-muted"><?php echo hsc(KText::sprintf('to %s', $this->relay['url']));?></span>
				<?php if ($this->relay['lastError'] !== '') { ?>
					<span class="cadv-chip cadv-hue-error"><?php echo KText::_('last attempt failed');?></span>
					<span class="cadv-muted"><?php echo hsc($this->relay['lastError']);?></span>
				<?php } elseif ($this->relay['lastAt'] !== '') { ?>
					<span class="cadv-muted"><?php echo hsc(KText::sprintf('Last sent: %s recommendation(s) on %s (UTC).', ($this->relay['lastCount'] !== '') ? $this->relay['lastCount'] : '0', $this->relay['lastAt']));?></span>
				<?php } else { ?>
					<span class="cadv-muted"><?php echo KText::_('Nothing sent yet - the next analysis run sends what is pending.');?></span>
				<?php } ?>
			<?php } else { ?>
				<span class="cadv-chip cadv-hue-neutral"><?php echo KText::_('sending is OFF');?></span>
				<span class="cadv-muted"><?php echo KText::_('Nothing leaves this site.');?></span>
			<?php } ?>

			<span class="cadv-muted cadv-relay-pending">
				<?php echo hsc(KText::sprintf('%s recommendation(s) currently pending.', $this->relay['pending']));?>
			</span>

			<?php if ($this->relay['enabled'] && $this->relay['retryAfter'] !== '' && $this->relay['retryAfter'] > gmdate('Y-m-d H:i:s')) { ?>
				<span class="cadv-muted"><?php echo hsc(KText::sprintf('The vendor\'s endpoint asked to wait; the next attempt is after %s (UTC).', $this->relay['retryAfter']));?></span>
			<?php } ?>

			<?php if ($this->relay['rejected'] > 0) { ?>
				<span class="cadv-chip cadv-hue-error"><?php echo hsc(KText::sprintf('%s refused', $this->relay['rejected']));?></span>
				<span class="cadv-muted"><?php echo KText::_('The vendor\'s endpoint refused these recommendations. They are not sent again until they change.');?></span>
			<?php } ?>
		</div>

		<div class="cadv-relay-actions">
			<button type="button" class="cadv-button-quiet" data-cadv-relay-preview>
				<span class="cadv-preview-idle"><?php echo KText::_('Preview exactly what would be sent');?></span>
				<span class="cadv-preview-busy"><?php echo KText::_('Collecting…');?></span>
			</button>
			<a class="cadv-muted" href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminconfig', false).'#property-name-ai_start');?>"><?php echo KText::_('Change the setting');?></a>
			<span class="cadv-relay-error cadv-draft-error" role="status"></span>
		</div>

		<details class="cadv-relay-preview" data-cadv-relay-preview-box data-text-nothing="<?php echo hsc(KText::_('CHAT_RELAY_PREVIEW_NOTHING', 'Nothing is pending - every recommendation for the software vendor has been sent and has not changed since. New or changed ones appear here.'));?>" hidden>
			<summary><?php echo KText::_('The envelope, verbatim');?></summary>
			<p class="cadv-muted cadv-relay-preview-note"><?php echo KText::_('The install is identified by a hash of the licence key and this site\'s address; a second hash of the key, shown shortened here, proves it. The key itself never leaves. The quotes are the visitors\' words from the journal; usage numbers are running totals.');?></p>
			<p class="cadv-muted cadv-relay-preview-more" hidden></p>
			<pre class="cadv-relay-json"></pre>
		</details>

	</div>
