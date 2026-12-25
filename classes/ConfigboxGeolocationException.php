<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A geolocation service that could not answer (wrong key, used-up quota, no connection). The message is for the
 * store's staff: a plain sentence without the key in it.
 */
class ConfigboxGeolocationException extends Exception {

}
