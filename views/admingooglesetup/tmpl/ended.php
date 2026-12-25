<?php
defined('CB_VALID_ENTRY') or die();
/**
 * In place of the steps: Google ended the connection.
 *
 * @var $this ConfigboxViewAdmingooglesetup
 */
?>
<div class="cb-google-ended">
	<div class="alert alert-warning" role="status">
		<strong><?php echo hsc(KText::_('GOOGLE_SETUP_ENDED_TITLE', 'Your store is no longer connected to Google.'));?></strong>
		<?php echo hsc(KText::_('GOOGLE_SETUP_ENDED_TEXT', 'What you published there goes on working. You need the connection only to check or change the set-up.'));?>
	</div>
	<p><?php echo hsc(KText::_('GOOGLE_SETUP_ENDED_WHY', 'If this happens after seven days, your app at Google is still in testing: click Publish app under Audience.'));?>
		<a class="cb-google-cloud-link" href="<?php echo hsc($this->cloudUrls['audience']);?>" target="_blank" rel="noopener">Audience</a></p>
	<form method="post" class="cb-google-connect-form">
		<input type="hidden" name="client_id" value="<?php echo hsc((string) $this->connection->client_id);?>" />
		<input type="hidden" name="client_secret" value="" />
		<button type="submit" class="btn btn-primary" disabled="disabled"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true" hidden="hidden"></span><?php echo hsc(KText::_('GOOGLE_SETUP_CONNECT_AGAIN', 'Connect again'));?></button>
	</form>
	<details class="cb-tracking-raw cb-google-other-client">
		<summary><?php echo hsc(KText::_('GOOGLE_SETUP_OTHER_CLIENT', 'Use another client'));?></summary>
		<?php $this->renderView('connect');?>
	</details>
</div>
