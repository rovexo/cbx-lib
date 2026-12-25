# Customization — Geolocation Providers

How the store finds out where a visitor is, and how to add a service of your own: a small PHP class that becomes a choice
of *Settings → IP Geolocation tracking → Geolocation service*, with its settings below it.

> **Available from CBX 4.1.0.** CBX 4.0.x has MaxMind only, without a registry.

Read `com_configbox_customization_overview.md` first. Paths are relative to the component root
`docroot/components/com_configbox/`. Component version: **3.8.740**. How a store owner sets the shipped ones up:
[Locate visitors by IP address](../admin-guide/settings/locate-visitors-by-ip-address.md).

---

## 1. What ships

| Key (`config.geolocation_type`) | Service | Sends the visitor's address |
|---|---|---|
| `maxmind_geoip2_db` | MaxMind's database file in `<private data>/maxmind/GeoLite2-City.mmdb` (any City or Country edition is stored under this name) | no |
| `maxmind_geoip2_web` | MaxMind's web service, GeoIP or GeoLite | yes |
| `ipinfo` | IPinfo, Lite or Core and higher | yes |
| `ip2location` | IP2Location.io | yes |
| `cloudflare` | the headers Cloudflare adds to the request | no |

Settings are kept in `config.geolocation_settings` (secrets encrypted), except MaxMind's account ID and licence key, which
have columns of their own. A line there is `<key>.<name>="value"`, so each service has its own settings: two may both have one
called `key`, neither gets the other's, and all stay stored when you switch. Over the API and in imports a setting is the field
`gsetting_<key>_<name>`.

## 2. A provider of your own

### In three steps

1. **Create the file** `<customization folder>/geolocation_providers/office_network.php` (on Joomla
   `components/com_configbox/data/customization/geolocation_providers/`; make the folder if it is not there):

   ```php
   <?php
   defined('CB_VALID_ENTRY') or die();

   class CustomGeolocationProviderOfficeNetwork extends ConfigboxGeolocationProvider {

   	public function getKey() {
   		return 'office_network';
   	}

   	public function getLabel() {
   		return KText::_('MY_GEO_OFFICE', 'Our network list');
   	}

   	public function getConfigFields() {
   		return array(
   			array('name' => 'country', 'type' => 'text', 'label' => KText::_('MY_GEO_COUNTRY', 'Country code'), 'default' => 'AT'),
   		);
   	}

   	public function sendsAddress() {
   		return false;
   	}

   	public function locate($ipAddress, $settings) {
   		return ConfigboxLocation::fromParts(array('countryCode' => $settings->get('country'), 'city' => 'Graz', 'zipcode' => '8010'));
   	}

   }
   ```

2. **Open** *Settings → IP Geolocation tracking* and choose **Our network list** as the geolocation service. Its field
   *Country code* appears below. There is nothing to register and no cache to clear.
3. **Press Look it up** at *Try it*, before saving: `8010, Graz, Austria`. Then save.

Replace `locate()` with your own lookup. One that asks a web service with an address and a key is ready to copy; it ships with CBX, in the component's folder
`docs/customization/examples/geolocation_providers/my_lookup.php`.

### Names

| Folder | Class |
|---|---|
| `classes/geolocation_providers/<key>.php` (component) | `ConfigboxGeolocationProvider<Key>` |
| `<getDirCustomization()>/geolocation_providers/<key>.php` (you) | `CustomGeolocationProvider<Key>` |

The **file name is the key**: lowercase letters, digits and underscores, starting with a letter, at most 32 characters. In the
class name each part starts with a capital: `office_network` → `CustomGeolocationProviderOfficeNetwork`. The setting stores the
key, so do not rename the file later. A key the component ships cannot be taken; to replace a shipped service, see
[Events](#3-events).

### It is not in the list

A file with a mistake never stops the shop: it is left out, and a yellow box above *Try it* names the file and the reason (geolocation
has to be switched on to see it). The ConfigBox log has the same. When the chosen service's file is gone, that box says so too,
and visitors are not located.

### 2.1 What you can override

| Method | Default | Meaning |
|---|---|---|
| `getKey()`, `getLabel()`, `locate()` | - | required |
| `getConfigFields()` | none | settings, the same field arrays as a payment provider's: `name`, `type` (`text`, `select`, `toggle`, `secret`, `info`), `label`, optionally `required`, `choices`, `default`, `helpText`, `tooltip`, `showWhen`. Any name but `maxmind_user_id` and `maxmind_license_key`; a `secret` is stored encrypted and never sent back to the browser |
| `getConfigurationProblem($settings)` | `''` | a sentence for *Try it* while something is missing; no lookup is made then |
| `sendsAddress()` | `true` | `false` when no other company gets the visitor's address |
| `knowsOnlyThisVisitor()` | `false` | `true` when it can only place the request itself (as Cloudflare); *Try it* then has no address field |
| `getOrdering()` | `1000` | the place in the dropdown; the shipped ones have 100 to 500 |

### 2.2 `locate($ipAddress, $settings)`

- Return a `ConfigboxLocation`, or `null` when the service does not know the address.
- `ConfigboxLocation::fromParts()` takes `countryCode` (two letters), and any of `stateCode` (`CA`, not `US-CA`), `stateName`, `city`,
  `zipcode`, `lat`, `lon`. For the US and Canada the state is matched by code, else by name.
- When it fails, throw a `ConfigboxGeolocationException`. Its message is what the store owner reads: no credentials in it.
- `$this->requestJson($url, $headers, $basicAuth)` makes the request with a short timeout and returns `status` and `data`;
  `$this->failure($status, $message)` makes the exception that fits (key refused, limit reached, other error).
- It is called for public addresses only, once per visit. After a failure, visitors are not looked up for five minutes.

## 3. Events

| Event | Arguments | Use it to |
|---|---|---|
| `onConfigboxGeolocationProviders` | `&$providers` (key => provider) | remove or replace providers |
| `onConfigboxGeolocated` | `&$location`, `$ipAddress`, `$providerKey` | correct the result, or set it to `null`; fires after a lookup, before it is kept |

To change a shipped service, extend its class and put yours in its place, in an observer
([events & observers](com_configbox_events_and_observers.md)):

```php
public function onConfigboxGeolocationProviders(&$providers) {
	unset($providers['maxmind_geoip2_web']);                 // no longer a choice
	$providers['ipinfo'] = new MyIpinfo();                   // class MyIpinfo extends ConfigboxGeolocationProviderIpinfo
}
```

A function `overrideGetLocationByIp($ip)` of your own still works and goes before all of this.

In the browser (bubbling, on the Settings screen): `cbGeolocationDatabaseInstalled` on `[data-cb-geo-db]`, and
`cbGeolocationTried` on `[data-cb-geo-test]` with `detail` `{ok, found, message, place}`.

## 4. The screen

| What | Where |
|---|---|
| The database file row | property type `geolocationdatabase`: `properties/tmpl/geolocationdatabase.php`, its state line alone `geolocationdatabase_state.php` |
| *Try it* | property type `geolocationtest`: `properties/tmpl/geolocationtest.php` |
| Styles | `assets/css/properties/geolocation.css`, classes `cb-geo-*` |
| Script | AMD module `configbox/adminGeolocation` |
| Texts | keys `GEOLOCATION_*`, `SETTINGS_GEOLOCATION_*`, `SETTINGS_MAXMIND_*` |

From PHP, `ConfigboxGeolocation::locate($ip)` gives the location by the store's settings and
`ConfigboxGeolocationDatabase::install($path)` puts a MaxMind file (`.mmdb` or `.tar.gz`) in place, for example from a nightly
command of your own.
