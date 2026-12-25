# Language tooling — how a text becomes an ini key, and the language audit

> **Scope:** how `KText` spells a text as a key in a language file (`KText::getIniKey()`), and
> `build/language-audit.py`, the script that finds what a language lacks and adds translations ·
> **Audience:** anyone adding texts to the code, maintaining a language, or shipping a new one

For overriding texts on one site see
[language overrides](../customization/com_configbox_language_overrides.md); this page is about the
component's own language files, `language/<tag>/backend.ini` and `language/<tag>/frontend.ini`.

## 1. How a text is looked up

Code asks for a text in one of three ways:

```php
KText::_('Some text')                      // the English text is the key
KText::sprintf('Some %s text', $value)     // the same, with sprintf placeholders
KText::_('A_KEY', 'English fallback')      // a KEY-style name with its English beside it
```

English is the key itself, the fallback, or - for KEY-style names - an entry in
`language/en-GB/*.ini`. Every other language needs an entry in its `backend.ini` or `frontend.ini`.
`backend.ini` is loaded on admin pages only, `frontend.ini` everywhere.

**A new text goes into every language pack** - all 19 besides English: de-DE, fr-FR, fr-CA, nb-NO,
sv-SE, da-DK, fi-FI, nl-NL, es-ES, pt-PT, pt-BR, it-IT, pl-PL, cs-CZ, sk-SK, hu-HU, ro-RO, ru-RU,
tr-TR. Run the audit for each before committing. For contributors working in the component's source
repository: each language's glossary (`docs/internal/translations/<tag>-glossary.md`) gives its
terms, and `docs/internal/translations/README.md` describes the packs, how they were made and the
native-review checklist. Those internal guides are not part of the published documentation.

**A missing entry does not fail.** The reader simply sees English, so gaps go unnoticed - which is
what the audit (§3) is for.

## 2. The ini key of a text — `KText::getIniKey()`

The entry's key is the text, **uppercased**, with everything an ini file cannot hold in a key
spelled out. This matters more than it looks: PHP's ini parser gives up on the **whole file** at a
key holding one of these characters, and every text of that language then shows in English, with
only a log line to say why.

`KText::getIniKey()` (`external/kenedo/classes/KText.php`) applies this table before the lookup,
so a text in the code may contain any of these characters:

| In the text | In the key |
|---|---|
| `(` | `__POPEN__` |
| `)` | `__PCLOSE__` |
| `"` | `__QUOT__` |
| `=` | `__EQ__` |
| `$` | `__DLR__` |
| `;` | `__SEMI__` |
| `{` | `__COPEN__` |
| `}` | `__CCLOSE__` |
| `\|` | `__PIPE__` |
| `&` | `__AMP__` |
| `~` | `__TILDE__` |
| `!` | `__EXCL__` |
| `[` | `__BOPEN__` |
| `]` | `__BCLOSE__` |
| `^` | `__CARET__` |
| line break | `__NL__` (a carriage return is dropped) |

**Reserved words.** The ini parser reads `yes`, `no`, `true`, `false`, `on`, `off`, `null` and
`none` as values, not as keys. A text that is exactly one of them (in any case, surrounding spaces
ignored) is looked up as `__WORD__<WORD>`:

| In the code | Entry in the language file |
|---|---|
| `KText::_('"%s" is not a number.')` | `__QUOT__%S__QUOT__ IS NOT A NUMBER.="…"` |
| `KText::_('Price (net)')` | `PRICE __POPEN__NET__PCLOSE__="…"` |
| `KText::_('Yes')` | `__WORD__YES="…"` |
| `KText::_('None')` | `__WORD__NONE="…"` |

Two things the table does not do for you:

- **A key must not start or end with a space.** The ini parser trims keys, so such an entry is
  never found. Put the space in the code around the call, not in the text.
- **The value has rules of its own.** A double quote ends the value and `${` starts a substitution.
  The audit's `--merge` writes a typographic quote (`”`) for `"` and `$ {` for `${`; do the same
  when adding an entry by hand.

`build/language-audit.py` carries the same table (`INI_KEY_REPLACEMENTS`). The two are kept in step
by hand: a change to one is a change to both.

## 3. `build/language-audit.py`

Audits the language files against the texts the code asks for. It needs Python 3 and nothing else,
and is run from the component root.

```
build/language-audit.py                  # report for de-DE
build/language-audit.py --lang fr-FR     # report for another language
build/language-audit.py --problems       # only the keys an ini file cannot hold
build/language-audit.py --json out.json  # every text the code asks for, with its English and
                                         # its translation, as JSON
```

### What it reads

