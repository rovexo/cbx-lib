---
title: Part sources
article: materials/keep-the-parts-catalogue-in-sync.md
---

Where parts come from. One entry per feed: a CSV file, an ERP's REST API, or a pushed feed the ERP
sends in through the API.

- **Adapter** — CSV file, REST API, or pushed in through the API. Each adapter brings its own settings below.
- **Import every part now** / **Import what changed** / **Test the connection** — run against this source; the verdict and the count land in the message area.
- **Import runs** — every run with what it found: seen, created, updated, adopted, obsoleted.

Only a complete full import may mark parts obsolete; an import of what changed never does.
