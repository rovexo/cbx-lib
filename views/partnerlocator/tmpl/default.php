<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewPartnerlocator */
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-locator cb-dealer-locator" id="cb-dealer-locator" data-preset-country="<?php echo hsc($this->presetCountry);?>">

		<script type="application/json" class="cb-locator-config"><?php echo json_encode($this->config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);?></script>

		<header class="cb-locator-hero">
			<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
			<p class="cb-locator-lead"><?php echo hsc(KText::_('LOCATOR_LEAD', 'Our sales partners advise you on site, configure with you and deliver. Search by country and postal code, or let your browser tell us where you are.'));?></p>
		</header>

		<form class="cb-locator-search cb-dealer-search-form" id="cb-dealer-search-form" method="post"<?php echo $this->searchAtOnce ? ' data-search-at-once="1"' : '';?> role="search" novalidate="novalidate" aria-label="<?php echo hsc(KText::_('LOCATOR_SEARCH_LABEL', 'Find a sales partner'));?>">

			<div class="cb-locator-field cb-locator-field-country">
				<label for="cb-locator-country"><?php echo hsc(KText::_('LOCATOR_COUNTRY', 'Country'));?></label>
				<select id="cb-locator-country" name="country" class="cb-field cb-locator-country" data-searchable="1">
					<option value=""><?php echo hsc(KText::_('LOCATOR_COUNTRY_ANY', 'Choose a country'));?></option>
					<?php if ($this->partnerCountries) { ?>
						<optgroup label="<?php echo hsc(KText::_('LOCATOR_COUNTRIES_WITH_PARTNERS', 'Countries with sales partners'));?>">
							<?php foreach ($this->partnerCountries as $code => $name) { ?>
								<option value="<?php echo hsc($code);?>"<?php echo ($code === $this->presetCountry) ? ' selected="selected"' : '';?>><?php echo hsc($name);?></option>
							<?php } ?>
						</optgroup>
					<?php } ?>
					<optgroup label="<?php echo hsc(KText::_('LOCATOR_COUNTRIES_ALL', 'All countries'));?>">
						<?php foreach ($this->countries as $code => $name) { ?>
							<?php if (isset($this->partnerCountries[$code])) { continue; } ?>
							<option value="<?php echo hsc($code);?>"<?php echo ($code === $this->presetCountry) ? ' selected="selected"' : '';?>><?php echo hsc($name);?></option>
						<?php } ?>
					</optgroup>
				</select>
			</div>

			<div class="cb-locator-field cb-locator-field-postal">
				<label for="cb-locator-postal"><?php echo hsc(KText::_('LOCATOR_POSTAL', 'Postal code'));?></label>
				<input id="cb-locator-postal" name="postal" type="text" value="<?php echo hsc($this->presetPostal);?>" class="cb-field cb-locator-postal" inputmode="text" autocomplete="postal-code" maxlength="16" placeholder="<?php echo hsc(KText::_('LOCATOR_POSTAL_PLACEHOLDER', 'e.g. 4020'));?>" />
			</div>

			<div class="cb-locator-field cb-locator-field-submit">
				<button type="submit" class="btn btn-primary cb-locator-submit" id="cb-dealer-search-submit" data-cb-track="dealer-search">
					<span class="spinner-border spinner-border-sm cb-busy-icon" aria-hidden="true"></span>
					<svg class="cb-idle-icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="m20 20-4-4" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
					<span><?php echo hsc(KText::_('LOCATOR_SEARCH', 'Search'));?></span>
				</button>
			</div>

			<div class="cb-locator-field cb-locator-field-locate">
				<button type="button" class="btn btn-link cb-locator-locate" id="cb-dealer-search-locate" data-cb-track="dealer-use-location">
					<span class="spinner-border spinner-border-sm cb-busy-icon" aria-hidden="true"></span>
					<svg class="cb-idle-icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3.2" fill="currentColor"/><circle cx="12" cy="12" r="7.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 1.5v3M12 19.5v3M1.5 12h3M19.5 12h3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
					<span><?php echo hsc(KText::_('LOCATOR_USE_LOCATION', 'Use my location'));?></span>
				</button>
			</div>

			<p class="cb-locator-search-message" role="status" aria-live="polite" hidden="hidden"></p>
		</form>

		<div class="cb-locator-body">

			<section class="cb-locator-side" aria-label="<?php echo hsc(KText::_('LOCATOR_RESULTS_LABEL', 'Sales partners'));?>">

				<div class="cb-locator-results">
					<div class="cb-locator-results-head">
						<h2 class="cb-locator-results-title"><?php echo hsc(KText::_('LOCATOR_RESULTS_ALL', 'All sales partners'));?></h2>
						<span class="cb-locator-results-count"><?php echo hsc(count($this->partners) === 1 ? KText::_('LOCATOR_COUNT_ONE', '1 sales partner') : sprintf(KText::_('LOCATOR_COUNT', '%s sales partners'), count($this->partners)));?></span>
					</div>

					<?php if (!$this->partners) { ?>
						<p class="cb-locator-empty"><?php echo hsc(KText::_('LOCATOR_NO_PARTNERS', 'There are no sales partners to show yet. Please contact us directly.'));?></p>
					<?php } ?>

					<ol class="cb-locator-list" id="cb-dealer-list">
						<?php foreach ($this->partners as $partner) { ?>
							<li class="cb-locator-item" data-partner-id="<?php echo (int) $partner['id'];?>" data-country="<?php echo hsc($partner['country']);?>">
								<button type="button" class="cb-locator-item-button" data-cb-track="dealer-open" aria-controls="cb-locator-detail-<?php echo (int) $partner['id'];?>">
									<span class="cb-locator-pin-badge" aria-hidden="true"></span>
									<span class="cb-locator-item-text">
										<span class="cb-locator-item-name"><?php echo hsc($partner['name']);?></span>
										<span class="cb-locator-item-place"><?php echo hsc(trim($this->getPlaceLine($partner).', '.$partner['countryName'], ', '));?></span>
										<span class="cb-locator-item-tags">
											<span class="cb-locator-distance" hidden="hidden"></span>
											<span class="cb-locator-serves" hidden="hidden"></span>
											<?php if ($partner['lat'] === null) { ?><span class="cb-locator-nopin"><?php echo hsc(KText::_('LOCATOR_NO_PIN', 'Not on the map yet'));?></span><?php } ?>
										</span>
									</span>
									<svg class="cb-locator-chevron" width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="m6 3 5 5-5 5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
								</button>
							</li>
						<?php } ?>
					</ol>
				</div>

				<?php foreach ($this->partners as $partner) { ?>
					<article class="cb-locator-detail" id="cb-locator-detail-<?php echo (int) $partner['id'];?>" data-partner-id="<?php echo (int) $partner['id'];?>" hidden="hidden" tabindex="-1" aria-labelledby="cb-locator-detail-name-<?php echo (int) $partner['id'];?>">

						<button type="button" class="btn btn-link cb-locator-back">
							<svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="m10 3-5 5 5 5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
							<?php echo hsc(KText::_('LOCATOR_BACK_TO_LIST', 'Back to the list'));?>
						</button>

						<?php if ($partner['logo'] !== '') { ?>
							<div class="cb-locator-logo">
								<img src="<?php echo hsc($partner['logo']);?>" alt="<?php echo hsc(sprintf(KText::_('LOCATOR_LOGO_ALT', 'Logo of %s'), $partner['name']));?>" loading="lazy" decoding="async" />
							</div>
						<?php } ?>

						<h2 class="cb-locator-detail-name" id="cb-locator-detail-name-<?php echo (int) $partner['id'];?>"><?php echo hsc($partner['name']);?></h2>
						<p class="cb-locator-detail-distance" hidden="hidden"></p>

						<dl class="cb-locator-facts">
							<div class="cb-locator-fact">
								<dt>
									<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s7-6.6 7-12.2A7 7 0 0 0 5 9.8C5 15.4 12 22 12 22Z" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="9.8" r="2.6" fill="currentColor"/></svg>
									<span class="visually-hidden"><?php echo hsc(KText::_('LOCATOR_ADDRESS', 'Address'));?></span>
								</dt>
								<dd>
									<address class="cb-locator-address">
										<?php if ($partner['street'] !== '') { ?><?php echo hsc($partner['street']);?><br /><?php } ?>
										<?php echo hsc($this->getPlaceLine($partner));?><br />
										<?php if ($partner['region'] !== '') { ?><?php echo hsc($partner['region']);?>, <?php } ?><?php echo hsc($partner['countryName']);?>
									</address>
									<?php if ($partner['lat'] !== null) { ?>
										<a class="cb-locator-directions" href="<?php echo hsc('https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($partner['lat'].','.$partner['lng']));?>" target="_blank" rel="noopener noreferrer"><?php echo hsc(KText::_('LOCATOR_DIRECTIONS', 'Directions'));?></a>
									<?php } ?>
								</dd>
							</div>
							<?php if ($partner['phone'] !== '') { ?>
								<div class="cb-locator-fact">
									<dt>
										<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h3.2l1.6 4.4-2.2 1.4a11 11 0 0 0 5.6 5.6l1.4-2.2L19 13.8V17a2 2 0 0 1-2.2 2A15.8 15.8 0 0 1 3 5.2 2 2 0 0 1 5 3Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
										<span class="visually-hidden"><?php echo hsc(KText::_('LOCATOR_CONTACT_LABEL_PHONE', 'Phone'));?></span>
									</dt>
									<dd><a href="<?php echo hsc($partner['phoneHref']);?>"><?php echo hsc($partner['phone']);?></a></dd>
								</div>
							<?php } ?>
							<?php if ($partner['website'] !== '') { ?>
								<div class="cb-locator-fact">
									<dt>
										<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M3 12h18M12 3c2.6 2.6 3.8 5.6 3.8 9s-1.2 6.4-3.8 9c-2.6-2.6-3.8-5.6-3.8-9S9.4 5.6 12 3Z" fill="none" stroke="currentColor" stroke-width="2"/></svg>
										<span class="visually-hidden"><?php echo hsc(KText::_('LOCATOR_WEBSITE', 'Website'));?></span>
									</dt>
									<dd><a href="<?php echo hsc($partner['website']);?>" target="_blank" rel="noopener noreferrer"><?php echo hsc($partner['websiteLabel']);?></a></dd>
								</div>
							<?php } ?>
						</dl>

						<?php if ($partner['canContact'] && $this->contactEnabled) { ?>
							<div class="cb-locator-contact-cta">
								<button type="button" class="btn btn-primary cb-locator-contact-open cb-dealer-contact-open" id="cb-dealer-contact-open-<?php echo (int) $partner['id'];?>" data-partner-id="<?php echo (int) $partner['id'];?>" data-cb-track="dealer-contact-open" aria-haspopup="dialog" aria-controls="cb-dealer-contact-modal">
									<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H8l-4 4V5Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
									<?php echo hsc(KText::_('LOCATOR_CONTACT_TITLE', 'Send a message'));?>
								</button>
								<p class="cb-locator-contact-lead"><?php echo hsc(KText::_('LOCATOR_CONTACT_LEAD', 'Your message goes straight to the sales partner\'s team, who will answer you by e-mail.'));?></p>
							</div>
						<?php } ?>
					</article>
				<?php } ?>

				<?php if ($this->contactEnabled) { ?>
					<?php
					// The contact form, in a dialog the "Send a message" button of a partner's details opens
					// (partnerLocator.js moves it to the end of the page and fills in the partner). For
					// conversion tracking it has fixed ids (cb-dealer-contact-*), data-cb-track names on
					// what is pressed, and the script announces each step - see the docs on the dealer locator.
					?>
					<div class="modal fade cb-locator-modal" id="cb-dealer-contact-modal" tabindex="-1" aria-labelledby="cb-dealer-contact-title" aria-hidden="true">
						<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
							<div class="modal-content">
								<form class="cb-locator-contact cb-dealer-contact-form" id="cb-dealer-contact-form" name="cb-dealer-contact" novalidate="novalidate" method="post" action="<?php echo hsc($this->config['urls']['send']);?>" data-cb-track="dealer-contact-form">

									<div class="modal-header">
										<div>
											<h2 class="modal-title" id="cb-dealer-contact-title"><?php echo hsc(KText::_('LOCATOR_CONTACT_TITLE', 'Send a message'));?></h2>
											<p class="cb-hint cb-locator-contact-to" id="cb-dealer-contact-partner"></p>
										</div>
										<button type="button" class="cb-icon-btn" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('LOCATOR_CONTACT_CLOSE', 'Close'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
									</div>

									<div class="modal-body">
									<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
									<input type="hidden" name="partner_id" value="" />

									<?php // Nobody sees this field; bots fill it in (ConfigboxPartnerLocator::HONEYPOT). ?>
									<div class="cb-locator-trap" aria-hidden="true">
										<label for="cb-locator-trap"><?php echo hsc(KText::_('LOCATOR_TRAP', 'Leave this field empty'));?></label>
										<input id="cb-locator-trap" type="text" name="<?php echo hsc(ConfigboxPartnerLocator::HONEYPOT);?>" value="" tabindex="-1" autocomplete="off" />
									</div>

									<div class="cb-locator-contact-grid">
										<div class="cb-form-field">
											<label class="cb-label" for="cb-locator-name"><?php echo hsc(KText::_('LOCATOR_CONTACT_LABEL_NAME', 'Name'));?></label>
											<input id="cb-locator-name" name="name" class="cb-field" required="required" type="text" maxlength="200" autocomplete="name" aria-describedby="cb-locator-name_error" />
											<p class="cb-error-text" id="cb-locator-name_error"></p>
										</div>
										<div class="cb-form-field">
											<label class="cb-label" for="cb-locator-email"><?php echo hsc(KText::_('LOCATOR_CONTACT_LABEL_EMAIL', 'E-mail'));?></label>
											<input id="cb-locator-email" name="email" class="cb-field" required="required" type="email" maxlength="254" autocomplete="email" aria-describedby="cb-locator-email_error" />
											<p class="cb-error-text" id="cb-locator-email_error"></p>
										</div>
										<div class="cb-form-field">
											<label class="cb-label" for="cb-locator-phone"><?php echo hsc(KText::_('LOCATOR_CONTACT_LABEL_PHONE', 'Phone'));?> <span class="cb-optional"><?php echo hsc(KText::_('LOCATOR_OPTIONAL', 'optional'));?></span></label>
											<?php echo ConfigboxPhoneHelper::renderField('phone', '', array('id' => 'cb-locator-phone', 'attributes' => array('aria-describedby' => 'cb-locator-phone_error')));?>
											<p class="cb-error-text" id="cb-locator-phone_error"></p>
										</div>
										<div class="cb-form-field">
											<label class="cb-label" for="cb-locator-contact-postal"><?php echo hsc(KText::_('LOCATOR_CONTACT_LABEL_POSTAL', 'Postal code'));?> <span class="cb-optional"><?php echo hsc(KText::_('LOCATOR_OPTIONAL', 'optional'));?></span></label>
											<input id="cb-locator-contact-postal" name="postal" class="cb-field" type="text" maxlength="32" autocomplete="postal-code" aria-describedby="cb-locator-contact-postal_error" />
											<p class="cb-error-text" id="cb-locator-contact-postal_error"></p>
										</div>
										<div class="cb-form-field cb-locator-input-wide">
											<label class="cb-label" for="cb-locator-message"><?php echo hsc(KText::_('LOCATOR_CONTACT_LABEL_MESSAGE', 'Message'));?></label>
											<textarea id="cb-locator-message" name="message" class="cb-field" required="required" rows="5" maxlength="<?php echo (int) ConfigboxPartnerLocator::MESSAGE_MAX;?>" placeholder="<?php echo hsc(KText::_('LOCATOR_CONTACT_PLACEHOLDER', 'What are you planning? Which product, roughly how many, by when?'));?>" aria-describedby="cb-locator-message_error"></textarea>
											<p class="cb-error-text" id="cb-locator-message_error"></p>
										</div>
									</div>

									<p class="cb-hint"><?php echo hsc(KText::_('LOCATOR_CONTACT_PRIVACY', 'What you enter here is sent to this sales partner by e-mail and used only to answer you.'));?></p>

									<p class="cb-notice cb-locator-contact-error" id="cb-dealer-contact-error" role="alert" hidden="hidden"></p>
									</div>

									<div class="modal-footer">
										<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal" data-cb-track="dealer-contact-cancel"><?php echo hsc(KText::_('LOCATOR_CONTACT_CANCEL', 'Cancel'));?></button>
										<button type="submit" class="cb-btn cb-btn-primary cb-dealer-contact-submit" id="cb-dealer-contact-submit" data-cb-track="dealer-contact-submit">
											<span class="cb-btn-label-idle"><?php echo hsc(KText::_('LOCATOR_CONTACT_SEND', 'Send message'));?></span>
											<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('LOCATOR_SENDING', 'Sending…'));?>"></span>
										</button>
									</div>
								</form>

								<div class="cb-locator-sent cb-dealer-contact-success" id="cb-dealer-contact-success" hidden="hidden" role="status" tabindex="-1">
									<div class="modal-body">
										<svg width="48" height="48" viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="19" fill="currentColor" opacity=".12"/><path d="m12 20.5 5.5 5.5L28.5 15" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
										<p class="cb-locator-sent-text"></p>
									</div>
									<div class="modal-footer">
										<button type="button" class="cb-btn cb-btn-primary" data-bs-dismiss="modal"><?php echo hsc(KText::_('LOCATOR_CONTACT_CLOSE', 'Close'));?></button>
									</div>
								</div>
							</div>
						</div>
					</div>
				<?php } ?>

			</section>

			<section class="cb-locator-map-wrap" aria-label="<?php echo hsc(KText::_('LOCATOR_MAP_LABEL', 'Map of our sales partners'));?>">
				<div class="cb-locator-map">
					<div class="cb-locator-map-loading">
						<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
						<?php echo hsc(KText::_('LOCATOR_MAP_LOADING', 'Loading the map…'));?>
					</div>
					<?php
					// The built-in map is always there: with Google Maps it stays hidden, and takes over
					// when Google cannot be loaded or refuses the key.
					$ownHidden = ($this->mapProvider === ConfigboxPartnerLocator::MAP_OWN) ? '' : ' hidden="hidden"';
					?>
						<svg<?php echo $ownHidden;?> class="cb-locator-svg" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid slice" role="img" aria-label="<?php echo hsc(KText::_('LOCATOR_MAP_LABEL', 'Map of our sales partners'));?>">
							<defs>
								<radialGradient id="cb-locator-sea" cx="50%" cy="45%" r="70%">
									<stop offset="0%" stop-color="#eef4fb"/>
									<stop offset="100%" stop-color="#dce8f5"/>
								</radialGradient>
								<filter id="cb-locator-shadow" x="-50%" y="-50%" width="200%" height="200%">
									<feDropShadow dx="0" dy="1.5" stdDeviation="1.6" flood-color="#0b1f3a" flood-opacity=".35"/>
								</filter>
							</defs>
							<g class="cb-locator-viewport">
								<path class="cb-locator-globe"/>
								<g class="cb-locator-graticule"></g>
								<g class="cb-locator-countries"></g>
								<g class="cb-locator-regions"></g>
							</g>
							<g class="cb-locator-overlay"></g>
						</svg>
						<div<?php echo $ownHidden;?> class="cb-locator-zoom" role="group" aria-label="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_LABEL', 'Zoom'));?>">
							<button type="button" class="cb-locator-zoom-in" aria-label="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_IN', 'Zoom in'));?>" title="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_IN', 'Zoom in'));?>">+</button>
							<button type="button" class="cb-locator-zoom-out" aria-label="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_OUT', 'Zoom out'));?>" title="<?php echo hsc(KText::_('COMMERCE2_MAP_ZOOM_OUT', 'Zoom out'));?>">−</button>
							<button type="button" class="cb-locator-zoom-reset" aria-label="<?php echo hsc(KText::_('LOCATOR_ZOOM_ALL', 'Show all sales partners'));?>" title="<?php echo hsc(KText::_('LOCATOR_ZOOM_ALL', 'Show all sales partners'));?>">
								<svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M2 6V2h4M14 6V2h-4M2 10v4h4M14 10v4h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
							</button>
						</div>
						<div class="cb-locator-tip" hidden="hidden" role="tooltip"></div>
					<?php if ($this->mapProvider === ConfigboxPartnerLocator::MAP_GOOGLE) { ?>
						<div class="cb-locator-google"></div>
						<?php // Google Maps waits for the visitor's consent where the store asks for it (configbox/consent)
						if ($this->mapWaitsForConsent) { $this->renderView('map_consent'); } ?>
					<?php } ?>
				</div>
			</section>

		</div>

	</div>

</div>
