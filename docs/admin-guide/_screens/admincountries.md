---
title: Countries
article: commerce/set-up-taxes.md
---

The countries you sell to, and everything place-dependent about them. The list is in
**Settings**, section **Countries and regions**, above the states, counties and cities.

- **Active** — whether the country can be chosen at checkout.
- **Tax Override** — this country's full rate for any tax class; leave empty to use the class's
  default. The most specific place wins: a city rate replaces the county, state and country rate for addresses in that city; it is not added. For US sales tax, enter the combined rate (state + county + city) on the most specific place.
- **VAT free** / **In EU VAT Area** — for a store whose company country is outside the EU: no VAT
  for this country, and no VAT for a customer with a VAT ID there. A store in the EU ignores them and
  follows the EU rules - see [Set up taxes](../commerce/set-up-taxes.md#who-pays-vat).
- **Zones** — which shipping zones the country belongs to.
- **Time zone** — for customers whose address is in this country and who chose none themselves;
  *Automatic* takes the country's only time zone. See [Set the time zones](../settings/set-the-time-zones.md).
