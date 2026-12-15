---
sidebar_label: "Product information sources"
description: "Give the AI assistants knowledge the configurator does not hold — photometrics, manuals, certifications, an internal spec database — as inline context or as something they fetch on demand."
---

# Customization — Product information sources (teaching the assistants what your products *are*)

How to **give CBX's AI assistants knowledge that is not in the configurator**: photometric
measurements, installation manuals, a compatibility matrix, certifications, a spec database, anything
your store knows about its products. You declare sources; the assistants read them.

Read `com_configbox_customization_overview.md` first, and
[events & observers](com_configbox_events_and_observers.md) for the mechanism this hangs off. All paths
are relative to the component root `docroot/components/com_configbox/`.

---

## 1. Why this exists

A configurator describes what can be **chosen** — pages, questions, answers, prices, what applies when.
It says nothing about what the product **is**. So an assistant sitting beside it can tell a visitor
which lumen packages exist and cannot tell them whether 2,400 lm is enough for a 4-metre ceiling,
because that is in a photometric report nobody handed it.

Left there, an assistant does not decline. It answers from whatever a general-purpose model believes
about your product category — which is sometimes right, and that is exactly the problem: a confident
wrong answer about a technical product costs more than a refusal.

Every store has this knowledge somewhere. This is how you connect it.

## 2. One registry, several consumers

You declare a source once. Two things read it:

| Consumer | How it reaches the source |
|---|---|
| The [chat advisor](../features/latest/ai-assistant.md) on the configurator and cart | `inline` content lands in its prompt; `fetch` sources become a `get_product_information` tool |
| An agent on the [agentic storefront](../features/latest/agentic-storefront.md) (MCP) | `cbx_shop_list_product_information` to discover, `cbx_shop_get_product_information` to read |

That is deliberate. These are the same questions asked through different doors, and a store that
answers one well and the other from imagination has a bug, not two features.

## 3. The declaration

Return an array of sources from one observer method:

```php
class ObserverProductInfo {

    function onConfigboxGetProductInformationSources($productId) {

        return array(
            array(
                'id'          => 'photometrics',
                'title'       => 'Photometric data',
                'description' => 'Measured lumen output, efficacy, beam angles and distribution per '
                                 .'lamp option. Use for any question about brightness, glare, spacing '
                                 .'or coverage.',
                'mode'        => 'fetch',
                'query'       => 'Optional: the lamp option or measurement of interest.',
                'callback'    => array('MyPhotometrics', 'describe'),
            ),
        );

    }

}
```

| Key | Required | Meaning |
|---|---|---|
| `id` | yes | `[a-z][a-z0-9_]{0,39}`. It becomes an enum value of a tool, so the model types it back verbatim — keep it boring. |
| `description` | yes | **The most important field in this document.** See §5. |
| `title` | no | Human-readable label; defaults to the id. |
| `mode` | no | `inline` or `fetch`; inferred from whichever of `content` / `callback` you gave. |
| `content` | inline | A string, or an array (JSON-encoded for the model). |
| `callback` | fetch | Any callable: `callback($productId, $query, $context)` → string or array. |
| `query` | no | Describes the free-text argument, when your source uses one. |
| `summary` | no | A callable `summary($productId)` → a SHORT form, for the product finder's catalog index. See §4b. |

`$context` carries `cartPositionId` (0 when there is none) and `surface` (`configurator`, `cart`,
`productlist`, `mcp` or `api`), so a source can answer about the configuration in progress rather than
the product in the abstract.

Register the observer the usual way —
[events & observers §4](com_configbox_events_and_observers.md) covers the `custom_observers/` folder
and its connector record. A file in `system_overrides/` that calls
`KenedoObserver::registerObserver()` itself also works, and is convenient when the source is the only
reason the file exists.

## 4. Choosing the mode — this is the whole design decision

**`inline` content goes into the assistant's prompt, in the cached prefix.** It costs its tokens once
per conversation rather than once per message, and the model always has it without asking. Right for
something **small and nearly always relevant**: a warranty summary, a lead-time note, a one-paragraph
positioning statement.

**`fetch` sources are only *described* up front** and read when the model calls for them. Right for
anything **long, rarely needed, or expensive to produce**: a 40-page manual, a photometric table per
lamp option, a remote lookup into a PLM system.

The test is not "how important is this?" but **"what fraction of conversations need it?"** A 30 KB
installation manual is important and belongs in `fetch`, because four conversations in five never
mention installation and all five would have paid for it.

| | `inline` | `fetch` |
|---|---|---|
| Cost | once per conversation, every conversation | once, only when used |
| Latency | none at use time | one extra round trip |
| Model always has it | yes | only after it asks |
| Size cap | 20 KB (`INFORMATION_INLINE_MAX_BYTES`) | 120 KB (`INFORMATION_FETCH_MAX_BYTES`) |
| Good for | short, always-relevant | long, occasional, or costly |

