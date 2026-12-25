<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyGeolocationtest
 */
$problem = ConfigboxGeolocation::getLastProblem();
$address = (string) ConfigboxLocationHelper::getClientAddress();
$onlyThisVisitor = array();
foreach (ConfigboxGeolocationProviderRegistry::getProviders() as $key => $provider) {
	if ($provider->knowsOnlyThisVisitor()) {
		$onlyThisVisitor[] = $key;
	}
}
?>
<div class="cb-geo-test" data-cb-geo-test data-only-this-visitor="<?php echo hsc(implode(',', $onlyThisVisitor));?>" data-text-failed="<?php echo hsc(KText::_('GEOLOCATION_REQUEST_FAILED', 'That did not work. Check your connection and try it again.'));?>">
	<?php foreach (ConfigboxGeolocationProviderRegistry::getSkippedFiles() as $file => $reason) { ?>
		<div class="alert alert-warning cb-geo-skipped"><?php echo hsc(sprintf(KText::_('GEOLOCATION_FILE_SKIPPED', 'The file %1$s is not offered as a service: %2$s'), $file, $reason));?></div>
	<?php } ?>
	<?php if (!ConfigboxGeolocation::getProvider()) { ?>
		<div class="alert alert-warning cb-geo-gone"><?php echo hsc(KText::_('GEOLOCATION_PROVIDER_GONE', 'This geolocation service is not installed.'));?></div>
	<?php } ?>
	<?php if ($problem) { ?>
		<div class="alert alert-warning cb-geo-last-problem"><?php echo hsc(sprintf(KText::_('GEOLOCATION_LAST_PROBLEM', 'The last lookup failed (%1$s): %2$s'), ConfigboxScheduledJobsHelper::formatTime((int) $problem['at']), $problem['message']));?></div>
	<?php } ?>
	<div class="cb-geo-test-line">
		<input type="text" class="form-control cb-geo-test-ip" value="<?php echo hsc(ConfigboxGeolocation::isPublicAddress($address) ? $address : '8.8.8.8');?>" aria-label="<?php echo hsc(KText::_('GEOLOCATION_TEST_ADDRESS', 'IP address'));?>" autocomplete="off" spellcheck="false">
		<button type="button" class="btn btn-outline-secondary cb-geo-test-run">
			<span class="cb-idle"><?php echo hsc(KText::_('GEOLOCATION_TEST_RUN', 'Look it up'));?></span>
			<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('GEOLOCATION_TEST_RUNNING', 'Looking it up…'));?></span>
		</button>
	</div>
	<div class="cb-geo-test-result" role="status" aria-live="polite"></div>
	<div class="form-text"><?php echo hsc(KText::_('GEOLOCATION_TEST_HELP', 'Uses the settings above as they are now, saved or not.'));?>
		<?php echo ConfigboxHelpHelper::getArticleLinkHtml('settings/locate-visitors-by-ip-address.md', KText::_('GEOLOCATION_GUIDE', 'How to set it up'));?></div>
</div>
