# Customization — Configuration Code Generators

How a product's **configuration code** is made, and how to add your own way of making it: a small PHP class that
becomes a choice of "How is the code made?" on the product form, under a name your colleagues understand. Use it when
the code follows rules no pattern expresses, or when another system (an ERP, a PLM, a CPQ) gives out the codes.

Read `com_configbox_customization_overview.md` first. Paths are relative to the component root
`docroot/components/com_configbox/`; `getDirCustomization()` is `KenedoPlatform::p()->getDirCustomization()`.
Generators work the same on every platform; where Magento 2 keeps cart and order lines itself, its module shows and stores
the code (see "Lines a host keeps itself"). Component version: **3.8.660**.

---

## 1. What ships

The code (`WB-1400-ST40-BE`) names one configuration of a product. It goes with the line into the cart, onto quotes and
orders, their PDFs and e-mails, invoices, the materials list, the ERP hand-over, PunchOut and the REST API. It is part of
every licence.

| Choice | Key | The code is |
|---|---|---|
| No configuration code | `none` | the default for a new product |
| From a pattern | `pattern` | the product's `configuration_code_pattern`, `WB-{width}-{frame}`: each placeholder a question's internal name, replaced by the chosen answer's SKU or by what the customer entered |
| Automatically, from the SKUs | `automatic` | the product's SKU, then the chosen answers' SKUs in the order of the questions, joined by the separator. Answers without an SKU add nothing; the form names them |
| yours | your file's name | what your class returns |

*Settings → Quote and order pages → Show the configuration code to customers* (`show_configuration_code`) says whether
customers see it in the cart, on quote and order pages, PDFs and e-mails. Staff see it either way.

## 2. A generator of your own

| Folder | Class |
|---|---|
| `classes/configuration_code_generators/<key>.php` (component) | `ConfigboxConfigurationCodeGenerator<Key>` |
| `<getDirCustomization()>/configuration_code_generators/<key>.php` (you) | `CustomConfigurationCodeGenerator<Key>` |

The **file name is the key**: lowercase letters, digits and underscores, starting with a letter, at most 64 characters
(`erp_codes` → `CustomConfigurationCodeGeneratorErpCodes`). Products store the key, so do not rename the file later. A key
the component ships, and `none`, cannot be taken. A file that has a mistake in it, or does not define its class, is logged
and skipped.

The smallest one:

```php
<?php
defined('CB_VALID_ENTRY') or die();

class CustomConfigurationCodeGeneratorYearSku extends ConfigboxConfigurationCodeGenerator {

	public function getKey() {
		return 'year_sku';
	}

	public function getLabel() {
		return KText::_('MY_CODE_YEAR_SKU', 'Year and SKU');
	}

	public function isRepeatable() {
		return true;
	}

	public function generate(ConfigboxConfigurationCodeContext $context, $settings) {
		return gmdate('y').'-'.$context->getProductSku().'-'.$context->getSku('frame');
	}

}
```

### 2.1 What you can override

| Method | Default | Meaning |
|---|---|---|
| `getKey()`, `getLabel()`, `generate()` | - | required |
| `getConfigFields()` | none | settings per product (2.3) |
| `getConfigurationProblem($settings, $product)` | `''` | a sentence that stops the product from being saved while a setting is missing |
| `getWarnings($productId, $settings)` | none | sentences shown below the example that stop nothing |
| `getMoment()` | `MOMENT_CART` | when the code is made (3) |
| `dependsOnQuantity()` | `false` | `true`: another quantity needs another code |
| `isRepeatable()` | `false` | `true`: worked out here from the configuration alone (3) |
| `getOrdering()` | `1000` | the place in the dropdown; the shipped ones have 100 and 200 |

To change a shipped one, extend it under a key of your own:
`class CustomConfigurationCodeGeneratorMyPattern extends ConfigboxConfigurationCodeGeneratorPattern`.

### 2.2 What `generate()` gets

`ConfigboxConfigurationCodeContext`:

| Method | Gives |
|---|---|
| `getProductId()`, `getProduct()`, `getProductSku()` | the product; `getProduct()` is its whole row, your own fields included |
| `getSelection('frame')` | what is chosen for the question with that internal name: an answer's id, or the entered value; `''` for nothing |
| `getSku('frame')` | the chosen answer's SKU, `''` for none |
| `getNumber('width')`, `getNumber('calc:12')` | a number from a question or a calculation, `null` if there is none |
| `getAnswers()` | everything chosen, in the order of the questions: `questionId`, `internalName`, `title`, `selection`, `answerId`, `sku`, `text` |
| `getSelections()` | question id => selection |
| `getQuantity()` | how many the line is for |
| `getCartPositionId()` | the cart line; `0` for an example and for a line of an existing quote or order |
| `isExample()` | `true` for the example on the product form: do not use up a number for it |

Return the code, at most 255 characters. **If there is no code to give, throw an exception**: its message is what your
staff read on the quote or order. Write it for them ("The ERP does not know frame ST40"), without credentials.

### 2.3 Settings

`getConfigFields()` returns the same field arrays as a payment provider: `name`, `type` (`text`, `select`, `toggle`,
`secret`, `info`), `label`, and optionally `required`, `choices`, `default`, `helpText`, `tooltip`, `showWhen`. They show
on the product form while your generator is chosen. `$settings->get('name')` reads one. A `secret` is stored encrypted and
never sent back to the form or the API. Over the REST API, MCP and imports a setting is the field
`csetting_<key>_<name>`.

What is the same for every product (the address and the token of an ERP) does not have to be a product setting: read it
from your own configuration in the class.

## 3. When it runs, and what happens to the code

- **Repeatable** generators (`isRepeatable()` true) are asked whenever a cart is shown. That is right for anything worked
  out from the configuration. Never do it for a generator that asks another system, counts, or writes something.
- **Any other** is asked **once per configuration** when the item is in the cart. The code is kept with the cart line and
  made again only when the product, the generator, its settings (without secrets) or the selections change - or the
  quantity, with `dependsOnQuantity()`. A quote or order line that comes back into a cart with the same configuration (a
  PunchOut line reopened, a quote revised, an order repeated) brings its code along, also when the generator's settings
  have changed meanwhile. With `dependsOnQuantity()` a line that comes back may be asked for again.
- **`MOMENT_DOCUMENT`** generators are asked only when the cart becomes a quote or an order; the cart shows no code. Right
  for serial numbers and systems that record each request. A copy of the line, or a second quote from the same cart, gets
  a code of its own. An order made from a quote takes over the quote's code.
- **Quotes and orders are frozen.** Another generator, other settings or another SKU change no code on them.

**A failure never stops an order.** The cart asks again after five minutes, and the quote or order always tries once more
when it is made. If there is still no code, the line says so to your staff, with your exception's message and the time, and
they press **Generate the code again**. That asks the product's current generator with the line's frozen configuration, and
puts the code into the order's materials too. The customer sees nothing of it.

The customer waits while `generate()` runs. **Set a short timeout** for calls to other systems, a few seconds.

## 4. Sample: codes from an ERP

`configuration_code_generators/erp_codes.php` in your customization folder. The complete file ships with CBX: in the component's folder,
`docs/customization/examples/configuration_code_generators/erp_codes.php`.

It sends the product's SKU and the chosen SKUs to a web service, takes `partCode` from the answer, and says what went
wrong when there is none. For the example on the product form it asks with `"test": true`, so that the ERP records
nothing.

## 5. Events

Register an observer as described in `com_configbox_events_and_observers.md`.

| Event | Arguments | For |
|---|---|---|
| `onConfigboxConfigurationCodeGenerators` | `&$generators` (key => generator) | take choices away, or add generators from elsewhere |
| `onConfigboxBeforeConfigurationCode` | `&$code`, `$context`, `$generatorKey` | set `$code` and the generator is not asked |
| `onConfigboxConfigurationCodeMade` | `&$code`, `$context`, `$generatorKey` | change every code (a prefix per country), or throw an exception to refuse it |

## 6. How it is shown

| Part | Override |
|---|---|
| The line in the cart, on the quote page and the order page | `templates/selectionlist/code.php` |
| The code, the failure note and the button on the back office's quotes and orders | `templates/configurationcodeline/default.php` (keep `data-cb-line-code` and `data-cb-code-again`) |
| The example on the product form | property type `codeexample`: `src/Framework/Properties/Types/CodeexampleProperty.php` |

