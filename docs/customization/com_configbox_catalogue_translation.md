# Customization — Translating the catalogue (own fields, places, words)

> **Scope:** what is translated when a store adds a language with AI, and how a store's own fields,
> storage and rules take part · **Platform:** all, tested on Joomla; see
> [Platform by platform](#platform-by-platform) · **Since:** CBX 4.2 (migration 3.8.840)

CBX translates every translatable text of the store into a language you add. Either the store's own AI
model does the work, or an AI agent you already pay for (a Claude subscription, for example) does it over
MCP. Both use the same queue, so everything on this page holds for both.

A text somebody wrote by hand is never replaced. A translation made by AI is made again when its source
text changes, unless somebody corrected it in the meantime.

### Platform by platform

Adding a language, having it translated and checking the texts does not need the language in the website. Showing it to
customers does.

| | Joomla | WordPress | Magento 2 |
|---|---|---|---|
| **Translating and checking the texts** | works, tested | the same screens and code; not tested yet | the same screens and code; not tested yet |
| **Where the website's languages come from** | the languages installed in Joomla | CBX Languages or WPML. Without one of them the website has one language, and no other can be switched on | the languages of the store views |
| **Showing the language to customers** | **Switch the language on**; tested | add it in the language plugin, then **Switch the language on**, or **Settings → Store basics → Languages**. With CBX Languages visitors see it once **Visible** is ticked, too; not tested yet | **Switch the language on**, or **Settings → Store basics → Languages**; not tested yet |
| **Web addresses from the translated titles** | made | made; not tested yet | not made, Magento has its own |

The languages customers can choose are the rows of `#__cbx_active_languages`. A language plugin on WordPress only makes a
language available (filter `configbox_site_languages`); it is switched on in CBX, as on the other platforms.
`onConfigboxLanguageSwitched` fires for the Languages screen, not for the settings. Code of your own that writes the table
calls `KenedoLanguageHelper::forgetActiveLanguages()` afterwards if it goes on working in the same request.

## 1. Your own fields take part by themselves

A field is found when its property is, or extends, the translatable one. It makes no difference how it got
into the store:

- a field you added to one of CBX's models with `model_property_customization/<model>.php`
- a field of a model of your own in `models/`
- a property type of your own in `properties/` that extends `KenedoPropertyTranslatable`

Nothing has to be registered. Fields of CBX's own records are counted with that record ("Answers"); fields
of your own models are counted under "Your own extensions".

Two optional keys of the property definition say more:

```php
'care_text' => array(
	'name'             => 'care_text',
	'label'            => 'Care instructions',
	'type'             => 'translatable',
	'langType'         => 9801,
	'positionForm'     => 9100,
	'translationHint'  => 'printed on the label, 60 characters at most',
	'translationGroup' => 'answers',
),
```

| Key | What it does |
|---|---|
| `translationHint` | Is told to the translator with every text of the field. |
| `translationGroup` | The kind of text it is counted and ticked with: `products`, `questions`, `answers`, `lists`, `emails`, `checkout`, `own`, `legal`. `none` keeps the field out, for example an internal code. |

**One `langType` for one field.** Texts are stored by `langType` and record id. Two fields with the same
number share their texts, and such a number is translated once.

## 2. Events

| Event | Arguments | Use it to |
|---|---|---|
| `onConfigboxGetTranslatableFields` | `array &$fields` (`langType` => `TranslatableField`) | add a field whose texts are in `cbx_strings` but which has no property, or take one out |
| `onConfigboxGetTranslationContext` | `array &$lines`, `TranslationPlan $plan` | tell the translator more about the store, a line each: its trade, a style guide |
| `onConfigboxBeforeTranslationStored` | `string &$translation`, `TranslatableField $field`, `int $recordId`, `string $languageTag` | change a translation before it is stored |
| `onConfigboxLanguageSwitched` | `string $languageTag`, `bool $isLive` | react when customers can, or can no longer, choose a language |
| `onConfigboxTranslationReviewed` | `string $what` (`approved`, `written`, `sentBack`, `kept`, `translated`), `list<string> $ids` (`langType:recordId`), `string $languageTag` | react when a person checked texts, say to tell a colleague |
| `onConfigboxLanguagesTabs` | `array &$titles` (screen or address => title) | add a tab to the Languages screen: with an address as the key it leads to a page of your own |

```php
class ObserverTranslations {

	public function onConfigboxBeforeTranslationStored(&$translation, $field, $recordId, $languageTag) {
		if ($languageTag === 'de-CH') {
			$translation = str_replace('ß', 'ss', $translation);
		}
	}

}
```

## 3. Replacing a part

The services are in `src/Catalog/Translation/`. A class at the same path under `CbxCustom\` replaces one
(see [service classes](com_configbox_service_classes.md)):

| Class | Decides |
|---|---|
| `TranslatableFields` | which fields there are |
| `TranslationGroups` | the kinds of texts, and which are ticked at first |
| `TextPlaces` | how a translator is told where a text stands |
| `TextSurroundings` | the other answers and the product description that go with a text |
| `StoreContext` | what the translator is told about the store as a whole |
| `TranslationModel` | the model CBX translates with |
| `FixedWords` | the terms with a fixed translation |
| `WebAddresses` | how a web address is made from a translated title. `complete()` gives every record one in all active languages, from the default title where there is no translation; it runs when a language is switched on, on the Languages screen, in the settings, in the setup assistant and, on WordPress, when the pages are renewed. Code of your own that writes `#__cbx_active_languages` calls it: `Cbx::get(WebAddresses::class)->complete()`. An address that is only the default title's word follows a translation written by the AI, an agent or the review screen; the former one is kept in `#__cbx_oldlabels` and redirects for the setting "Old Alias Lifetime" (not on WordPress) |
| `Agent\AgentWork` | the rules and the portions an agent gets |
| `Review\ReviewList` | which texts belong to a page of the shop, and their order |
| `Review\TextReview` | what approving, writing, sending back and translating again do |
| `Preview\PreviewPlaces` | the products the preview goes through, and their addresses |
| `Preview\PreviewSession` | who may open the preview, and for how long |
| `SampleTexts` | the texts of "Try it with a few texts" |
| `BackgroundTranslation` | what the scheduled job does: it goes on with what somebody started. It does nothing without the AI add-on |
| `Form\FormTranslator` | the button **Translate** on a form: where it is offered, and the translation of one text |
| `ProviderFailure` | which failures of the AI provider pass by themselves (the translation waits and goes on) and which pause it, and what the administrator reads |

### The button Translate on a form

It is part of the field `translatable`, so your own translatable fields have it too. `translationGroup` `none` keeps it away.
It is there only with the add-on `ai` and a usable model (`FormTranslator::isOn()`).

| To change | Do |
|---|---|
| One part of the field | Copy `external/kenedo/properties/tmpl/translatable_fold.php` (the button for more languages), `translatable_translate.php` (button and messages) or `translatable_billed.php` (the line with the model) to `properties/tmpl/` in the customization folder. `$values` holds what the part shows |
| How many languages show before the fold | A property type of your own with another `LANGUAGES_SHOWN` |
| Which languages are required | A property type of your own that overrides `getRequiredLanguages()` |
| A translation before it goes into the form | The event `onConfigboxFormTextTranslated` with `&$translation, $field, $recordId, $languageTag` |
| Something in the browser after it | The event `cbxFieldTranslated` on `.cb-translatable`; `detail.languages`, `detail.error` |

Hooks: `.cb-translatable` (`is-open`), `.cb-translation[data-language]` (`is-default`, `is-required`, `is-folded`, `is-new`),
`.cb-translations-fold`, `.cb-lang-switcher[data-target]`, `.cb-translate-field`, `.cb-translate-field-undo`,
`.cb-translate-field-error`. The request is the task `translate` of `adminformtranslations`; it saves nothing.

### The screens

| View | Parts in `views/<view>/tmpl/`, each can be overridden alone | Style, script |
|---|---|---|
| `adminlanguages` | `list`, `add` (`kinds`), `progress` and `agent` (`progressstatus`), `review` (`reviewtext`), `switchon`, `words`, `tabs`, `billed` | `languages.css`, `configbox/languages` |
| `admintranslationtexts` | `bar`, `panel`, and `editor`, which both screens use | `translation-preview.css`, `configbox/translationTexts` |
| `translationpreview` | `default`: the place on the shop's page | `configbox/translationPreview` |

`billed` says which model CBX uses, that it is billed by tokens, and where to change it. Keep that information when you
override a part that starts a translation.

A button that sends one of the screens' forms comes `disabled` with `data-languages-once-ready`; the script switches it
on. Keep both in an overridden `add` or `words`: a click before the script is there would send the plain form, and what
was entered would be gone.

**Styles.** Every class of the Languages screens begins with `cb-languages-` (inside `.cb-languages`), every class of the
preview and of a text's editor with `cb-translation-`. The preview's bar and the marks on the page have fixed colours of
their own, so that they stand out from any shop.

**The preview needs nothing from your templates.** It finds a text by what the page says, within the element of its record
(`#question-12`, `#answer-34`, `#cb-product-5`) where there is one. A text it does not find on the page is in the panel's list.

In the browser, `cbTranslationPreviewReady` is fired on `document` when the preview is ready, and `cbTranslationChanged`
(`detail.text`, `detail.what`) bubbles from a text's editor after each step.

## 4. What the translator is told

A short text alone is often ambiguous: "Jaw width" of a bench vice, "No grinder" of an espresso machine. So the store's
own AI and an agent both get, with the texts:

| What | Where it comes from |
|---|---|
| Where the text stands | its field with `translationHint`, the question, page and product, with their translations once they have one |
| The other answers of the question | the catalogue, with their translations once they have one |
| What the product is | the beginning of its description |
| The same text in other languages | for short texts, up to two languages |
| What the store sells | names of product lists and products |
| How the store writes | up to ten texts your people wrote or corrected in that language |
| About the store, form of address, fixed terms | what you enter when you add the language |

## 5. The model

**Settings → AI assistants → Translations** names the provider and model CBX translates with. Empty is the recommended
one. An agent that translates over MCP uses its own model. The setting is the column `ai_translation_model` of
`#__cbx_config_ai`; code asks `TranslationModel::getChoice()`, which knows the recommended one too.

When the provider does not answer, `ProviderFailure` decides by the
[kind of the failure](../technical/com_configbox_ai_providers.md#when-a-request-fails) whether the translation waits or
is paused.

## 6. Where it is kept

The translations are in `#__cbx_strings` like every other text; those of a language that is not switched on are not
shown. Migration 3.8.840 adds what CBX has to know about them:

| Table or column | Holds |
|---|---|
| `#__cbx_translation_language` | one row per language: translated from which one, which kinds of texts, form of address, what the store says about itself, who translates (`cbx` or `agent`), `status` (`ready`, `running`, `paused`) with the reason in `message` |
| `#__cbx_translation_text` | one row per text (`type`, `key`, `language_tag`): hashes of the source, of the translation and of the approved translation, notes, refusals, a wish of the person who sent it back, and who is working on it |
| `#__cbx_translation_word` | the store's words: names that stay, and terms with their fixed translations as JSON |
| `#__cbx_config_ai`.`ai_translation_model` | the model, see section 5 |
| `#__cbx_builder_link`.`language_tag` | the language a one-time link opens the shop's preview in; empty for the links of the storefront builder |

**A text without a row in `#__cbx_translation_text`, or with another hash than the one there, was written by a person**
and is never overwritten. So a translation you import straight into `#__cbx_strings` is safe from the AI.

## 7. What stays as it is

- HTML: only the words are given out. Tags, attributes, scripts and styles are put back from the source.
- Placeholders such as `{order_id}`: a translation that lost one is refused.
- Texts without words (`120 × 80`) and links are copied.
- Pictures are not translated.
- The website around the shop (menu, header, articles) is the website's own.

## See also

- [Custom properties](com_configbox_custom_properties.md)
- [Events and observers](com_configbox_events_and_observers.md)
- [The MCP server, section 3k](../technical/com_configbox_mcp_server.md#3k-translating-the-catalogue): how an agent does the work