It walks every `.php` file of the component (skipping `.git`, `docs`, `data`, `generated`,
`node_modules`, `tests` and `encoded`) for `KText::_()` and `KText::sprintf()` calls with a literal
first argument - one literal or several joined with `.` - and for `array('SOME_KEY', 'Fallback')`
pairs, which is how menu definitions and similar pass a text to be translated later.

Not seen, by design:

- a key built at run time. A literal that ends in `_` is taken as the stem of such keys
  (`KText::_('RAL_' . $code)`) and left out;
- a call with an empty fallback (`KText::_('KEY', '')`), which says the text is meant to be empty
  unless a language sets it;
- anything in the customization directory (`data/`).

### What it reports

| Section | Means |
|---|---|
| **MISSING** | keys the code asks for that the language has in neither file, each with the first file asking for it |
| **MISPLACED** | texts a storefront page asks for that only `backend.ini` holds. `backend.ini` loads in the back office alone, `frontend.ini` in both places, so the page shows English although the translation is there. Move the line to `frontend.ini`; never keep it in both files. Storefront pages are the views without `$usesAdminFrame = true` (and not `admin*`, and not one of the back office views in `ADMIN_ONLY` of `build/language-audit.py`: companies, quotes, sales orders, parties, addresses, sales partners and others) and the controllers of the same name - a text a page gets from a helper is **not** seen. |
| **DATA** | values that state a number their English does not have (digits, thousands marks normalized; the English may state it as digits or as a word from zero to twelve; placeholders do not count). A language file holds translations, never data: a period, date, amount or rate comes in through a placeholder from the settings or the country rules. A localized example or locale value that needs its own number goes into `NUMBERS_ALLOWED` in the script with the reason. Keys no code asks for are not checked. See the translations guide, *Language files hold translations, not data*. |
| **PROBLEM keys** | keys that still cannot be an ini key after the table of §2 is applied: one that starts or ends with a space, or one holding a character the table lacks. Empty unless such a character turns up. |
| **UNUSED** | entries of the language no code asks for. Informational - run-time keys are not seen, so an entry here is not necessarily dead. Only the count is printed. |

`--show N` sets how many of each are listed (default 40).

**Exit code 1** when anything is missing, misplaced, problematic or states data, `0` otherwise - so a build can gate on it.

### Translating a language

Three steps: write what the language lacks as JSON, have it translated, merge the result.

```
build/language-audit.py --lang fr-FR --worklist /tmp/work
# translate each /tmp/work/fr-FR-NN.json into /tmp/work/fr-FR-NN.out.json
build/language-audit.py --lang fr-FR --merge /tmp/work
```

**`--worklist DIR`** writes `<lang>-01.json`, `<lang>-02.json`, … (`--chunk`, default 400 items
each). An item is:

```json
{ "k": "THE INI KEY", "en": "The English text", "file": "backend", "de": "Der deutsche Text" }
```

`file` says which ini file the entry belongs in: `backend` only when every file asking for the text
is an admin one, else `frontend`. `de` is the German entry where there is one (not for `de-DE`
itself) - a second reference for the translator. The worklist also includes entries other languages
hold for keys built at run time, which the code scan cannot see: everything in the German files and
in `language/en-GB`.

**The translation** is a file `<lang>-NN.out.json` beside each chunk, a plain object of key to
text: `{ "THE INI KEY": "Le texte français" }`.

**`--merge DIR`** adds those texts to `language/<lang>/backend.ini` and `frontend.ini`, each under
the file its worklist item named, as a block at the end headed by a comment (`--stamp`, default
"Added by build/language-audit.py --merge"). It is safe to run again:

- an entry the language already has is **never changed**;
- a translation whose `sprintf` placeholders (`%s`, `%d`, `%1$s` …) differ from the English in
  number or kind is **left out** and listed - a wrong placeholder is a broken sentence, or a PHP
  warning, at run time;
- an empty translation is skipped;
- it ends by saying how many items of the worklist are still untranslated.

### After editing a language file by hand

Run the audit for that language. Then check that the file still parses - one bad key loses the
whole language:

```
php -r 'var_dump(count(parse_ini_file("language/de-DE/backend.ini")));'
```

`false` instead of a count means the file does not parse; PHP names the line.

## 4. Where the pieces live

| What | Where |
|---|---|
| Lookup, the key table, the reserved words | `external/kenedo/classes/KText.php` (`_()`, `sprintf()`, `getIniKey()`, `$iniKeyReplacements`, `$iniReservedWords`) |
| The audit | `build/language-audit.py` |
| The language files | `language/<tag>/backend.ini`, `language/<tag>/frontend.ini` |
| Per-site overrides | [language overrides](../customization/com_configbox_language_overrides.md) |