What customers see, rendered by `templates/selectionlist/code.php` (here in the cart):

![A desk in the cart, with the configuration code DESK-120-OAK-ANT-M1 under its name](../admin-guide/products/img/configuration-code-cart.webp)

What staff see on a quote in the back office, rendered by `templates/configurationcodeline/default.php`:

![A quote in the back office: each item shows its SKU and below it the configuration code](../admin-guide/products/img/configuration-code-quote-line.webp)

Styles: `.cb-configuration-code`, `.cb-line-code`, `.cb-code-example`. JavaScript events (bubbling):
`cbConfigurationCodeExample` from the example (detail `code`, `problem`, `warnings`), `cbConfigurationCodeGenerated` from
the line (detail `lineId`, `code`). Every text is a `CONFIGURATION_CODE_*` key you can override.

In code of your own, ask `ConfigboxConfigurationCodes` (`helpers/configurationcodes.php`):
`forSelections($productId, $selections)` for a repeatable generator's code, and
`$position->configurationCode` on every line of `getCartDetails()`.

### Lines a host keeps itself

Where the host owns the order (Magento's order items), the module stores the code with its own line:

1. Before the order's transaction: `ConfigboxConfigurationCodes::prepareForDocument($positions)`.
2. Within it: write `getDocumentColumns($position)` (code, problem, time in UTC) onto the line, then
   `markUsedOnDocument($position)`.
3. For staff's "Generate the code again":

```php
$columns = ConfigboxConfigurationCodes::withLineLock('magento_order_item', $itemId, function() use ($itemId) {
	$item = /* read the line now */;
	if ($item['configuration_code'] != '') {
		return null; // somebody was quicker
	}
	$columns = ConfigboxConfigurationCodes::makeAgain($productId, $selections, $quantity);
	/* write $columns onto the line */
	return $columns;
});
```

`makeAgain()` returns a failure in the columns, with its reason, and throws a `KenedoValidationException` only when the
product is gone or is set to have no code. Check the person's rights yourself: it does not.

#### On Magento 2

The module's `Model\ConfigurationCode\LineCodes` does steps 1 and 2 for Magento's own cart and orders:

| Where | What |
|---|---|
| Cart page, mini cart, checkout | a row "Configuration code" under the line while `show_configuration_code` is on (plugin on Magento's `Catalog\Helper\Product\Configuration`) |
| Order item | the code, frozen when the order is placed, in `product_options['cbx_configuration_code']` (`code`, `problem`, `problem_at`, `shown_to_customer`) |
| Customer's order page, PDFs, e-mails | an `additional_options` row, written only when customers may see codes at that moment |
| Admin order, invoice, credit memo | always, also while customers do not see codes; without a code, `CONFIGURATION_CODE_MISSING` and the reason |

An order made of an accepted quote takes the quote line's code. There is no "Generate the code again" on Magento's
order (step 3 is not done there): a missing code stays missing. The labels are the KText keys
`COMMERCE2_PDF_CONFIGURATION_CODE` and `CONFIGURATION_CODE_MISSING`, so `overrides.ini` changes them.

Magento's staff copy of the order e-mail is the customer's: while customers do not see codes, it has none either.

To change what goes onto an order item, observe `onConfigboxHostOrderLineCode`:

| Event | Arguments | For |
|---|---|---|
| `onConfigboxHostOrderLineCode` | `&$columns` (`code`, `problem`, `problem_at`, `shown_to_customer`), `$orderItem` (Magento's order item), `$configInfo` (the line's ConfigBox data: `position_id` or `cbx_quote_line_id`, `prod_id`, `selections`) | show a code to customers that the setting hides, or keep one off the order |

## 7. Check your generator

1. Choose it on a product, press **Make an example**, save.
2. Put the product into the cart, change an answer, change the quantity: `#__cbx_cart_positions.configuration_code` (old name `#__configbox_cart_positions`).
3. Make a quote and an order: the code is on the line, the PDF and in the REST API (`configurationCode`).
4. Switch the other system off and order again: the order goes through, the line in the back office says why there is no
   code, and **Generate the code again** works once the system is back.
5. Problems are in the log `configbox_configuration_codes.log`.
