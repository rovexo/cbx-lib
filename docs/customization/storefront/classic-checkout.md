---
description: "The classic checkout for designers: address, delivery, payment and review sections inside the cart page, the customer form, the payment result page, agreements, every state and message, and the settings that change them."
---

# Classic checkout

The checkout of stores without Commerce. It opens under the cart's lines on the same page, in numbered sections, and ends on the
payment result page. US-4.1 to US-4.9.

| | |
|---|---|
| **Views** | `checkout` with `checkoutaddress`, `checkoutdelivery`, `checkoutpayment`, `checkoutpspbridge`; `customerform`; `record` (the order summary); `paymentresult` |
| **Reached from** | **Checkout** in the [cart's summary](cart.md#the-ways-out) (`cart-exits-classic`); **Back to checkout** on the [payment result page](#the-payment-result-page) |
| **Leads to** | The payment provider's page, then the [payment result page](#the-payment-result-page); from there the [order page](classic-quotes-and-account.md#the-classic-account) (`userorder`) or the [product list](product-list.md). Back returns to the [cart](cart.md). |
| **Exists when** | The customer group has **Enable checkout**, and the classic cart buttons are shown. Not on Magento. |
| **Look** | The sections are in the storefront design (`storefront.css`, `checkout.css`). The customer form is in the storefront design too (`customerform.css`). The order record is older Bootstrap markup that `checkout.css` dresses in the tokens. The payment result page is in the storefront design (`payment.css`). |
| **Templates** | `views/checkout/tmpl/default.php` (+ `default_agreements`, `default_orderbuttons`, `modals`); sections `views/checkoutaddress`, `checkoutdelivery`, `checkoutpayment`, `checkoutpspbridge` (each `tmpl/default.php`); `views/customerform/tmpl/default.php` (+ `login`, `address_fields`, `address_rows`, `store_fields`, `admin_only_fields`, `user_only_fields`, `hidden_user_fields`); `views/record/tmpl/default.php`; `views/paymentresult/tmpl/payments.php` (legacy: `default.php`) |
| **Root element** | `div.cb-content.kenedo-view.view-checkout[data-url-*-view]` > `.cb-checkout-sections` > `.cb-card.cb-section.cb-checkout-section` (`.cb-section-head`, `.cb-section-number`, `.cb-section-title`), `.wrapper-order-address`, `.wrapper-delivery-options`, `.wrapper-payment-options`, `.wrapper-order-record`, `.cb-checkout-review`; options `.cb-options` > `.cb-option`; order button `.trigger-place-order` |
| **Styles** | Checkout: `assets/css/storefront.css`, `assets/css/checkout.css`; customer form: `tom-select.bootstrap5.css`, `assets/css/customerform.css`; record: none of its own; payment result: `storefront.css`, `assets/css/payment.css` |
| **Scripts** | Checkout once: `configbox/checkout::initCheckoutPage` (`assets/javascript/checkout.js`); customer form: once `configbox/customerform::initCustomerForm`, each `...::initCustomerFormEach`; record: `configbox/orderrecord::initOrderRecord`; payment result: `configbox/paymentResult::initOnce`. Conversion events: `data-cb-tracking` on the wrapper, read by `configbox/tracking` ([Conversion tracking](../com_configbox_conversion_tracking.md)) |
| **Requests** | Loaded into the cart by `controller=cart&task=checkoutCart`; XHR to `controller=checkout`: `storeOrderAddress`, `storeDeliveryOption`, `storePaymentOption`, `placeOrder`; sections reloaded with `output_mode=view_only` from `view=checkoutaddress`, `checkoutdelivery`, `checkoutpayment`, `record`, `checkoutpspbridge`; result: `view=paymentresult&order_id=<id>` (`outcome`) |
| **Data** | `$this->orderRecord` (`ConfigboxOrderData` from `ConfigboxModelOrderrecord::getOrderRecord()`) on the checkout, each section and the payment result page; the delivery and payment options (`ConfigboxDeliveryMethodData[]`, `ConfigboxPaymentmethodData[]`); the customer form's `$this->customerData` (`ConfigboxUserData`); the payment result's `$this->payment` (a row of `#__cbx_classic_payments` (old name `#__configbox_payments`)). See [Data](#data) |
| **Texts** | `CHECKOUT_*` (`CHECKOUT_SECTION_DELIVERY`, `CHECKOUT_ADDRESS_USE` ...), `TEXT_ORDER_BUTTON`, and English text as the key (`KText::_('Review your order')`); override in `language_overrides/<tag>/overrides.ini` |

## Questions for this screen

Ask these after the [nine questions](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
about the store. If nobody answers, use the defaults in brackets.

1. Is **shipping** on, and is there more than one way of delivery? With only one, the list is left out.
   *(yes, two)*
2. Is there more than one **payment method**? With only one, the list is left out. *(yes, two)*
3. Which **customer fields** are shown and required, is there a separate delivery address, and does the store ask
   for [fields of its own](#your-own-fields-in-the-form), such as a purchase order number? *(the defaults, none of its own)*
4. Do shoppers have to agree to the **terms** and the **refund policy**? *(neither)*
5. Is it a new customer or a returning one who can sign in here? *(new)*
6. Does the payment provider show fields of its own on the page, or lead to its own website? *(its own website)*
7. Does the order summary show the **SKU** and the **configuration code**? *(neither)*

The wording of this screen, text by text: [Default texts](texts/classic-checkout.md).

## What it looks like

Pictures taken in a demo store, in light and dark (the docs show the one that matches your reading theme). They show one variant each; the text below covers the others.

![The classic checkout under the cart lines: section 1 "Your address" with the customer form (billing address, "Same as billing" for delivery), and section 2 "Review your order" with the order record and "Order and pay". The picture still shows the earlier address form; the text on this page describes the new one.](img/checkout-classic-1440.webp)

*The classic checkout under the cart lines · wide screen, 1440 px*

## What is on it

`.cb-checkout-sections` holds one `cb-section` card per step, numbered by CSS, so the numbers stay
in order when a step is left out:

1. **Address**: the customer form and **Use this address**; once complete, the address as text
   (with an eyebrow per address) and **Change**.
2. **Delivery**: the delivery methods as option rows (`cb-option`: title, hint, price), only with
   more than one to choose from.
3. **Payment**: the payment methods the same way, the method's description as hint.
4. **Review**: the order record (lines, figures, "Ready for dispatch in %s working days."), the
   agreements as check rows (`cb-check`), the provider's own fields where it needs them, and
   **Order and pay** (primary, large; busy "Placing your order…").

The terms and refund policy open in large scrolling dialogs from the agreement rows; their text is
the store's own HTML.

## Interactions

What each control does, what the shopper sees while it works, and where they end up. The checkout
lives inside the cart page: every step is saved by XHR, and only placing the order leaves the page.

**The checkout sections**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Use this address** | Sends the customer form (XHR `checkout` › `storeOrderAddress`) | The button is busy with "Saving your address…". Field problems show only on the fields: a red border and the message under each. A failure that names no field opens the dialog "That did not work", for example "A system error occurred. Please try again later." | Saved: the form gives way to the address as text with **Change**; Delivery, Payment, the order record and the cart's summary are each loaded again in place, as their answers arrive (the summary dims while it waits). Refused: the first invalid field takes the focus. | Same |
| **Change** (under the saved address) | Shows the form again in place of the address text; nothing is sent | None | Focus goes to the form's first visible field | Same |
| A delivery method (option row) | Stores the choice (XHR `storeDeliveryOption`) | A spinner in the row's price column (`.cb-option.is-busy`) | The payment list, the order record and the cart's summary are loaded again, since methods and fees depend on the delivery | Same |
| A payment method (option row) | Stores the choice (XHR `storePaymentOption`) | A spinner in the row's price column | The order record and the cart's summary are loaded again with the payment fee | Same |
| Agreement check rows | Ticks the box; nothing is sent | None | Checked only when **Order and pay** is pressed | Same |
| **Terms and Conditions**, **Refund Policy** (beside the check rows) | Opens a large scrolling dialog with the store's text | None | Closed with the × ("Close"), Esc or a click beside it | Same |
| **Details** (a line of the order record) | Opens a dialog with the line in full: selections, SKU, prices, "Show all" | None | Closed with the ×, Esc or a click beside it | Same |
| **Order and pay** | First checks the agreements, then places the order (XHR `placeOrder`) | A missing agreement opens the dialog with "Please agree to the terms and conditions.", "Please agree to the refund policy." or "Please agree to the terms and conditions and to the refund policy.", and nothing is sent. Otherwise the button is busy with "Placing your order…" and stays busy until the browser has left. A refusal opens the dialog: "Please complete your order address.", "Please choose a payment method.", "Please choose a delivery method." or "The payment could not be started. Please try again or choose another payment method." | The cart is emptied. The browser goes to the payment provider's page, or for on-site payments, bank transfer and a failed start to the [payment result page](#the-payment-result-page). An older payment connector instead loads its own step into the Review section and sends the shopper on from there. | Full width below 768px |

The dialog for refusals is the cart page's "That did not work" with **OK**; when it closes, the
focus returns to the control that was used. Back in the browser closes the checkout and reloads the
[cart](cart.md); Forward or a reload opens the checkout again where it was. A saved address reloads
Delivery, Payment, the order record and the summary separately, each as its answer arrives, so
design their in-between states.

**The customer form** (in the checkout, the quote request, Save cart and the profile)

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Same as billing** | Unticked, the delivery fields appear; the first time, the billing values are copied into them. Ticked, they hide again. | None | Focus stays on the box | The two address blocks are stacked below 576px |
| **Country** | Loads the country's states into **State** (XHR); with cities set up, County and City follow the same way | None | The dependent select is refilled in place | Same |
| **Change** ("E-mails in %s, times in %s") | Opens the language and time zone fields under the line (`aria-expanded`) | The line rewrites itself as the fields change | Stays open until closed | Same |
| Typing in a marked field | Takes the red mark and the message away | None | None | Same |
| **Sign in** (beside "Do you have an account?") | Opens the [sign-in card](classic-quotes-and-account.md#sign-in) in a dialog, with forgotten passwords, passkeys and the second step | As on the card | The form reloads in place with the customer's saved data | Same |

**The payment result page**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| The page itself while "Your payment is being processed" | Asks the server every 4 seconds for about 3 minutes, only where the provider can confirm on its own (webhook or polling) | The turning clock and "This page updates by itself." | When the outcome changes, the page goes to the page of the new outcome. After 3 minutes the clock stands still and the sentence goes. | Same |
| The provider's fields ("Complete your payment") | The provider's module is mounted into the page | The button **Pay %s** opens once the fields are there; sending: busy "Checking your card…". The provider's messages appear above the fields (`.cbx-onsite-messages`) | Settled: the page goes on to the confirmed result | Same |
| **Back to checkout** (failed) | Loads the cart page | Normal link | The [cart](cart.md#states-and-messages) reopens its checkout as the shopper left it (address saved, choices stored), to retry or switch the payment method | Same |
| **Copy** (bank transfer) | Copies the IBAN, the amount or the reference | The button says "Copied" for two seconds | Stays on the page | Same; the value stands under its label |
| **View your order** | Loads the order page | Normal link | The order page `userorder` in [Sign-in, classic account and classic quotes](classic-quotes-and-account.md#the-classic-account) | Same |
| **Continue shopping** | Loads the product list set in the settings | Normal link | [Product list](product-list.md) | Same |

## How it connects

| Direction | Screen | When |
|---|---|---|
| From | [Cart](cart.md#the-ways-out), **Checkout** | `cart-exits-classic`, where the customer group has **Enable checkout** |
| From | [Cart](cart.md#states-and-messages), resumed checkout | **Back to checkout** on a failed, cancelled or expired payment: the cart page opens the checkout again by itself |
| From | [Cart](cart.md#interactions), browser history | Forward after Back, or a reload while the checkout is open |
| To | The payment provider's page | A provider that takes the payment on its own page; it returns to the payment result page |
| To | [The payment result page](#the-payment-result-page) | After the provider, and at once for on-site payments, bank transfer and a payment that could not start |
| To | [Cart](cart.md) | The browser's Back while the checkout is open |
| To | [Order page](classic-quotes-and-account.md#the-classic-account) (`userorder`) | **View your order** on the payment result page |
| To | [Product list](product-list.md) | **Continue shopping** on the payment result page, when **Product List for continue shopping** is set |

The [customer form](#the-customer-form) is the same on
[the classic quote request and Save cart](classic-quotes-and-account.md#the-classic-quote-request)
and on [the profile](classic-quotes-and-account.md#the-classic-account), with the fields set for
each form.

<!-- FLOWS: generated by docs/internal/tools/storefront_flows.py -->
**In these flows:** [From product to order, by Commerce mode](flows.md#from-product-to-order-by-commerce-mode) · [Leaving the cart](flows.md#leaving-the-cart) · [Accounts: classic and Commerce](flows.md#accounts-classic-and-commerce)
<!-- /FLOWS -->

## The customer form

Used in the checkout, the quote request, Save cart, the profile and the back office's customer record. The
billing address, then the delivery address below it, at most 48rem wide; related fields share a row on wide
screens and stand below each other on a phone. The delivery fields open under "Same as billing" when it is
unticked (or from the start with **Show delivery address fields by default**) and start as a copy of the
billing address. Language and time zone fold into one line, "E-mails in %s · times in %s", with **Change**.
With **Show recurring customer login** on, guests read "Do you have an account?" above the form;
**Sign in** opens the sign-in dialog.

Which fields appear and which are required is set per form in **Customer fields** (*Displayed* and
*Required*, for Checkout, Quotation, Save Order and Profile). With cities set up for a country, City and
County become selects. Country, state and the phone number's country code are searchable lists. Required
fields get a `*`, the others "optional". A field that is wrong gets a red border and a message below it that
says what to do; the message has its place from the start, so nothing moves, and the first such field takes
the focus.

Customize it, cheapest first:

| To change | Use |
|---|---|
| Colours, corners, heights | The tokens: `--cb-field-border`, `--cb-radius-control`, `--cb-control-height`, `--cb-primary` (ticked boxes), `--cb-danger` |
| Labels and messages | `overrides.ini`; the messages are `CUSTOMER_FIELD_*` and `COMMERCE2_FIELD_*` |
| Order and rows of the address fields | Override the part `address_rows.php`: it writes both addresses, `$this->addressSection` says which one |
| One part | Override it alone: `login.php`, `address_fields.php` (the sections, language, newsletter, account), `address_rows.php`, `store_fields.php` (your own fields), `admin_only_fields.php`, `user_only_fields.php`, `hidden_user_fields.php` |
| Fields | [Your own fields](#your-own-fields-in-the-form) with one definition each, no template |
| A field in your own markup | `getTextFieldHtml()`, `getPhoneFieldHtml()`, `getYesNoHtml()` and `getFieldHtml()` (any control) of the view give the label, the mark, the message's line and the attributes the script needs |
| What happens when a guest signs in or the address is saved | The events `cbViewInjected` and `cb.checkout.address_saved` on `document` |

### Your own fields in the form

Add the field to the customer in `model_property_customization/customers.php`
([Extending stock models](../com_configbox_extending_stock_models.md): the definition, the side table or column) and
say with `customerForms` which forms have it:

```php
function customPropertyDefinitionsCustomers() {
    return array(
        'po_number' => array(
            'name'           => 'po_number',
            'type'           => 'string',
            'maxLength'      => 64,
            'label'          => KText::_('PO_NUMBER', 'Purchase order number'),
            'required'       => 1,
            'messageMissing' => KText::_('PO_NUMBER_MISSING', 'Enter your purchase order number.'),
            'customerForms'  => array('checkout', 'quotation'),   // or true: also saveorder and profile
            'positionForm'   => 900000,
            'storeExternally' => true, 'foreignTableName' => '#__my_customer_fields',
            'foreignTableAlias' => 'my_customer_fields', 'foreignTableKey' => 'user_id',
        ),
    );
}
```

- **Where:** below the VAT number, one field per row and as wide as the address lines, ordered by `positionForm`. Two
  beside each other: override `store_fields.php` and put both into one `.customer-form-row`. The customer record in
  the back office has every field with the key `customerForms`.
- **Who may set it:** a customer sets the field with the forms that have it only; a value posted with another form is
  dropped and the stored one stays. Give **internal fields** (a credit note, a customer class) `'customerForms' =>
  false`: no customer can set them, and the staff have them in the customer record. Without the key the field is in no
  form, but a posted value is taken, because a store's own template may have the field: do not leave the key out for a
  field that customers must not change. A controller of your own that stores the form passes the form type on:
  `$model->getDataFromRequest('checkout')`.
- **Look:** `string` (with `USE_TEXTAREA` a longer text), `number`, `dropdown` and `radio` (a list, searchable above
  10 entries), `boolean` and `phone` look like the form's own fields. Any other type, yours included, writes its own
  control (`getBodyAdmin()`), between the form's label and message line; give the control the class `cb-field` and the
  id of the field's name. A `unit` stands beside the field.
- **Required:** `required` gives the star and `aria-required`; the form and the server refuse the empty field with
  `messageMissing` (else "Please fill in this field."), with the red frame, the message and the focus of the other
  fields. Every type's own `check()` runs too. With `appliesWhen` only the server checks it: the form has the field
  always and without a star.
- **Stored** with the customer's record; a form without the field leaves the value alone. An order keeps its own copy
  of the stock fields only: what has to stay on the order goes into `custom_1` to `custom_4`, or is copied by an
  observer of `onConfigBoxUpdateOrderAddress`.

`user_only_fields.php` carries `custom_1` to `custom_4` as hidden inputs; show one there with
`getTextFieldHtml('custom_1', 'Your label')`. The back office's customer record shows them too.

### What the parts and the scripts rely on

| | |
|---|---|
| On `$this` in every part | `$this->customerData` (the values), `$this->formType` (`checkout`, `quotation`, `saveorder`, `profile`), `$this->isStorefront` (false in the back office), `$this->fieldCssClasses[<name>]`, `isRequired('<name>')` |
| On `$this` in one part | `address_rows`: `$this->addressSection` (`billing`, `shipping`), written with `renderAddressRows()`; `address_fields`: `$this->allowDeliveryAddress`, `$this->useOptionalRegistration`, `$this->languageDropDownHtml`; `store_fields`: `$this->storeFields` (the definitions as property objects), written with `getStoreFieldHtml($property)`; `admin_only_fields`: `$this->groupDropDownHtml` |
| Classes | `.customer-field.customer-field-<name>` around each field, with `.required-field`, `.unused-field` (not in this form), `.has-no-data` (no states to choose), `.is-invalid`, `.store-field` (yours); `.customer-form-row`; `.customer-form-section-billing`, `-delivery` |
| Attributes of a control | `id` and `name` are the field's name; `data-required`, `data-message-missing`, `data-validate="email"`, `data-message-invalid`, `data-repeats="<other field>"` (compared only once it is filled in); the message's line has the id `<name>_error` |
| Events on `document` | `cbViewInjected` (a section was loaded again: look for your elements anew), `cb.checkout.address_saved` (jQuery event with `{ customerData, orderData }`) |
| On the server | `onAfterStoreRecord` (`$modelName`, `$data`), `onConfigBoxUpdateOrderAddress` (`$orderAddress`, `$orderId`), `onCustomerRegistration` (`$customer`) |

## Variants

| Variant | When | What changes |
|---|---|---|
| `address-form` / `address-done` | The order's address is complete | The form, then a summary with "Change" |
| `no-shipping` | **Disable Shipping** | No delivery section |
| `choose-delivery` / `choose-payment` | More than one option for the customer's country, weight and group | A list; with one option it is left out and that option is used |
| `agree-terms` / `agree-refund` | **Explicit agreement to terms**, **Explicit agreement to refund policy** | Check rows that must be ticked |
| `review` | Always | The order record, with the configuration code when **Show the configuration code to customers** is on, and the SKU column with **Show SKU in checkout record** |
| `psp-bridge` | The payment provider needs a step on the page | The provider's own fields or redirect |

## The payment result page

One card: an icon, a heading, one or two sentences, and the buttons **View your order** and
**Continue shopping** (when a list is set). The card spans the width the payment page's columns span, from its
left edge; its sentences keep a readable line length. The card with the provider's form (`onsite`) is as wide as
the payment page's form column. Headings have no full stop; "Thank you for your order" is
`PAYMENTS_RESULT_THANKS_TITLE`.

| Variant | When | What the shopper sees |
|---|---|---|
| `paid` | The payment is settled | "Thank you, your payment has arrived" and "Your payment is confirmed. Your order number is %s." |
| `pending-transfer` | Bank transfer | "Thank you for your order" and the payment details. With a Swiss QR bill: a QR code and a table of account holder, IBAN (in groups of four; **Copy** copies it without spaces), amount (as the store shows amounts, "€ 119.00"; **Copy** copies the figure, 119.00) and reference, the last three with **Copy**, and a note on the reference. With another provider: its lines and the reference as text |
| `pending` | The provider still confirms | "Your payment is being processed"; where the provider can confirm on its own, "This page updates by itself.": it checks every 4 seconds for about 3 minutes and moves on |
| `onsite` | The payment finishes on the page | "Complete your payment", the order and its amount, the provider's form; messages stand above it |
| `failed` | Payment failed, was cancelled or ran out of time | "Your payment was not completed", **Back to checkout**, **View your order** |
| `refunded` | The payment was refunded | "Your payment was refunded" |
| `check` | The amount that arrived is not the order's | "We need to check your payment", "Please do not pay again and contact us." |
| No payment record | Connectors of CBX 3 (bank transfer, cash on delivery) | The same card with the connector's own text |

Two sentences depend on facts: "No money was taken." needs the provider's refusal (not the shopper's
own way back, not a time that ran out), and the one about an e-mail needs a customer notification
for the status "Paid". Card fields look as on the
[Commerce payment page](checkout-and-quotes.md#the-payment-page).

## States and messages

| State | What the shopper sees |
|---|---|
| Saving the address | "Saving your address…" on the button |
| Choosing an option | The option row shows a spinner in its price column |
| Agreements missing | A dialog: "Please agree to the terms and conditions.", "…to the refund policy." or both |
| Incomplete | "Please complete your order address.", "Please choose a delivery method.", "Please choose a payment method." |
| Payment could not start | "The payment could not be started. Please try again or choose another payment method." |
| Summary lines | "No delivery chosen", "No payment method chosen" |

## Phone and tablet

- **Below 768px** the order button is full width; from 768px it sits on the right, at least 15rem.
- Addresses flow in columns at least 13.75rem wide.

## Data

What the templates have to show, where it comes from, and its shape. Each template reads from `$this`,
its view object. The view classes (in `src/Sales/Views/`: `CheckoutView.php`,
`CheckoutAddressView.php`, `CheckoutDeliveryView.php`, `CheckoutPaymentView.php` and `RecordView.php`; in
`src/Payment/Views/`: `CheckoutPspBridgeView.php` and `PaymentResultView.php`;
`src/Customer/Views/CustomerFormView.php`) declare their
properties with doc comments, so they are the list of what a template can use. The payment result
page also sets `user`, `total` and `placeOrderPermitted` without declaring them.

Every part of the checkout shows the same thing: the classic order record that **Checkout** made
from the cart (`order_id` in the requests).

### Data: the checkout and its sections

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `orderRecord` (`checkout`, `checkoutaddress`, `checkoutpspbridge`) | The order: its lines, totals (regular and recurring), discount, the chosen delivery and payment, the order address, the customer group, the currency, the tax summary, the payable amount | `ConfigboxModelOrderrecord::getOrderRecord()` | `ConfigboxOrderData`; lines `positions` (`ConfigboxOrderPositionData[]`), `orderAddress` (`ConfigboxUserData`), `delivery` (`ConfigboxDeliveryMethodData`), `payment` (`ConfigboxPaymentmethodData`), `groupData` (`ConfigboxGroupData`), all in `classes/datahelpers/` |
| `orderAddressFormHtml`, `orderAddressHtml`, `deliveryHtml`, `paymentHtml`, `orderRecordHtml` (`checkout`) | The sections, already rendered: the customer form (form type `checkout`, filled from `orderRecord->orderAddress`), the saved address, delivery, payment, the order record | the views `customerform`, `checkoutaddress`, `checkoutdelivery`, `checkoutpayment`, `record` | HTML strings; their data is described below |
| `termsHtml`, `refundPolicyHtml` (`checkout`) | The store's terms and refund policy, for the dialogs | the store record, `ConfigboxStoreHelper::getStoreRecord()` (fields `tac`, `refundpolicy`) | HTML strings |
| `orderAddressComplete`, `useDelivery`, `confirmTerms`, `confirmRefundPolicy`, `canGoBackToCart`, `useGaEnhancedTracking` (`checkout`) | Whether the address is done, whether there is a delivery section, which agreements are asked, whether the order may go back to the cart, GA tracking | `ConfigboxUserHelper::orderAddressComplete()`, `ConfigboxPermissionHelper`, settings | Booleans (the agreement flags are the setting's `'0'`/`'1'`) |
| `orderId`, `viewAttributes`, `backToCartUrl` (`checkout`) | The order's id; the root's `data-url-*-view` attributes for the section reloads; the back-to-cart task | the view class | Integer and strings |
| `options`, `selected` (`checkoutdelivery`, `checkoutpayment`) | The delivery or payment methods offered for this order's country, weight and group, with their prices; the chosen one's id (else the first) | `ConfigboxModelOrderrecord::getOrderRecordDeliveryOptions()`, `getOrderRecordPaymentOptions()` | `ConfigboxDeliveryMethodData[]`, `ConfigboxPaymentmethodData[]`; `selected` an id |
| `mode`, `optionsHavePricing` (`checkoutdelivery`, `checkoutpayment`) | Net (`b2b`) or gross (`b2c`) prices for the group; whether any option costs something | `ConfigboxPrices::groupShowsNet()`, the options | String, boolean |
| `shopData`, `pspSettings`, `pspBridgeFilePath`, `successUrl`, `failureUrl`, `cancelUrl`, `notificationUrl` (`checkoutpspbridge`) | What a payment connector's own step needs: the store record, the connector's settings for this order, its `bridge.php`, the addresses the provider returns to | `ConfigboxStoreHelper::getStoreRecord()`, `ConfigboxPaymentSecrets::getSettingsForOrder()`, `ConfigboxPspHelper` | Store record (see below), `KStorage`, strings |

### Data: the order record and a line's details

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `orderRecord` (`record`) | The order the record lists, handed in by the parent view | the parent view, else `ConfigboxModelOrderrecord::getOrderRecord()` | `ConfigboxOrderData` |
| `positionHtml`, `positionHasDetails` (`record`) | Per line: the details dialog, already rendered by the `position` view; whether the line has a **Details** link | the view class | Arrays keyed by the line's id: HTML strings, booleans |
| `hideSkus`, `showConfigurationCode`, `showProductDetails`, `showIn`, `showChangeLinks` (`record`) | Which columns and links show, and where the record is shown | settings, the parent view | Booleans, string |
| `orderMetaData` (`record`) | The order's id, cart, customer, currency and grand totals with delivery and payment, for tracking code | the view class | Plain array |
| `position`, `order` (`position`) | The line in full, and its order | the order's `positions` | `ConfigboxOrderPositionData`, `ConfigboxOrderData` |
| `positionImageSrc`, `positionImageWidth`, `positionImageHeight`, `showSkus`, `showConfigurationCode`, `fullListUrl` (`position`) | The line's picture and its size, the SKU and code switches, the "Show all" address in a mail | the view class, settings | Strings, integers, booleans |

### Data: the customer form

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `customerData` | The customer's billing and delivery address, language, group and the rest of the customer row, with names filled in (language, country, state …) | `ConfigboxUserHelper::getUser()`; in the checkout the parent passes `orderRecord->orderAddress` instead | `ConfigboxUserData` (extends `ConfigboxDbUserData`, `classes/datahelpers/`) |
| `customerFields`, `customerFieldsJson` | Per field: shown and required for each form (`show_<form>`, `require_<form>`, where the form is `checkout`, `quotation`, `saveorder` or `profile`) | `ConfigboxUserHelper::getUserFields()`, the rows of `#__cbx_user_field_definitions` (old name `#__configbox_user_field_definitions`) (**Customer fields**) | Objects keyed by field name; the same as JSON for the script |
| `formType`, `fieldCssClasses` | Which form this is; per field its state classes (`required-field`, `unused-field`, `has-no-data`) | the parent view (`setFormType()`), the view class | String; array of strings keyed by field name |
| `storeFields` | The fields the store added to the customer for this form | `ConfigboxModelCustomers::getStorePropertiesForForm()`; see [Your own fields in the form](#your-own-fields-in-the-form) | `KenedoProperty[]` keyed by field name |
| `isStorefront`, `addressSection` | Whether the form has the storefront's look (not in the back office); in `address_rows.php`, which address it writes (`billing`, `shipping`) | the view class | Boolean, string |
| `useLoginForm`, `useOptionalRegistration`, `useCityLists`, `allowDeliveryAddress`, `userIsAdmin` | "Do you have an account?", "Set up an Account", city selects, the delivery fields, the admin's group select | settings (**Show recurring customer login**), the customer fields, the platform | Booleans |
| `languageDropDownHtml`, `groupDropDownHtml`, `viewDataAttributes` | The language select, the customer group select (admin only), the root's `data-*` attributes | `KenedoHtml::getSelectField()`, the view class | HTML strings |

### Data: the payment result page

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `orderRecord` | The order the page is for | `ConfigboxModelOrderrecord::getOrderRecord()` | `ConfigboxOrderData` |
| `shopData` (also `shopdata`) | The store, for the bank details and its name | `ConfigboxStoreHelper::getStoreRecord()` | Store record (see below) |
| `payment` | The order's latest payment attempt | a query on `#__cbx_classic_payments`, newest first | A database row (`stdClass`: `provider`, `flow`, `state`, `amount_minor`, `currency`, `transfer_reference`, `meta` …); `null` for an order without one, and then a connector's `result.php` or `default.php` renders instead of `payments.php` |
| `outcome`, `attempt` | The outcome the page shows (`thank-you`, `payment-pending`, `payment-failed`), worked out from the payment's state, not from the address; how many attempts the order has | `ConfigboxPaymentUrls::outcomeForState()`, a count of the order's payments | String, integer |
| `instructions`, `qrSvg` | Bank transfer: the lines to show and the reference; the Swiss QR code | the payment's `meta` JSON; `ConfigboxPaymentProviderSwissqrbill::renderQrSvg()` | Plain array (`kind`, `qrPayload` …); SVG string |
| `clientConfig`, `clientModuleId`, `onsiteReturnUrl`, `onsiteTexts`, `providerDrawsFields` | On-site payments: what the provider's module needs, the script module to mount, where the result is checked, the shop's words for the form (`hooks.texts`), whether the card fields are the provider's own | the payment's `meta` JSON, the provider (`ConfigboxPaymentRegistry`), `ConfigboxPaymentService::returnUrlFor()` | Plain arrays, strings, boolean |
| `amountText`, `amountIsWrong`, `noMoneyTaken`, `customerGetsPaidMail` | The amount in the payment's currency; whether another amount arrived than the order's; whether the provider itself refused, so nothing was charged; whether the store mails the customer when an order is paid | the payment, its events, the notifications | String, booleans |
| `pollEnabled`, `statusUrl` | Whether the pending page asks the server again, and where | the provider (webhook or polling), `ConfigboxPaymentUrls` | Boolean, string |
| `purchaseData` | The purchase for tracking, given once, when the payment is settled | `ConfigboxPaymentOrderBinding::claimPurchaseTrackingData()` | Plain array, or `null` when not settled or already given |
| `showContinueButton`, `urlContinueShopping`, `linkToOrder`, `linkToCustomerProfile`, `linkToDefaultProductList`, `backToCheckoutUrl` | The links on the page | settings (**Product List for continue shopping**), `KLink::getRoute()` | Boolean, strings |

The classic order and its lines are not property-driven models (`ConfigboxModelOrderrecord` defines
no properties), so there is no generated record class for them; the data classes above are the
shape. The same order as the Commerce API and webhooks give it:
[`checkout-order`](../../technical/reference/webhooks/payload-checkout-order.md). The payment ledger
`#__cbx_classic_payments` (`ConfigboxModelPayments`) has no generated shape either; it is not the
Commerce `payment` record.

Two records here are KenedoModel records with a generated shape (see
[KenedoModel](../../technical/com_configbox_kenedo_model.md) and
[Type generation](../../technical/com_configbox_type_generation.md)):

- The store record comes from `ConfigboxModelShopData::getRecord()`, entity `store`:
  `generated/records/read/store.php` and `generated/schemas/read/store.json`. It carries the fields a
  store added through `model_property_customization/`, and once the store re-runs
  `configbox:generate-types`, its generated shape has them too.
- `customerData` is the row of `#__cbx_users` (old name `#__configbox_users`), the table of `ConfigboxModelCustomers`, entity
  `customer` (`generated/records/read/customer.php`). `getUser()` reads the whole row, so a field a store
  added to that model, with its column, comes along; in the customer form also one kept in a table of its own. The customer as the API and webhooks give it:
  [`customer`](../../technical/reference/webhooks/payload-customer.md).

To give a template more to show, override the view class or the model as
[Controllers & models](../com_configbox_overriding_controllers_and_models.md) describes, and read the
added value from `$this` in your template override.

## What a store can change on the payment result page

Each part is loaded with `renderView()`, so a file of the same name in
`data/customization/templates/paymentresult/` replaces it alone. What it needs is on `$this`.

| Override | What it shows | Reads from `$this` | Keep |
|---|---|---|---|
| `payments.php` | The card per state and its buttons | all of the above | the `data-*` attributes of `.cbx-payment-result`, `#cbx-purchase-data` |
| `transfer.php` | Bank transfer: the details, the QR code | `instructions`, `qrSvg` | `.cb-copy-btn[data-copy]` (what is copied: the IBAN without spaces, `ConfigboxPaymentUrls::ibanCompact()`; shown with `formatIban()`), `.cbx-transfer-qr[data-payload]` |
| `onsite.php` | The place for the provider's form, and its messages | `clientModuleId`, `clientConfig`, `onsiteTexts`, `onsiteReturnUrl`, `providerDrawsFields`, `billingDetails` | `.cbx-onsite-payment` with its `data-*` (`data-billing-details`: the order's billing address, which the module gets as `hooks.billingDetails`), `.cbx-onsite-message-error` |
| `default.php`, `contact.php`, `links.php` | An order without a payment record | `orderRecord`, `shopData`, the links | nothing |

The form itself is the provider's script module (`mount(container, clientConfig, hooks)`, see
[Payment connectors](../com_configbox_payment_connectors.md)); Stripe's fields take
[`cbx:stripe-options`](checkout-and-quotes.md#technical-details) - there also how a store hands over its own font,
and that a declined card is said only at Stripe's field, not in `.cbx-onsite-message-error` as well. Stripe's
fields start with the order's billing address and country. The sentences per state are texts; a
state of one's own cannot be added, the states are the payment ledger's (`ConfigboxPaymentState`).
Server-side, `onCbxPaymentCreated($payment)`, `onCbxPaymentStateChanged($payment, $fromState, $toState)` and
`onCbxOrderPaid($order, $payment)` follow a payment of the classic checkout
([Events and observers](../com_configbox_events_and_observers.md)).

## Technical details

Where a coding agent looks:

- Change the markup: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md), with the templates in the table above.
- Restyle: [the design guide](../com_configbox_storefront_design.md) for tokens and component classes, [Assets and AMD](../com_configbox_assets_and_amd.md) for `custom.css`.
- Add behaviour: [Assets and AMD](../com_configbox_assets_and_amd.md) for your own modules, `cbViewInjected` and the `cb.checkout.*` events below; server-side reactions (order placed, status changes) in [Events and observers](../com_configbox_events_and_observers.md).
- Change a text: [Language overrides](../com_configbox_language_overrides.md), with the keys above.
- Change what a request does: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) (controllers `checkout` for the steps and `placeOrder`, `cart` for `checkoutCart`, `checkoutaddress`, `checkoutdelivery`, `checkoutpayment`, `checkoutpspbridge` for the section reloads, `paymentresult`, `user` for the customer form's sign-in).
- Payment: [Payment connectors](../com_configbox_payment_connectors.md) for a provider's own step (`bridge.php`, `result.php`); the payment states and the way back after a payment in [Payments](../../technical/com_configbox_payments.md#15-the-post-payment-journey-v12).
- What the screen is for: [US-4.1 to US-4.9](../../functional/com_configbox_user_stories.md#epic-4--checkout); what decides whether it is offered: [the ways out of the cart](../../functional/com_configbox_storefront_screens.md#3-the-ways-out-of-the-cart).

- jQuery events on `document` after each step: `cb.checkout.address_saved`, `cb.checkout.delivery_saved`, `cb.checkout.payment_saved`, `cb.checkout.order_placed` (address and order carry event data). `delivery_saved` and `payment_saved` also come for a method chosen before the script was ready: on start, and after a section is loaded again, the script stores the checked option if the server has another one (`configbox/checkout::storeChoice(input)`; the section's rendered `checked` attribute says what the server has). A method that could not be stored is unchecked again and the error dialog says so (`data-text-choice-failed` on the view).
- The section reload URLs come from the view's `data-url-address-view`, `data-url-delivery-view`, `data-url-payment-view`, `data-url-order-view`, `data-url-psp-view`; a custom template keeps `$this->viewAttributes` on the root.
- Hooks: `.trigger-save-order-address`, `.trigger-show-order-address-form`, `.trigger-place-order`, `.trigger-show-terms`, `.trigger-show-refund-policy`, `.wrapper-psp-bridge` with `.trigger-redirect-to-psp` (the payment provider's bridge, from `psp_connectors/<name>/bridge.php`).
- Customer form fields: `.customer-field.customer-field-<name>`, state classes `.required-field`, `.unused-field`, `.has-no-data`; sections `.customer-form-section-billing`, `.customer-form-section-delivery`.
- Payment result: `payments.php` renders the payment states (`.payment-result-paid`, `-pending`, `-failed`, `-refunded`, `-check`, bank transfer `.cbx-transfer-*`) in a `.cb-payment-state` card; `default.php` (with `contact.php`, `links.php`) only for orders without a payment record; a connector can bring its own `psp_connectors/<name>/result.php`.

The override paths per platform are in [Overriding views and templates](../com_configbox_overriding_views_and_templates.md); scripts in [Assets and AMD](../com_configbox_assets_and_amd.md).

## Settings that change it

| Setting | Where | Effect |
|---|---|---|
| **Enable checkout** | Customer group | Whether the checkout exists |
| **Disable Shipping** | Settings › Shipping | Delivery section |
| Delivery and payment methods | Settings › Shipping, Payment Methods | The option lists |
| **Explicit agreement to terms**, **…to refund policy** | Settings › Checkout | Check rows |
| **Show SKU in checkout record** | Settings › Checkout | SKU column |
| **Default Country**, **Preselect newsletter opt-in**, **Show delivery address fields by default**, **Show recurring customer login** | Settings › Checkout | The customer form |
| **Customer fields** | Settings › Customer fields | Fields shown and required |
| **Show the configuration code to customers** | Settings | Configuration code |
| Terms, refund policy, bank details | Store information | The texts and transfer details |
| **Dispatch Time** | Product | "Ready for dispatch in %s working days." |

## Easy to overlook

- With one delivery or payment method the section disappears entirely.
- The record's "Details" opens a dialog with the line in full (`position`): selections, SKU, prices,
  "Show all".
- A bookmarked thank-you page can show "failed": the page always shows the real outcome.
- Flows: [From product to order](flows.md#from-product-to-order-by-commerce-mode),
  [Leaving the cart](flows.md#leaving-the-cart).
