<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Admin settings of the provider - declared by its getFields().
 *
 * @var KStorage $settings
 * @var string   $providerKey
 */
echo Commerce2PaymentProviderRegistry::getProvider($providerKey)->renderSettings($settings);
