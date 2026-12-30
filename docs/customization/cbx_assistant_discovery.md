---
description: "Change what your store tells AI assistants about itself before they connect: the catalogue at /.well-known/ai-catalog.json, its sample questions, further entries of your own, and the MCP server card."
---

# Customization — what assistants can find out about your store

> **Audience:** developers · **Scope:** the catalogue for assistants, the MCP server card and the link in the page · **From:** CBX 4.2

A store with **Customers' AI Assistants** switched on (and the add-on `ai`) publishes two documents for programs that know
only its address:

| Address | Format | Class in `src/Agents/Discovery/` |
|---|---|---|
| `/.well-known/ai-catalog.json` | Agentic Resource Discovery (ARD) 1.0: a list of entries, here one, which leads to the card | `AiCatalog` |
| `/cbx-api/mcp/server-card` | MCP server card (an experimental MCP extension): name, version, address of the storefront's MCP server | `ServerCard` |

Every storefront page that shows a part of CBX names the catalogue in its head: `<link rel="ai-catalog" href="…">`.

Both are public. **Whatever you put in is readable by everybody**: no customer prices, no hidden products, no addresses of the back office.

## Change an entry, or add your own

Write an [observer](com_configbox_events_and_observers.md). Both events hand over the finished document by reference:

| Event | Arguments | Called |
|---|---|---|
| `onCbxAiCatalogBuilt` | `(&$catalog)` | at each request for the catalogue |
| `onCbxServerCardBuilt` | `(&$card)` | at each request for the card |

```php
// <customization>/custom_observers/Assistants.php
<?php
defined('CB_VALID_ENTRY') or die();

class ObserverAssistants {

    public function onCbxAiCatalogBuilt(&$catalog) {

        // Your own sample questions: 2 to 5
        $catalog['entries'][0]['representativeQueries'] = [
            'Which fire doors can you make to measure?',
            'I need a door for a 90 cm opening. What fits?',
        ];

        // Something else your website offers
        $catalog['entries'][] = [
            'identifier' => 'urn:air:shop.example.com:fitting-guide',
            'type' => 'text/markdown',
            'url' => 'https://shop.example.com/fitting-guide.md',
            'displayName' => 'How to measure an opening',
        ];
    }
}
```

An entry needs an `identifier`, a `type`, and **either** `url` **or** `data`. One without them is left out, with a line in the log.
To publish an empty catalogue, set `$catalog['entries'] = []`. An observer that throws changes nothing: the document is CBX's own then,
and the log has the message.

Answers may be cached for five minutes.

## The words

The sample questions and the description are ordinary texts, for [language overrides](com_configbox_language_overrides.md):

| Key | English |
|---|---|
| `CBX_AGENT_CARD_DESCRIPTION` | Find and configure the products of this store. (at most 100 characters) |
| `CBX_AGENT_QUESTION_PRODUCTS` | Which products can I configure at %s? |
| `CBX_AGENT_QUESTION_CONFIGURE` | Help me configure this product: %s. |
| `CBX_AGENT_QUESTION_PRICE` | What does this product cost the way I need it: %s? |
| `CBX_AGENT_QUESTION_FIT` | Which product fits what I need? |

Keep each `%s`: the store's name in the first, a product's title in the others.

## Which products are named

The first two that a visitor who is not signed in can configure. The event `onConfigboxFilterCatalogIndexProductIds` applies, the same
one that keeps products from the assistant on your website: a product you hide there is not named here. The question about the price
is asked only for a product whose price every visitor sees.

## Replace a class

As with every [service](com_configbox_service_classes.md), a class at the same path under `CbxCustom\` takes its place:

| Class | Replace it to |
|---|---|
| `Agents\Discovery\PublicProducts` | choose other products |
| `Agents\Discovery\SampleQuestions` | build the questions differently |
| `Agents\Discovery\DiscoveryAddresses` | change the addresses and names |
| `Agents\Discovery\CatalogLink` | leave the link out of the pages, or add it elsewhere |

## A platform of your own

The link needs a host whose `Document` also implements
[`HeadLinks`](com_configbox_platform_interfaces.md). `StandaloneDocument` does and collects the links in
`StandalonePage::$headLinks`; print them in the head of your page. The addresses come with `EndpointAddresses`.

## A store in a folder

Programs look for `/.well-known/ai-catalog.json` at the root of the domain. A store at `https://example.com/shop` answers at
`https://example.com/shop/.well-known/ai-catalog.json`, which only the link in the page leads to. If the root of the domain is yours,
send its `/.well-known/ai-catalog.json` there with a redirect of the web server.

An assistant cannot sign in to a store in a folder: the addresses for signing in are given without the folder. That is a known gap.

## See also

- [Storefront MCP](../technical/com_configbox_storefront_mcp.md#9a-finding-specifying-limits-since-3843) - what the server itself can do
- [Your own tools for assistants](com_configbox_custom_tools.md)
