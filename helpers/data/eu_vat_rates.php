<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The VAT rates of the EU member states shipped with ConfigBox (ConfigboxEuVatRates::seed(), migration 3.8.405).
 *
 * SOURCE: the European Commission's Taxes in Europe Database (TEDB), VAT Retrieval Service
 * https://ec.europa.eu/taxation_customs/tedb/ws/ - queried on 2026-12-21 for every member state at the dates
 * 2024-01-01 ... 2027-07-01 (its newest entries: 2026-07-01, Greece and Portugal 2026-01-01). The Commission's own
 * "VAT rates applied in the Member States" table (vat_rates_en.pdf) is no longer published; its edition of
 * 1 January 2020 was used only for the parking-rate labels of Austria and Ireland. Checked against national sources
 * where they changed: Austria 4.9 % (BMF, Parlament PK 448, 2026-05-21), Ireland (Revenue, 2026-07-01).
 *
 * Categories: standard; reduced = the higher reduced rate (5 % or more); reduced_low = the lower one where a state has
 * two; super_reduced = below 5 %; zero = a 0 % rate with the right to deduct exists for some goods; parking.
 * valid_from 2020-01-01 stands for "in force before 2024" (TEDB shows the same rate from 2024-01-01 on).
 *
 * UNCERTAIN (research notes kept here, not in the rows - the note is shown to the store): the parking rates of AT, IE, GR, MT and CY; the zero rates are only
 * listed where TEDB or the tax authority confirms a 0 % rate with deduction - FI, HU, RO and SE are left out (they
 * get their standard rate for the category zero; enter a country rate if a product of yours is zero-rated there).
 * Parking rates, medium confidence: AT and IE take the parking label of the EC table of 2020, CY the first labelled
 * parking rate in TEDB (data of 1 July 2026), GR and MT the TEDB entry.
 * Regional rates (Greek islands, Madeira, the Azores, Corsica, the French overseas departments, Jungholz and
 * Mittelberg) are not in the table. Category-specific changes inside a rate band (e.g. Latvia's 12 % on basic foods
 * until 2027-06-30, Sweden's 6 % on food until 2027-12-31) concern particular goods, not the rate of a category.
 * No standard-rate change was enacted for 2027 as of 2026-12-21.
 */
return array(
	'source' => 'EC TEDB VAT Retrieval Service, queried 2026-12-21',
	'rates' => array(
		array('country_code' => 'AT', 'category' => 'standard', 'rate' => 20, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'AT', 'category' => 'reduced', 'rate' => 13, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'AT', 'category' => 'reduced_low', 'rate' => 10, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'AT', 'category' => 'super_reduced', 'rate' => 4.9, 'valid_from' => '2026-07-01', 'note' => 'basic foods, from 1 July 2026'),
		array('country_code' => 'AT', 'category' => 'zero', 'rate' => 0, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'AT', 'category' => 'parking', 'rate' => 13, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'BE', 'category' => 'standard', 'rate' => 21, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'BE', 'category' => 'reduced', 'rate' => 12, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'BE', 'category' => 'reduced_low', 'rate' => 6, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'BE', 'category' => 'zero', 'rate' => 0, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'BE', 'category' => 'parking', 'rate' => 12, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'BG', 'category' => 'standard', 'rate' => 20, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'BG', 'category' => 'reduced', 'rate' => 9, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'CY', 'category' => 'standard', 'rate' => 19, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'CY', 'category' => 'reduced', 'rate' => 9, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'CY', 'category' => 'reduced_low', 'rate' => 5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'CY', 'category' => 'super_reduced', 'rate' => 3, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'CY', 'category' => 'parking', 'rate' => 9, 'valid_from' => '2026-07-01', 'note' => null),
		array('country_code' => 'CZ', 'category' => 'standard', 'rate' => 21, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'CZ', 'category' => 'reduced', 'rate' => 12, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'CZ', 'category' => 'zero', 'rate' => 0, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'DE', 'category' => 'standard', 'rate' => 19, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'DE', 'category' => 'reduced', 'rate' => 7, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'DE', 'category' => 'zero', 'rate' => 0, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'DK', 'category' => 'standard', 'rate' => 25, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'DK', 'category' => 'zero', 'rate' => 0, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'EE', 'category' => 'standard', 'rate' => 22, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'EE', 'category' => 'standard', 'rate' => 24, 'valid_from' => '2025-07-01', 'note' => null),
		array('country_code' => 'EE', 'category' => 'reduced', 'rate' => 13, 'valid_from' => '2025-01-01', 'note' => null),
		array('country_code' => 'EE', 'category' => 'reduced_low', 'rate' => 9, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'ES', 'category' => 'standard', 'rate' => 21, 'valid_from' => '2020-01-01', 'note' => 'Canary Islands are outside EU VAT (IGIC)'),
		array('country_code' => 'ES', 'category' => 'reduced', 'rate' => 10, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'ES', 'category' => 'super_reduced', 'rate' => 4, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'FI', 'category' => 'standard', 'rate' => 24, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'FI', 'category' => 'standard', 'rate' => 25.5, 'valid_from' => '2024-09-01', 'note' => null),
		array('country_code' => 'FI', 'category' => 'reduced', 'rate' => 14, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'FI', 'category' => 'reduced', 'rate' => 13.5, 'valid_from' => '2026-01-01', 'note' => null),
		array('country_code' => 'FI', 'category' => 'reduced_low', 'rate' => 10, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'FR', 'category' => 'standard', 'rate' => 20, 'valid_from' => '2020-01-01', 'note' => 'Corsica and the overseas departments have rates of their own'),
		array('country_code' => 'FR', 'category' => 'reduced', 'rate' => 10, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'FR', 'category' => 'reduced_low', 'rate' => 5.5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'FR', 'category' => 'super_reduced', 'rate' => 2.1, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'GR', 'category' => 'standard', 'rate' => 24, 'valid_from' => '2020-01-01', 'note' => 'islands Leros, Lesvos, Kos, Samos, Chios: 17/9/4 - enter a rate of their own if needed'),
		array('country_code' => 'GR', 'category' => 'reduced', 'rate' => 13, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'GR', 'category' => 'reduced_low', 'rate' => 6, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'GR', 'category' => 'parking', 'rate' => 13, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'HR', 'category' => 'standard', 'rate' => 25, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'HR', 'category' => 'reduced', 'rate' => 13, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'HR', 'category' => 'reduced_low', 'rate' => 5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'HU', 'category' => 'standard', 'rate' => 27, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'HU', 'category' => 'reduced', 'rate' => 18, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'HU', 'category' => 'reduced_low', 'rate' => 5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'IE', 'category' => 'standard', 'rate' => 23, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'IE', 'category' => 'reduced', 'rate' => 13.5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'IE', 'category' => 'reduced_low', 'rate' => 9, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'IE', 'category' => 'super_reduced', 'rate' => 4.8, 'valid_from' => '2020-01-01', 'note' => 'livestock'),
		array('country_code' => 'IE', 'category' => 'zero', 'rate' => 0, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'IE', 'category' => 'parking', 'rate' => 13.5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'IT', 'category' => 'standard', 'rate' => 22, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'IT', 'category' => 'reduced', 'rate' => 10, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'IT', 'category' => 'reduced_low', 'rate' => 5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'IT', 'category' => 'super_reduced', 'rate' => 4, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'LT', 'category' => 'standard', 'rate' => 21, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'LT', 'category' => 'reduced', 'rate' => 12, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'LT', 'category' => 'reduced_low', 'rate' => 5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'LU', 'category' => 'standard', 'rate' => 17, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'LU', 'category' => 'reduced', 'rate' => 14, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'LU', 'category' => 'reduced_low', 'rate' => 8, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'LU', 'category' => 'super_reduced', 'rate' => 3, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'LU', 'category' => 'parking', 'rate' => 14, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'LV', 'category' => 'standard', 'rate' => 21, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'LV', 'category' => 'reduced', 'rate' => 12, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'LV', 'category' => 'reduced_low', 'rate' => 5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'MT', 'category' => 'standard', 'rate' => 18, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'MT', 'category' => 'reduced', 'rate' => 7, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'MT', 'category' => 'reduced_low', 'rate' => 5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'MT', 'category' => 'zero', 'rate' => 0, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'MT', 'category' => 'parking', 'rate' => 12, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'NL', 'category' => 'standard', 'rate' => 21, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'NL', 'category' => 'reduced', 'rate' => 9, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'NL', 'category' => 'zero', 'rate' => 0, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'PL', 'category' => 'standard', 'rate' => 23, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'PL', 'category' => 'reduced', 'rate' => 8, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'PL', 'category' => 'reduced_low', 'rate' => 5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'PT', 'category' => 'standard', 'rate' => 23, 'valid_from' => '2020-01-01', 'note' => 'Madeira 22 %, the Azores 16 % - enter a rate of their own if needed'),
		array('country_code' => 'PT', 'category' => 'reduced', 'rate' => 13, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'PT', 'category' => 'reduced_low', 'rate' => 6, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'PT', 'category' => 'parking', 'rate' => 13, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'RO', 'category' => 'standard', 'rate' => 19, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'RO', 'category' => 'standard', 'rate' => 21, 'valid_from' => '2025-08-01', 'note' => null),
		array('country_code' => 'RO', 'category' => 'reduced', 'rate' => 9, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'RO', 'category' => 'reduced', 'rate' => 11, 'valid_from' => '2025-08-01', 'note' => '5 % and 9 % merged into 11 %'),
		array('country_code' => 'RO', 'category' => 'reduced_low', 'rate' => 5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'RO', 'category' => 'reduced_low', 'rate' => 11, 'valid_from' => '2025-08-01', 'note' => '5 % and 9 % merged into 11 %'),
		array('country_code' => 'SE', 'category' => 'standard', 'rate' => 25, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'SE', 'category' => 'reduced', 'rate' => 12, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'SE', 'category' => 'reduced_low', 'rate' => 6, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'SI', 'category' => 'standard', 'rate' => 22, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'SI', 'category' => 'reduced', 'rate' => 9.5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'SI', 'category' => 'reduced_low', 'rate' => 5, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'SK', 'category' => 'standard', 'rate' => 20, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'SK', 'category' => 'standard', 'rate' => 23, 'valid_from' => '2025-01-01', 'note' => null),
		array('country_code' => 'SK', 'category' => 'reduced', 'rate' => 10, 'valid_from' => '2020-01-01', 'note' => null),
		array('country_code' => 'SK', 'category' => 'reduced', 'rate' => 19, 'valid_from' => '2025-01-01', 'note' => null),
		array('country_code' => 'SK', 'category' => 'reduced_low', 'rate' => 5, 'valid_from' => '2020-01-01', 'note' => null),
	),
);
