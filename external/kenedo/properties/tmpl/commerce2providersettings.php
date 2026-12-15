<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyCommerce2providersettings
 *
 * Renders the chosen payment provider's own settings.php partial (its config fields). $this->data is the
 * cbx_payment_provider record; $this->settings (a KStorage over the stored JSON) is exposed to the partial.
 */

$providerKey = !empty($this->data->provider_key) ? $this->data->provider_key : '';

if ($providerKey === '') {
	?>
	<p class="cb-provider-settings-hint"><?php echo KText::_('COMMERCE2_PAYMENT_SETTINGS_SAVE_FIRST');?></p>
	<?php
}
else {

	$folder = Commerce2PaymentProviderRegistry::getProviderFolder($providerKey);

	// Load the provider's own language file if it ships one.
	$tag = KenedoPlatform::p()->getLanguageTag();
	$langFile = $folder.'/language/'.$tag.'/'.$tag.'.ini';
	if (is_file($langFile)) {
		KText::load($langFile, KText::getLanguageTag());
	}

	// Decode the stored JSON settings into a KStorage the partial reads via $settings->get().
	$stored = array();
	if (!empty($this->data->{$this->propertyName})) {
		$decoded = json_decode((string) $this->data->{$this->propertyName}, true);
		if (is_array($decoded)) {
			$stored = $decoded;
		}
	}
	// Secrets never reach the partial: it gets them blank, and $settings->get('__secret_state') says which are
	// stored (and their ending) for Commerce2ProviderSecrets::renderField().
	list($stored, $secretState) = Commerce2ProviderSecrets::forForm(Commerce2PaymentProviderRegistry::getProvider($providerKey), $stored);
	$this->settings = new KStorage($stored);
	$this->settings->set('__secret_state', $secretState);
	$settings = $this->settings; // the partial reads $settings

	$settingsFile = $folder.'/settings.php';
	if (is_file($settingsFile) && strlen(trim(file_get_contents($settingsFile)))) {
		include($settingsFile);
	}
	else {
		?>
		<p class="cb-provider-settings-hint"><?php echo KText::_('COMMERCE2_PAYMENT_SETTINGS_NONE');?></p>
		<?php
	}
}
