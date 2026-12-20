---
description: "The addresses of the Commerce checkout's steps (cart exit, checkout, a quote's checkout, a new address, payment) in English and German, how they are built and read, and what a store can change: the words, the links, the pages."
---

# Addresses of the checkout's steps

Every step between the cart and the order has an address a person can read, in the visitor's language. They
are built and read in one place, `helpers/stepaddresses.php` (`ConfigboxStepAddresses`). For the routing rules see
[SEF URLs](../../platform/joomla/com_configbox_sef_urls.md#the-steps-of-the-commerce-checkout).

| Step | Screen | English | German |
|---|---|---|---|
| Request a quote | [The quote request](checkout-and-quotes.md#checkout--quotes) (`commerce2exit`, `for=quote`) | `/en/cart/quote.html` | `/de/warenkorb/angebot.html` |
| "Who is this for?" before the checkout (sales partners' people, store staff) | the same view, `for=checkout` | `/en/cart/checkout.html` | `/de/warenkorb/kasse.html` |
| The former choice of the two (leads to the cart, or to the only way open) | none | `/en/cart/checkout-or-quote.html` | `/de/warenkorb/kasse-oder-angebot.html` |
| Checkout | [The Commerce checkout](checkout-and-quotes.md#the-commerce-checkout) (`commerce2checkout`) | `/en/checkout.html` | `/de/kasse.html` |
| A quote's checkout | the same, after "Accept and check out" | `/en/checkout/quote/7.html` | `/de/kasse/angebot/7.html` |
| A new address on the way (a sales partner's people; a direct customer goes on to the customer area's Addresses tab and back) | [The address book](checkout-and-quotes.md#the-address-book) (`commerce2addresses`) | `/en/checkout/addresses.html` | `/de/kasse/adressen.html` |
| Payment | [The payment page](checkout-and-quotes.md#the-payment-page) (`commerce2payment`) | `/en/checkout/payment/9.html` | `/de/kasse/zahlung/9.html` |
| Request a quote (classic) | [Quote request](classic-quotes-and-account.md) (`rfq`) | `/en/cart/request-quote.html` | `/de/warenkorb/angebot-anfragen.html` |
| Quote requested (classic) | its thank-you page (`rfqthankyou`) | `/en/cart/quote-requested/9.html` | `/de/warenkorb/angebot-angefragt/9.html` |
| Save the cart for later | [Save cart](classic-quotes-and-account.md) (`saveorder`) | `/en/cart/save.html` | `/de/warenkorb/speichern.html` |
| The order, the quote | [Quote and order pages](quote-and-order.md) | the customer area's or the partner area's: `/en/customer-area/orders/9.html` | `/de/kundenbereich/auftraege/9.html` |

- `cart` / `warenkorb` and `checkout` / `kasse` are the menu items **Cart** and **Checkout**. Without them the words
  stand behind the component: `/en/component/configbox/cart/quote.html`.
- For another cart than the visitor's own the cart's id is in the address: `/en/cart/12/quote.html`,
  `/en/checkout/12.html`. It grants nothing; the page checks that the cart is the visitor's.
- The pages are not for search engines (`noindex, nofollow`), have their own title and stand in the breadcrumb after
  their menu item (Cart > Request a quote). The language switcher leads to the same step in the other language.
- Old addresses (`?option=com_configbox&controller=commerce2exit&cart_id=12`) still work and lead on to the new ones.
  The forms, the pages' own requests and the payment provider's return, cancel and webhook addresses are unchanged.
- **Classic checkout.** `/checkout` is also the classic checkout's address. On a store with the Commerce checkout
  (Commerce mode eval or live) it opens the Commerce checkout; a classic checkout names its order and stays classic.
  A store without Commerce sees no change. Nothing to do for the store owner.

## The words in every language

Keys of `ConfigboxCommerce2Partner::PATH_WORDS`; a language without a word uses the English one.

| Language | checkout | checkout-or-quote | payment | quote | request-quote | quote-requested | save |
|---|---|---|---|---|---|---|---|
| English | checkout | checkout-or-quote | payment | quote | request-quote | quote-requested | save |
| Czech | pokladna | pokladna-nebo-nabidka | platba | nabidka | zadost-o-nabidku | nabidka-vyzadana | ulozit |
| Danish | kasse | kasse-eller-tilbud | betaling | tilbuddet | anmod-om-tilbud | tilbud-anmodet | gem |
| German | kasse | kasse-oder-angebot | zahlung | angebot | angebot-anfragen | angebot-angefragt | speichern |
| French | caisse | caisse-ou-devis | paiement | offre | demander-un-devis | devis-demande | enregistrer |
| French (Canada) | caisse | caisse-ou-soumission | paiement | soumission | demander-une-soumission | soumission-demandee | enregistrer |
| Spanish | finalizar-compra | compra-o-presupuesto | pago | presupuesto | solicitar-presupuesto | presupuesto-solicitado | guardar |
| Finnish | kassa | kassa-tai-tarjous | maksu | tarjous | pyyda-tarjous | tarjous-pyydetty | tallenna |
| Hungarian | penztar | penztar-vagy-arajanlat | fizetes | arajanlat | arajanlat-kerese | arajanlat-elkuldve | mentes |
| Italian | cassa | cassa-o-preventivo | pagamento | preventivo | richiedi-preventivo | preventivo-richiesto | salva |
| Norwegian | kasse | kasse-eller-tilbud | betaling | tilbudet | be-om-tilbud | tilbud-forespurt | lagre |
| Dutch | afrekenen | afrekenen-of-offerte | betaling | offerte | offerte-aanvragen | offerte-aangevraagd | opslaan |
| Polish | kasa | kasa-lub-oferta | platnosc | oferta | zapytanie-ofertowe | zapytanie-wyslane | zapisz |
| Portuguese (Brazil) | finalizar-compra | compra-ou-orcamento | pagamento | orcamento | solicitar-orcamento | orcamento-solicitado | salvar |
| Portuguese (Portugal) | finalizar-compra | compra-ou-orcamento | pagamento | orcamento | pedir-orcamento | orcamento-pedido | guardar |
| Romanian | finalizare-comanda | comanda-sau-oferta | plata | oferta | cere-oferta | oferta-ceruta | salveaza |
| Russian | oformlenie-zakaza | zakaz-ili-predlozhenie | oplata | predlozhenie | zaprosit-predlozhenie | zapros-otpravlen | sokhranit |
| Slovak | pokladna | pokladna-alebo-ponuka | platba | cenova-ponuka | ziadost-o-ponuku | ponuka-vyziadana | ulozit |
| Swedish | kassa | kassa-eller-offert | betalning | offert | begar-offert | offert-begard | spara |
| Turkish | siparisi-tamamla | siparis-veya-teklif | odeme | teklif | teklif-iste | teklif-istendi | kaydet |

The new address uses the customer area's word for addresses (`adressen`, `adresses`, …). The first word of the
checkout's addresses is the Checkout menu item's alias where there is one, so on a German site it is whatever that
item's alias is (`kasse` on the demo site). The checkout's word is reserved in every language: no product or product
list gets it as its SEF Segment (it gets `kasse-2`); one that had it before keeps it.

## What a store can change

| Want | Where |
|---|---|
| Another word for a step, per language | the event [`onConfigboxGetStepAddressWords`](../com_configbox_events_and_observers.md#addresses) `(&$words, $languageTag)`: `$words` is key => word (`checkout`, `checkout-or-quote`, `payment`, `quote`, `addresses`, `request-quote`, `quote-requested`, `save`). Lower-case letters, digits and hyphens; anything else falls back to core's word. Links built before keep working, the English and core words are still read. |
| Another first word | the alias of the menu items **Cart** and **Checkout** (or a menu item of the step's own view, which then wins) |
| Words no product or list may have | the event [`onConfigboxGetReservedAddressWords`](../com_configbox_events_and_observers.md#addresses) |
| How a step's address is built or read | the controllers' `getUrlSegments()` (`ConfigboxControllerCommerce2Exit`, `…Commerce2Checkout`, `…Commerce2Addresses`, `…Commerce2Payment`, `…Rfq`, `…Rfqthankyou`, `…Saveorder`), which hand over to `ConfigboxStepAddresses::getUrlSegments()`; override the controller in the customization folder |
| Which links a page offers | the views' `$this->urlCheckout`, `urlAddAddress`, `urlBack`, `urlPlaceOrder` … (`ConfigboxStepAddresses::getExitLink()`, `getCheckoutLink()`, `getQuoteCheckoutLink()`, `getAddressesLink()`, `getPaymentLink()`, `getQuoteRequestLink()`, `getQuoteRequestedLink()`, `getSaveCartLink()` give the links before routing) |
| Breadcrumb, robots | `ConfigboxStepAddresses::describePage()` is called by the views' `prepareTemplateVars()`; a view override decides |

On WordPress the addresses have no `.html`, the cart's steps hang off the cart page's address and a page of the site at
the checkout word keeps it: see the [WordPress platform guide](../../platform/wordpress/com_configbox_wordpress_platform_guide.md#the-checkouts-steps).

How to listen to an event: [Events and observers](../com_configbox_events_and_observers.md). How to override a
controller: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md).

The hand-over of the classic checkout's address to the Commerce checkout is `ConfigboxControllerCheckout::display()`
with `openCommerceCheckout()`; a store that wants it otherwise overrides that controller.

A word must not be another logical name's word in the same language: `ConfigboxCommerce2Partner::getPathKey()` reads
every word of the partner and customer areas back through the same map. The key `save` is shared with the areas'
`act=save` on purpose (their form posts translate with it).

**Not customizable**: the order in which `router.php` reads a step's words (before the views' own cases, after the
payment outcome words and the areas' words). The router runs before the customization folder's classes are asked.

## On WordPress and Magento

The words are the same and come from the same map, but the hosts build addresses their own way:

- **WordPress** routes the storefront pages through its adapter (`KenedoPlatformWordpress`); these steps are not routed
  there yet and keep their query-string addresses. A published WordPress page `/checkout` or `/cart` (WooCommerce) wins.
- **Magento** runs checkout itself: the Commerce checkout, its payment page and the cart exit are not offered there.
