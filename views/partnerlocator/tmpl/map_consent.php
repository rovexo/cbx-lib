<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewPartnerlocator
 *
 * The map's stand-in while the store waits for cookie consent (setting consent_required) and the visitor has not
 * agreed to content from other sites (category external_media): Google Maps is not loaded - not even contacted -
 * until the visitor presses the button or the store's cookie banner grants external_media (configbox/consent).
 * The list and the search work without the map meanwhile. A card names the map's provider, what loading it sends and
 * links the privacy policy ($this->privacyPolicyUrl, ConfigboxPrivacyLinks).
 *
 * "Always load maps on this site" (input data-cbx-consent-remember, in the same data-cbx-consent-box as the button) keeps
 * the grant across visits (configbox/consent, localStorage cbxConsentAlways). Once a kept grant loaded the map, the
 * note .cb-locator-map-consent-kept says so, with "Ask me again" (data-cbx-consent-forget) to take it back.
 *
 * Override alone: data/customization/templates/partnerlocator/map_consent.php. Keep the classes
 * `cb-locator-map-consent` and `cb-locator-map-consent-kept` (the script shows and hides them) and the data-cbx-consent-*
 * attributes.
 */
?>
<div class="cb-locator-map-consent" hidden="hidden">
	<div class="cb-locator-map-consent-card" data-cbx-consent-box>
		<p class="cb-locator-map-consent-title">
			<svg class="cb-locator-map-consent-icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21.5s-7-6.2-7-11.5a7 7 0 0 1 14 0c0 5.3-7 11.5-7 11.5z" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="10" r="2.5" fill="currentColor"/></svg>
			<?php echo hsc(KText::_('LOCATOR_MAP_CONSENT_TITLE', 'Map from Google Maps'));?>
		</p>
		<p class="cb-locator-map-consent-text">
			<?php echo hsc(KText::_('LOCATOR_MAP_CONSENT_SENDS_IP', 'Loading the map sends your IP address to Google.'));?>
			<?php if ($this->privacyPolicyUrl !== '') { ?>
				<a class="cb-locator-map-consent-policy" href="<?php echo hsc($this->privacyPolicyUrl);?>" target="_blank" rel="noopener"><?php echo hsc(KText::_('PRIVACY_POLICY_LINK', 'Privacy policy'));?></a>
			<?php } ?>
		</p>
		<button type="button" class="cb-btn cb-btn-primary cb-locator-map-consent-load" data-cbx-consent-grant="external_media">
			<?php echo hsc(KText::_('LOCATOR_MAP_CONSENT_BUTTON', 'Load map'));?>
		</button>
		<label class="cb-check cb-locator-map-consent-remember">
			<input type="checkbox" class="cb-check-input" data-cbx-consent-remember>
			<span><?php echo hsc(KText::_('LOCATOR_MAP_CONSENT_ALWAYS', 'Always load maps on this site'));?></span>
		</label>
	</div>
	<p class="cb-locator-map-consent-note"><?php echo hsc(KText::_('LOCATOR_MAP_CONSENT_NOTE', 'You can find sales partners with the search without the map.'));?></p>
</div>
<?php // Shown by configbox/partnerLocator when a grant kept for the site loaded the map ?>
<p class="cb-locator-map-consent-kept" role="status" hidden="hidden">
	<span class="cb-locator-map-consent-kept-text"><?php echo hsc(KText::_('LOCATOR_MAP_CONSENT_KEPT', 'Maps load on this site without asking.'));?></span>
	<button type="button" class="cb-locator-map-consent-forget" data-cbx-consent-forget="external_media"><?php echo hsc(KText::_('LOCATOR_MAP_CONSENT_ASK_AGAIN', 'Ask me again'));?></button>
	<span class="cb-locator-map-consent-forgotten" hidden="hidden"><?php echo hsc(KText::_('LOCATOR_MAP_CONSENT_FORGOTTEN', 'From the next page on, maps wait for your click again.'));?></span>
</p>