Over the cap, content is **truncated with a note**, not dropped — a partial manual still answers most
questions about itself — and a warning goes to the ConfigBox log naming the source.

## 4b. The short form (`summary`) — and why the product finder needs it

The **product finder** on product list pages (see
[the chat advisor doc §13](../technical/com_configbox_chat_advisor.md)) is briefed with one line per
product for your *whole catalog*, on every turn. Its job is to recognise candidates before the
visitor has said anything, so something has to ride in the prefix — and it cannot be your knowledge
documents, because 200 of those is not a prompt, it is a bill.

So a source may declare a **`summary` callback** next to its content:

```php
array(
    'id'          => 'photometrics',
    'description' => '...',
    'mode'        => 'fetch',
    'callback'    => array('MyPhotometrics', 'describe'),   // the LONG set, on demand
    'summary'     => array('MyPhotometrics', 'oneLiner'),   // the SHORT set, always present
)
```

`summary($productId, $languageTag)` returns a string (or an array, JSON-encoded), trimmed to
`CATALOG_INDEX_SUMMARY_CHARS` (420). It is used **only** for the catalog index, for
`get_product_information` with `detail: 'short'`, and as the site search's `information_summary` field.

**Put the facts first.** The trim cuts the tail, so whatever leads is what survives — and prose is
what you can afford to lose. A summary that opens with a paragraph and ends with the mounting and
the lumen range loses the mounting and the lumen range on every product whose paragraph is long
enough, which is most of them.

**Write it for choosing, not for describing.** The line competes with 200 others, and the model is
using it to decide whether to look closer. What it is for and the one or two facts that separate it
from its siblings beat a well-written paragraph about its construction:

> ✅ `Linear · Suspended · types: Linear Profiles · 2,400-6,800 lm · 3000K/4000K · IP20 — Linear pendant for open-plan offices and classrooms, with a glare-controlled louver…`
>
> ❌ `The ACME Linear is a precision-engineered luminaire combining a die-cast aluminium housing with a high-transmittance diffuser...`

**The storefront's own filters are the best thing you can put here**, if your store has them. They
are the axes the visitor is already given to choose along, and the words they use for them, so a
query describing a need lands on them — the line is indexed in the site search (field
`information_summary`, see the [site search guide](com_configbox_site_search.md)), and `find_products`
matches it too, so a facet in the line is a facet the search can match.

**The summary callback is told the language.** It is called as `callback($productId, $languageTag)`;
the site search builds every language in one request, and while it calls the callback ConfigBox's
current language (`KText`) is switched to that language too. A callback declared with one parameter
keeps working — it just reads the current language, which is then the right one. Read translated
texts for that language explicitly where you can: ConfigBox's cached product getter memoises by id
alone, so a callback that goes through it gets the first language read in the request. Beta-Calco's observer builds this line from its products-page
filter sheet plus the measurable facts of its catalogue digest; see
`docs/features/ai-product-knowledge.md` in that project.

A `fetch` source carrying a `summary` is the intended combination: one cheap line per product for
narrowing, the full document for the two or three that get shortlisted. Declaring **only** a
`summary` is fine too — a source that exists purely to improve the index.

If no source offers a summary, the index falls back to the product's own short description. That
works, but it is copy written to sell a product to someone already looking at it, not to distinguish
it from its siblings — which is why declaring one is worth it.

## 4c. Catalog-wide sources (`onConfigboxGetCatalogInformationSources`)

Some knowledge is not *about* a product — it is about how the range fits together: a selection
guide, a comparison table, the facet vocabulary your filters use, what distinguishes two families.
There is nowhere to hang that off a single product, and the product finder needs exactly this kind
of thing to narrow a catalog at all.

```php
function onConfigboxGetCatalogInformationSources() {

    return array(
        array(
            'id'          => 'selection_guide',
            'title'       => 'How to choose within our range',
            'description' => 'Which family suits which application, and the trade-offs between '
                             .'them. Use as soon as the visitor describes a need rather than '
                             .'naming a product.',
            'mode'        => 'fetch',
            'query'       => 'The application or constraint to look up.',
            'callback'    => array('MyGuide', 'read'),       // callback($query, $context)
        ),
    );

}
```

Same declaration shape, same two modes, same reasoning for each. Two differences:

- a `fetch` callback takes **`($query, $context)`** — no product id, because there is no product;
- these reach the **product finder only**, through its `get_catalog_information` tool. `inline` ones
  ride in a cached block of their own.

Ids live in their own namespace, so a catalog source may reuse an id a product source already uses.

