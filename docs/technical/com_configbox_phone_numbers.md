# Phone numbers

A phone number is **one text with its country code first**: `+43 1 555 0116`. Columns, API fields, e-mails,
PDFs and exports all have that text. `ConfigboxPhoneHelper` (`helpers/phone.php`) decides how it is written;
nothing else should.

## Writing: `normalize($value, $countryCode = null)`

| In | Country | Out |
|---|---|---|
| `0664/123 45 67` | AT | `+43 664 123 45 67` |
| `+49 (0)30 123-456` | | `+49 30 123 456` |
| `0043 1 5550116` | any | `+43 1 5550116` |
| `02 5550 0180` | IT | `+39 02 5550 0180` (Italy keeps the 0) |
| `43 1 5550116` | AT | `+43 1 5550116` |
| `01 5550127 ext. 12` | AT | `+43 1 5550127 ext. 12` |
| `01 5550127 / 0664 1234567` | AT | `+43 1 5550127 / 0664 1234567` |
| `Huber 01 5550127` | AT | `+43 1 5550127 Huber` |
| `0664 1234567` | not known | unchanged |
| `n/a` | AT | unchanged |

- **A number without its country code gets the code of the person's country.** That can be wrong: a German mobile
  number with an Austrian address becomes an Austrian one.
- What stands behind the number stays as typed: an extension, a note, a second number.
- With no country known the text stays as it is, and the field says "Choose the country code".
- Normalizing twice gives the same as once. `NULL` stays `NULL`, `''` stays `''`.

Where the address itself has no country, `getPartyCountryCode()` and `getUserCountryCode()` look for the person's:
their other addresses, their company, their shop account, their latest order or quote.

`getPlainNumber($value)` is the number alone, for a system that takes nothing else. Magento refuses an address
whose phone number has letters in it, so agent orders hand over this one.

A purchase order from a purchasing system (cXML) brings its number in the address's `<Phone>`; it is kept with the
address. Magento takes no address without a number: where an address has none, the order gets the customer's, else
the one on the order's other address, else one from the customer's address book. With none at all Magento refuses
the order.

Model fields use the property type [`phone`](property-types/phone.md), which covers the admin forms, the lists, the
API and everything else that saves through the model.

## Numbers a store already has

Migration 3.8.335 (`ConfigboxPhoneUpgradeHelper`) applies the same rules to addresses, people, companies, customer
accounts, regional sales managers and the store's own numbers. Quotes and orders keep the address they were made
with. The upgrade log gets counts, no numbers. `ConfigboxPhoneUpgradeHelper::run(true)` only counts.

For every number whose code was assumed, `#__cbx_phone_assumption` keeps the text from before: for 90 days, and only
as long as the record exists. The store's own three numbers are not in it. To put an address's numbers back
where nobody changed them since:

```sql
UPDATE `#__cbx_address` AS t INNER JOIN `#__cbx_phone_assumption` AS a ON a.`address_id` = t.`id` AND a.`column_name` = 'phone'
SET t.`phone` = a.`old_value` WHERE t.`phone` = a.`new_value`;
```

The other records go the same way with `party_id`, `company_id` (column `company_phone`), `user_id`
(`billing_phone`, `shipping_phone`) and `manager_id`. A number put back gets its code again when its record is
saved, unless the country is corrected.

## The field: `renderField($name, $value, $options)`

```php
echo ConfigboxPhoneHelper::renderField('billing_phone', $customer->billing_phone, array(
	'countryField' => 'billing_country_id',  // the code follows this select until somebody chooses one
	'autocomplete' => 'billing',
));
```

The server prints a plain `tel` input that takes the whole number; `configbox/phonefield` puts the country code in
front. A hidden input takes over the field's name and posts the one text. Without the script the plain input
does the same job.

- The list is found by calling code (`43`, `+43`, `0043`), English country name, the name in the page's
  language, ISO code and a few other names (`UK`, `Holland`).
- Without a number it has the address's code: that of the `countryField` select (its value may be an ISO code or a
  country id) in the same `<form>`, else in the same view - the customer form has no `<form>`. Failing that, the
  store's. The code follows that select until somebody chooses one or there is a number.
- Typing or pasting a number with its country code sets the country.
- The code typed once more without its plus (`43 1 5550116` beside `+43`) is dropped when the field is left - only
  where a whole number remains without it: `41 555 01 99` beside `+41` is a Lucerne number and stays.
- A number whose country is not known shows "–" and, under the field, "Choose the country code". It holds nothing up.
- `init(root)` completes fields a module puts into the page itself (`configbox/formmodal` does, for the forms it opens
  in a dialog); views that arrive later are done by `main.js`.
- It looks like the fields around it: `--cb-field-border`, `--cb-radius-control` and `--cb-control-height`, else
  Bootstrap's. An area with fields of its own sets these for `.cb-phone` (`commerce2-partner.css`).
- `configbox/fielderrors` and `configbox/formissues` mark it like any field. A message of the customer form needs no more
  than its `<id>_error` line.
- The page needs Tom Select's stylesheet (`tom-select.bootstrap5.css`); the field's own styles are in `general.css`.

## Customizing

Everything here goes into the customization folder ([where it is](../customization/README.md#where-your-code-lives)).

| To change | Use |
|---|---|
| The field's markup, storefront and back office | `templates/phonefield/default.php`, a copy of `views/phonefield/tmpl/default.php`. `$this` is `ConfigboxViewPhonefield`: `getFrameAttributes()` and `getInputAttributes()` are arrays to add to, `renderAttributes()` prints them, `$this->fieldName` and `$this->fieldOptions` say which field it is |
| The markup in the back office's forms alone | `properties/tmpl/phone.php`, a copy of `external/kenedo/properties/tmpl/phone.php` |
| A phone field of your own | the property type [`phone`](property-types/phone.md), added in `model_property_customization/<model>.php`. `countryField` may name a field you added |
| Which country a number without its code gets | the property's `countryField` and `countryFinder`: [change the stock definition](../customization/com_configbox_extending_stock_models.md) |
| The texts | `PHONE_COUNTRY_CODE`, `PHONE_COUNTRY_SEARCH`, `PHONE_COUNTRY_NONE`, `PHONE_COUNTRY_CHOOSE`, `PHONE_TOO_LONG` in `overrides.ini` |
| The look | `.cb-phone` (the frame), `.cb-phone-number`, `.cb-phone-country`, `.cb-phone-hint` in `custom.css` |
| Scripts | the hidden input with the field's name fires a bubbling `change` event when the code or the number changes; `init(root)` of `configbox/phonefield` completes fields your script puts into the page |

A template must keep `data-cb-phone` on the frame and `.cb-phone-number` on the input inside it. The list of
calling codes itself and the way a number is written are not open to customization: stored numbers, the API and
the migration rely on one way of writing them.

```php
<?php // templates/phonefield/default.php: an icon in front of the field
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewPhonefield */
$frame = $this->getFrameAttributes();
$frame['class'] .= ' my-phone';
?>
<i class="fa fa-phone" aria-hidden="true"></i>
<div<?php echo $this->renderAttributes($frame);?>><input<?php echo $this->renderAttributes($this->getInputAttributes());?> /></div>
```

## Calling codes

`helpers/phonecountries.php` and `assets/javascript/phonecountries.js` are generated from libphonenumber's
metadata with `php build/phone-countries.php <vendor directory>`. Commit both.
