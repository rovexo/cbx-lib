---
description: "Readable addresses of the storefront's pages on a host without a menu (Laravel, Symfony, an application of your own): what each page's address is made of per language, how a path is read back, what leads on to the present address, and how a store changes words or gives its own pages an address."
---

# Readable addresses of the storefront's pages

On Joomla and WordPress the storefront's addresses hang off the site's menu and pages. A host that has no menu
(CBX for Laravel, CBX for Symfony, an application of your own) gets them from one service,
`Rovexo\CbxCore\Framework\Http\PageAddresses`. It writes a page's address in a language and reads a path back;
the host puts its own parts around the path: `/de/shop/<path>?<query>`.

| Page | Request | English | German |
|---|---|---|---|
| A product list | `view=productlist&list_id=3` | `conveyors` | `foerderer` |
| A product | `view=product&prod_id=16` | `belt-conveyor` | `bandfoerderer` |
| A page of its configurator | `view=configuratorpage&prod_id=16&page_id=25` | `belt-conveyor/dimensions` | `bandfoerderer/abmessungen` |
| The cart | `view=cart` | `cart` | `cart` |
| The steps to the order | see [Addresses of the checkout's steps](step-addresses.md) | `cart/checkout`, `checkout/payment/9` | `cart/kasse`, `kasse/zahlung/9` |
| After a payment | `view=paymentresult&outcome=thank-you&order_id=9` | `thank-you/9` | `thank-you/9` |
| The account, its details, one of its orders | `view=user`, `&layout=editprofile`, `view=userorder&order_id=9` | `user`, `user/edit`, `user/orders/9` | `user`, `user/bearbeiten`, `user/auftraege/9` |
| The customer area | `view=commerce2customer&tab=quotes&quote_id=12&act=pdf` | `customer-area/quotes/12/pdf` | `kundenbereich/angebote/12/pdf` |
| The partner area | `view=commerce2partner&tab=customers&customer_party_id=4&act=edit` | `partner-area/customers/4/edit` | `partnerbereich/kunden/4/bearbeiten` |
| The requests for an account, an invitation | `view=commerce2partnerrequest`, `view=commerce2customerrequest`, `view=invitation&token=…` | `partner-account-request`, `company-account-request`, `invitation/…` | `partner-werden`, `firmenkonto-anfragen`, `einladung/…` |
| The legal pages, the dealer locator | `view=terms`, `view=imprint`, …, `view=partnerlocator` | `terms`, `imprint`, …, `dealer-locator` | the same |

- A product, a configurator page and a product list have the word they got in the back office (the field
  "SEF Segment"), one per language. A product without a word in a language has no readable address in it.
- The steps, the customer area and the partner area take their words from `AddressWords`, one row per language.
- The cart, the account, the legal pages and the pages after a payment have one word in every language, unless
  the store names its own (below).
- What has no word stays in the query, in its order: `cart?cart_id=13`, `belt-conveyor?list_id=3`.
- A link that names a task or an output mode (a form, a page's own request, a payment provider's return) and a
  view that has no words keep their plain address (`?view=…`).
- The number of the visitor's own current cart is left out of the steps' addresses; another cart's is written
  (`cart/13/checkout`).

## One address per page and language

Reading takes the asked language's own words first: a product called "Cart" is reached in a language whose
cart has another word. After them, in this order, a path still leads to its page, and the answer names the
page's present address (`ReadAddress::$movedTo`):

1. a word a product, a page or a list **had before** in this language (kept for as long as the setting
   "Old Alias Lifetime" says);
2. the **English** word of a step, an area or a page, and **core's** word where a store changed it;
3. the word of **another language** of the store.

The host answers a request that reads (GET, HEAD) with 301 to that address and serves any other request as it
is: a form's or a payment provider's request would lose its body on the way. A path is the same address
however it is written (capitals, percent-encoding, a slash at its end): such a request is served, not sent on.
The word of a product, a page or a list that is **not published** answers 410 (`ReadAddress::$isGone`); a word
nobody has answers 404.

## What a store can change

| What | How |
|---|---|
| The words of the steps | the event `onConfigboxGetStepAddressWords (&$words, $languageTag)`, as on every platform: [Addresses of the checkout's steps](step-addresses.md) |
| The words of the areas, their tabs and actions | a class `CbxCustom\Sales\Commerce\AddressWords` in the customization folder (`src/Sales/Commerce/AddressWords.php`) that extends core's and has its own `WORDS` |
| The word of the cart, the account, a legal page, a page after a payment, the dealer locator, the lists page | the event `onCbxPageAddressWords (&$words, $languageTag)`: `$words` is name => word for `cart`, `user`, `productlist`, `partnerlocator`, `terms`, `refundpolicy`, `privacypolicy`, `withdrawalform`, `deliveryinfo`, `accessibilitystatement`, `imprint`, `thank-you`, `payment-pending`, `payment-failed`. A word of small letters, digits and hyphens; anything else falls back to core's |
| An address for a page of the store's own | the events `onCbxPageAddressWrite (&$address, $parameters, $languageTag)` and `onCbxPageAddressRead (&$address, $path, $languageTag)`: both run before core and take what the store sets |
| Anything else | a class `CbxCustom\Framework\Http\PageAddresses` that extends core's; every method is `protected` or `public` |

```php
// <customization>/observers/Addresses.php
class ObserverAddresses
{
    // The cart is "warenkorb" in German
    public function onCbxPageAddressWords(&$words, $languageTag)
    {
        if ($languageTag === 'de-DE') {
            $words['cart'] = 'warenkorb';
        }
    }

    // Keep products and lists off the new word
    public function onConfigboxGetReservedAddressWords(&$words)
    {
        $words[] = 'warenkorb';
    }

    // The store's own page ?view=customview&viewname=sizes is /size-guide
    public function onCbxPageAddressWrite(&$address, $parameters, $languageTag)
    {
        if (($parameters['view'] ?? '') === 'customview' && ($parameters['viewname'] ?? '') === 'sizes') {
            $address = new \Rovexo\CbxCore\Framework\Http\WrittenAddress('size-guide');
        }
    }

    public function onCbxPageAddressRead(&$address, $path, $languageTag)
    {
        if ($path === 'size-guide') {
            $address = new \Rovexo\CbxCore\Framework\Http\ReadAddress(['view' => 'customview', 'viewname' => 'sizes']);
        }
    }
}
```

- A page's own words are read before any product's: a store that gives a page a new word adds it to the
  reserved words as well, as above, or a product with the same word is not reached any more.
- Core's word keeps working after a change and leads on to the store's.
- `$path` in the reading event is in small letters, decoded and without slashes at its ends.

## For a host

```php
$addresses = Cbx::get(\Rovexo\CbxCore\Framework\Http\PageAddresses::class);

$written = $addresses->write('index.php?option=com_configbox&view=product&prod_id=16', 'de-DE');
// $written->path === 'bandfoerderer', $written->query === []; null: write the plain address

$read = $addresses->read('belt-conveyor', 'de-DE');
// $read->parameters === ['view' => 'product', 'prod_id' => '16'], $read->movedTo === 'bandfoerderer'
// null: 404 · $read->isGone: 410 · $read->movedTo on GET and HEAD: 301, the query kept
```

`write()` never reads the present request's language, and `read()` gets the path without the host's own parts
(the shop's path, the language's). `''` is the shop's first page. The words of a path are not percent-encoded:
the host encodes each when it writes the address. What stands after a `#` in a link is the host's to keep.

## Which record a page shows

An address made of words names no number. A script, a style rule or a test that needs the record reads it from
the page's main view, the element `.kenedo-view[data-cb-main="1"]`:

| Page | Attributes |
|---|---|
| a product | `data-view-id="product"`, `data-product-id` |
| a list of products | `data-view-id="productlist"`, `data-list-id` |
| a page of the configurator | `data-view-id="configuratorpage"`, `data-product-id`, `data-page-id`, `data-cart-position-id` |

They are there on every platform, with and without readable addresses. A template of your own keeps them by
writing `<?php echo $this->getViewAttributes();?>` on its outer element, as core's templates do.
