<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * What would be sent to the software vendor, word for word: filled by relayPreviewAjax. An opt-in whose payload
 * can be read is one people turn on.
 */
?>
<details class="cbr-fold cadv-relay-preview" data-cadv-relay-preview-box data-text-nothing="<?php echo hsc(KText::_('CHAT_RELAY_PREVIEW_NOTHING', 'Nothing is pending - every recommendation for the software vendor has been sent and has not changed since. New or changed ones appear here.'));?>" hidden>
	<summary><span class="fa fa-chevron-right cbr-chevron" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATIONS_RELAY_ENVELOPE', 'What would be sent, word for word');?></summary>
	<div class="cbr-fold-body">
		<p class="cbr-muted"><?php echo KText::_('The install is identified by a hash of the licence key and this site\'s address; a second hash of the key, shown shortened here, proves it. The key itself never leaves. The quotes are the visitors\' words from the journal; usage numbers are running totals.');?></p>
		<p class="cbr-muted cadv-relay-preview-more" hidden></p>
		<pre class="cadv-relay-json"></pre>
	</div>
</details>
