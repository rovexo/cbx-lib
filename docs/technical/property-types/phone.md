# `phone`

A phone or fax number, stored as one text with its country code first: `+43 1 555 0116`.

**Storage kind:** `column` · **Column:** `varchar(255)`

Use it for every field that holds a phone number, in your own models too. The form shows the country code (a
searchable list) and the number in one frame - the same field the storefront uses. How numbers are read and
written: [Phone numbers](../com_configbox_phone_numbers.md).

```php
$propDefs['phone'] = array(
    'name' => 'phone', 'type' => 'phone',
    'label' => KText::_('Phone'),
    'countryField' => 'country_code',
    'addSearchBox' => true,
);
```

## Settings

| Setting | |
|---|---|
| `countryField` | The model's field with the country the number belongs to: an ISO code or a country id. `'store'` says the number is the store's own. In the form, the country code follows this field until somebody chooses one. A name the model does not have is written to the error log |
| `maxLength` | How many characters the column takes, where it has fewer than 255. A longer text is refused; where only the country code would not fit, the number is stored without it |
| `countryFinder` | A callable `($record): string` that answers an ISO code or `''`. Asked when a number is saved without its country code and `countryField` says no country |

The shared settings work as for any type (`required`, `default`, `appliesWhen`, `invisible`, `nullable`,
`storeExternally`, `inheritedValue`, ...).

## Saving

- A number without its country code gets the one of the record's country. `43 1 5550116` in Austria becomes
  `+43 1 5550116`.
- What stands behind a number stays: `+43 1 5550127 ext. 12`.
- With no country to go by, the number stays as typed and the form says "Choose the country code".
- **Text that is no number is stored as typed, not refused**: a record with an old value can always be saved. Only
  `required` (an empty field) and `maxLength` (a text longer than the column) refuse.
- A cleared field is stored as `''`, also where the column allows NULL.

## Lists

- `addSearchBox` finds a number however it is typed: `0664 123`, `+43664123` and `664123` all find
  `+43 664 123 45 67`. The box suggests "Without country code", which lists the numbers somebody has to look at.
- `addDropdownFilter` offers that choice alone.
- Sorting goes by country code, then number.

## Customizing

- `countryField` may name a field your customization added to the model.
- The form's markup: `properties/tmpl/phone.php` for this type in the back office, `templates/phonefield/default.php`
  for the field everywhere ([Phone numbers](../com_configbox_phone_numbers.md#customizing)).

## API

A string. Writes take any notation; reads have the stored one.