## 4d. Narrowing the catalog (`onConfigboxFilterCatalogIndexProductIds`)

If your store decides **who may be offered what** — customer groups, regions, contracts — you must
say so here, or the finder will propose and link to products the visitor cannot open:

```php
function onConfigboxFilterCatalogIndexProductIds($productIds) {

    // Return the subset you allow, or NULL for "no opinion".
    return MyAccess::allowedProductIds($productIds);

}
```

It **intersects**: every observer with an opinion must allow a product for it to survive, so a
single observer can only ever remove. A throwing observer withholds the whole catalog. The check
also serves as the access check for every tool on that surface — each validates its product id
against the index, so an excluded product is reported as not existing rather than described.

Read it from your **authoritative** source (the access table), not from a nightly export: a digest
can be absent or a day stale, and access control must not be either.

## 5. Writing the description (the part people get wrong)

The `description` is **the only thing the model reads when deciding whether your source answers the
question in front of it.** Not the title, not the id, not your code. If it is vague, a perfectly good
source is never opened.

Write it for the model, in the words **a customer** would use:

> ❌ `'description' => 'Photometric data from the PLM export.'`
>
> ✅ `'description' => 'Measured lumen output, efficacy, beam angle, distribution, colour temperature
> and CRI per lamp option. Use for any question about brightness, glare, spacing or coverage, or
> whether a fixture suits a given room or ceiling height.'`

The second one wins for a reason that has nothing to do with length: it contains **the words a visitor
actually types**. "Is this bright enough for a 4-metre ceiling?" matches *brightness*, *ceiling
height*, *coverage*. It never matches *PLM export*.

Three more habits worth copying:

- **Say when NOT to use general knowledge.** "…and prefer it over general knowledge about
  architectural lighting, which will not match this product" measurably reduces invented answers.
- **Say what shape the answer comes in**, if it is unusual. A source that returns a table of contents
  first (§6) must say so, or the model reads the first answer as a failure and gives up.
- **Do not describe your plumbing.** Which database it came from is not a reason to open it.

## 6. The pattern for a large source: answer with a table of contents

A source that returns 80 KB to answer "how bright is it?" has spent most of a context window on
material nobody asked for. The fix is **progressive disclosure**: an un-narrowed call returns a map of
what is inside, and the model calls again naming the part it wants.

```php
static function describe($productId, $query, array $context = array()) {

    $sections = MyManual::getSections($productId);   // ['Mounting' => '...', 'Wiring' => '...']

    if (!count($sections)) {
        return '';                                   // the core turns this into "nothing for this product"
    }

    // No query: hand back the map, not the territory.
    if (trim($query) === '') {

        $lines = array('Sections of the installation manual. Ask for one by name as `query`.', '');

        foreach ($sections as $heading => $text) {
            $lines[] = '- '.$heading.' ('.round(strlen($text) / 1024, 1).' KB)';
        }

        return implode("\n", $lines);

    }

    // A named section, matched loosely - a model that shortens "Mounting details" to "mounting"
    // is being reasonable.
    foreach ($sections as $heading => $text) {
        if (stripos($heading, trim($query)) !== false) {
            return '## '.$heading."\n\n".$text;
        }
    }

    // Otherwise search, and return WHOLE sections: a figure without its table header is a
    // number with no units.
    $hits = array();

    foreach ($sections as $heading => $text) {
        if (stripos($text, $query) !== false) {
            $hits[] = '## '.$heading."\n\n".$text;
        }
    }

    if (!count($hits)) {
        return 'The manual does not mention "'.$query.'". Its sections are: '
            .implode(', ', array_keys($sections)).'. Say the documentation does not cover it rather '
            .'than answering from general knowledge.';
    }

    return implode("\n\n", $hits);

}
```

Note what the two "nothing found" paths do: they **name what is available** and **tell the model not to
improvise**. A dead end that lists the alternatives gets a useful second attempt; a bare "not found"
gets a guess.

## 7. What the assistant actually sees

**Inline** sources arrive in the product block as `additionalInformation`, each with its title,
description and content.

**Fetch** sources are announced in the same block as `fetchableInformation` — ids, titles, descriptions
and query hints — with a note that they are *not* included and must be fetched. The advisor is then
handed one tool:

```json
{
  "name": "get_product_information",
  "description": "Read one of this product's additional information sources … Sources for this product:\n- `photometrics` (Photometric data): Measured lumen output … Pass `query` to narrow it: …",
  "input_schema": {
    "type": "object",
    "properties": {
      "source": {"type": "string", "enum": ["photometrics"]},
      "query":  {"type": "string"}
    },
    "required": ["source"]
  }
}
```

**One tool with a `source` enum, not one tool per source.** The tool list is part of the cached prompt
prefix, so it wants to be stable and small; a store with a dozen manuals would otherwise get a dozen
tools, and each of them would still need the same description to be useful. Your per-source title and
description travel in the tool's description and in the product block instead.

The tool is **only offered when at least one fetch source exists**. A prompt that advertises a tool the
model is not holding produces an assistant that promises to look something up and then cannot.

Over MCP there is no cached prefix and therefore no reason to distinguish the modes: an agent can read
inline sources too, and `mode` is not exposed to it at all.

## 8. Reading a source yourself

`ConfigboxChatAdvisorHelper::readProductInformation($id, $query, $productId, $context)` is public and
mode-agnostic — the same reader both surfaces use. It never throws:

| Situation | What comes back |
|---|---|
| Unknown id | `error`, plus `available` listing the real ids |
| Callback threw | `error` telling the caller to say so rather than answer from memory (and an `error` log entry) |
| Empty return | `content: ''` with a note not to guess |
| Over the cap | content truncated, `truncated: true`, and a note to narrow and retry |

`getProductInformationSources($productId)` returns the validated registry, keyed by id — useful in a
test or a CLI check.

## 9. Scoping and safety

**A source runs inside the visitor's request, and nothing filters what you return.** Two consequences:

- **Respect customer-group visibility yourself.** If what you serve varies by group — prices, offered
  products, contract documents — scope it the way the rest of the site does. An assistant is not a
  reason to show someone a product or a price their group is not offered, and `$context['surface']`
  tells you nothing about entitlement.
- **Do not put internal data in a source.** Cost prices, margins, supplier names, other customers'
  anything. Assume everything you return may be quoted verbatim to the visitor, because that is the
  point of it.

A validation failure is **skipped with a warning**, never fatal: a source is extra knowledge, and
failing to add it must not cost a visitor their conversation. That cuts both ways — if a source never
seems to be offered, nothing will have broken; look in `logs/configbox/configbox_errors.log` for the
line naming it.

## 10. Checking it works

1. **Is it registered and valid?** From a CLI bootstrap or a scratch task:
   `print_r(ConfigboxChatAdvisorHelper::getProductInformationSources(639));` — an id missing here was
   rejected, and the log says why.
2. **Does the advisor hold the tool?** `ConfigboxChatAdvisorHelper::getToolDefinitions('configurator', 0, 639)`
   — look for `get_product_information` and check the enum. This needs no API key, so it answers on a
   store with no advisor configured.
3. **Does it read?** `ConfigboxChatAdvisorHelper::readProductInformation('photometrics', '', 639)`.
4. **Over MCP**, call `cbx_shop_list_product_information` with the product id, then
   `cbx_shop_get_product_information`.
5. **Then ask it a question in the panel** that only your source can answer, and check the journal
   recorded the tool call. Steps 1–4 prove the wiring; only this proves the description works, which is
   the part that actually decides whether the source gets used.

## 11. Deployment checklist

- [ ] Observer registered (connector record, or a self-registering system override)
- [ ] Every source has a `description` written for the model, in customer vocabulary
- [ ] Each one's mode chosen on *what fraction of conversations need it*, not on importance
- [ ] Anything over ~20 KB is `fetch`, and returns a table of contents when un-narrowed
- [ ] `query` described wherever the callback uses one
- [ ] Group-scoped content filtered by the source itself
- [ ] No internal-only data in anything returned
- [ ] `logs/configbox/configbox_errors.log` clean of "was skipped" lines for your ids
- [ ] Asked a real question in the panel and watched it fetch

## 12. Gotchas

- **An id can be claimed once.** Two observers declaring `photometrics` → the first wins and the second
  is logged. The id is how a model names a source; it has to mean one thing.
- **Sources are collected once per product per request** and memoised. Do not expect your observer to
  run per message.
- **An inline source is in every message of every conversation.** It is the one place where "while I'm
  here, I'll add a bit more" has a recurring bill attached.
- **Returning an array is fine** — it is JSON-encoded. Prose usually reads better for a model than a
  deeply nested object, but a table of figures is a table of figures.
- **`''` is a valid answer** and becomes "this source has nothing for this product". Prefer it over
  inventing a placeholder, which the model will faithfully relay.

## See also

- [Events & observers](com_configbox_events_and_observers.md) — the mechanism, and registration
- [The AI assistant](../features/latest/ai-assistant.md) — what the advisor is and how it acts
- [The agentic storefront](../features/latest/agentic-storefront.md) — the MCP surface
- [Storefront MCP, technical](../technical/com_configbox_storefront_mcp.md) — the tool roster
- [Making question types legible to AI](com_configbox_question_types_and_ai.md) — the same concern, one
  layer down: a custom question type that describes itself
