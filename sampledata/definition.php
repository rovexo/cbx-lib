<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The sample data of every CBX dev and demo site - ONE definition for Joomla, WordPress and Magento.
 * ==================================================================================================
 *
 * Read by ConfigboxSampleDataHelper (helpers/sampledata.php), which is what `configbox:sampledata:seed`
 * runs. This file is data only: what exists, under which name, with which settings. How a record is
 * written lives in the helper. The reference is docs/testing/sample-data.md.
 *
 * TWO LAYERS, never mixed:
 *
 *   demo   what a person clicking through a site should find: a catalogue that shows every feature,
 *          sales partners with territories, companies with people, two years of quotes and orders.
 *   suite  what the E2E suites rely on: small, stable, and marked. Every suite record starts with
 *          "E2E" (titles, company names, SKUs "E2E-…", document numbers "E2E-…") and its people live
 *          at @e2e-fixtures.example, so a fixture can never be taken for demo data or the reverse.
 *
 * Both layers have the same shape, so one section of the seeder serves both.
 *
 * NATURAL KEYS - what a record is found again by, which is what makes a second run change nothing:
 * customer groups by title, product lists by their English title, products by SKU, regional sales
 * managers by e-mail, companies by name, people by e-mail, documents by number, invitations by
 * e-mail, activity entries by request id. Keys used inside this file ('dach', 'alpenland', …) only
 * connect its own entries.
 *
 * TEXTS are written in en-GB and de-DE. On a site whose English is en-US (or whose German is de-AT)
 * the seeder writes them under that tag instead - see ConfigboxSampleDataHelper::resolveLanguages().
 *
 * DATES are days before the day the seeder runs ('daysAgo'), never calendar dates.
 *
 * PEOPLE ARE ACCOUNTS. Every person of the demo layer (a company's employee, a single customer, somebody
 * waiting for a sales partner account) is a real account of the host - a Joomla user, a WordPress user,
 * a Magento customer - registered through the platform's own seam, without a welcome mail and with a
 * password nobody knows (they sign in after "Forgot your password?", in Mailpit). The shared accounts of
 * docs/testing/accounts.md are the exception: the host has them already, the seeder only ties them to
 * their companies. Organisations (a partner's customers, the history's buyers) are no accounts.
 *
 * THE BRAND. The demo store of every platform is "Fjordholm" - one made-up brand, one logo, one set of
 * company details (store/fjordholm-*, drawn for the demo; the lettering is outlined from Mona Sans, SIL
 * Open Font License). Product pictures: images/, drawn for the demo, no licence questions.
 */

return array(

	// The languages the texts below exist in; the first is the fallback.
	'languages' => array('en-GB', 'de-DE'),

	// The VAT the documents carry, in percent - one rate for all of them.
	'taxRate' => 19,

	// =============================================================================================
	// DEMO
	// =============================================================================================

	'demo' => array(

		'domain' => 'demo-partners.example',

		// Commerce settings. `ifUnset` values are written only where the store has not chosen yet.
		'settings' => array(
			'mode'    => 'eval',
			'always'  => array('partner_territories_enabled' => '1'),
			// Written only while BOTH are still zero, so a store's own figures stay.
			'ifUnset' => array('partner_commission_percent' => '10', 'partner_overage_percent' => '50'),
		),

		// Customer groups - what a store calls its price lists: who sees prices, who may order, and
		// the quantity discounts. "Default Group" is the store's own and is not touched.
		'groups' => array(
			'trade' => array(
				'title'  => 'Trade',
				'fields' => array(
					'enable_checkout_order' => 1, 'enable_see_pricing' => 1, 'enable_save_order' => 1, 'enable_request_quotation' => 1, 'b2b_mode' => 1,
					'discount_start_1' => 1000, 'discount_factor_1' => 5, 'discount_type_1' => 'percentage',
					'discount_start_2' => 5000, 'discount_factor_2' => 8, 'discount_type_2' => 'percentage',
				),
			),
			'trade-quote-only' => array(
				'title'  => 'Trade, quote only',
				'fields' => array('enable_checkout_order' => 0, 'enable_see_pricing' => 1, 'enable_save_order' => 1, 'enable_request_quotation' => 1, 'b2b_mode' => 1),
			),
			'on-request' => array(
				'title'  => 'Prices on request',
				'fields' => array('enable_checkout_order' => 0, 'enable_see_pricing' => 0, 'enable_save_order' => 1, 'enable_request_quotation' => 1, 'b2b_mode' => 1),
			),
			'key-account' => array(
				'title'  => 'Key account',
				'fields' => array(
					'enable_checkout_order' => 1, 'enable_see_pricing' => 1, 'enable_save_order' => 1, 'enable_request_quotation' => 1, 'b2b_mode' => 1,
					'discount_start_1' => 0.01, 'discount_factor_1' => 10, 'discount_type_1' => 'percentage',
				),
			),
		),

		// The store's logo (Store information > Logo), a file under sampledata/: the Fjordholm wordmark for
		// light backgrounds - what mails and PDFs print. Installed when the store has none, or still has an
		// earlier version of the demo logo (the ConfigBox one included); a logo the store uploaded itself is
		// kept. sampledata/store also holds the SVG masters, the variant for dark headers and the square
		// mark for favicons (fjordholm-logo-on-dark.*, fjordholm-mark.*).
		'logo' => 'store/fjordholm-logo.png',

		// The store's company details (Store information): the letterhead and the footer of every mail
		// and PDF - the made-up brand "Fjordholm", in the shape a real Austrian company's details are, so
		// the documents look complete: the VAT ID and the IBAN carry
		// valid check digits and belong to nobody (documentation-style numbers; bank code 99999 is no
		// bank, the BIC is plainly a demo one, the domain is .example, the phone number is a 000 one).
		// `country` is the ISO code, matching the setup wizard's Austria - the store's tax country.
		//
		// Written per field where the field is empty. On a site that is MARKED as a dev or demo site
		// (CB_SAMPLE_DATA=1, or the platform's sampleDataIsDemoSite()) the fields named in `identity` are
		// written even where they hold something else - the demo store looks the same on every platform.
		// Never with only the force option, so a store that is not marked keeps its own details.
		'store' => array(
			'shopname'              => 'Fjordholm',
			'shopaddress1'          => 'Hafenstraße 12',
			'shopzipcode'           => '4020',
			'shopcity'              => 'Linz',
			'country'               => 'AT',
			'shopphonesales'        => '+43 732 000 000',
			'shopphonesupport'      => '+43 732 000 000',
			'shopemailsales'        => 'hello@fjordholm.example',
			'shopemailsupport'      => 'hello@fjordholm.example',
			'shopwebsite'           => 'https://www.fjordholm.example',
			'shopuid'               => 'ATU12345675',
			'shopowner'             => 'Eva Leitner',
			'shopbankname'          => 'Demo Bank Linz',
			'shopbankaccountholder' => 'Fjordholm GmbH',
			'shopiban'              => 'AT47 9999 9000 1234 5678',
			'shopbic'               => 'DEMOATL1XXX',
		),

		// The demo identity, overwritten on a marked dev or demo site (see above). The website is NOT in
		// it: where a console run has no host name, ConfigBox falls back to it for the links in mails and
		// for the identity the vendor relay sends - a dev site's own address belongs there.
		'identity' => array('shopname', 'shopaddress1', 'shopzipcode', 'shopcity', 'country', 'shopphonesales', 'shopphonesupport',
			'shopemailsales', 'shopemailsupport', 'shopuid', 'shopowner', 'shopbankname', 'shopbankaccountholder',
			'shopiban', 'shopbic'),

		// Store details an earlier demo wrote and the demo no longer has: the commercial register entry and
		// the legal venue (they made every footer longer and said nothing a demo needs). Cleared where the
		// field still holds exactly that demo value - a store that wrote its own keeps it. The venue
		// ("Linz" is a real place) only together with the demo's register entry, or in the demo store.
		'retired' => array(
			'shopcomreg'     => 'FN 123456d, Landesgericht Linz',
			'shoplegalvenue' => 'Linz',
		),

		// Currencies the documents are written in besides the base currency, made where the store has no
		// currency of that code (one the store has is left as it is, rate included). Rates are against
		// the base currency (EUR) and are demo figures. No CAD: the Canadian partner buys in USD.
		'currencies' => array(
			array('code' => 'CHF', 'symbol' => 'CHF', 'rate' => 0.94, 'title' => array('en-GB' => 'Swiss Franc', 'de-DE' => 'Schweizer Franken')),
			array('code' => 'USD', 'symbol' => '$', 'rate' => 1.08, 'title' => array('en-GB' => 'US Dollar', 'de-DE' => 'US-Dollar')),
			array('code' => 'GBP', 'symbol' => '£', 'rate' => 0.85, 'title' => array('en-GB' => 'Pound Sterling', 'de-DE' => 'Britisches Pfund')),
		),

		// Store settings (#__configbox_config) of the demo, written on every run like settings.always.
		// The configuration code on the documents is off by default; the demo shows it.
		'config' => array('show_configuration_code' => '1'),

		// Builders that run BEFORE the catalogue: the parts, kits and part source the materials list of
		// a packaged product points at. A package carries the list, but its parts and kits are found on
		// the importing site by part number and kit name - so they come first. (CBX-DEMO-0003 to -0005
		// make their own parts in their product builder.)
		'materials' => array('parts-catalogue'),

		// Product lists, found by their English title.
		'lists' => array(
			'products' => array('title' => array('en-GB' => 'Products', 'de-DE' => 'Produkte')),
			'lab'      => array('title' => array('en-GB' => 'AI Challenge Lab', 'de-DE' => 'KI-Testlabor')),
		),

		// The catalogue. A product comes from a product-transfer package (catalog/<file>, written by
		// configbox:product:export) or from a builder (builders/<name>.php, which makes it through
		// the entity API). Either way it is found again by SKU and then left alone - except for what it
		// lacks (tax class, description, image), which is filled in, and its `corrections`: words a
		// field still holds that an earlier package got wrong, replaced only where they still stand
		// (ConfigboxSampleDataHelper::completeProduct()). `title` is the English title: a product of
		// that title WITHOUT a SKU is taken for the same one and given it.
		//
		// CBX-DEMO-0008 to CBX-DEMO-0012 are TAKEN: WordPress gives them to its five hand-made legacy
		// products (Cargo Bike, City Cruiser, City Car, Creator PC, Tailored Shirt) in
		// tools/setup-legacy-products.php of cbx-wordpress. Never hand them out here; the next new
		// product after CBX-DEMO-0023 gets CBX-DEMO-0024.
		//
		// `image`: the product picture, a file under sampledata/images. It is the product's image when the
		// product has none, or still has a picture the seeder put there earlier (a package's, a builder's
		// drawing, an earlier version of this one); a picture the store chose itself is kept.
		'products' => array(
			array('sku' => 'CBX-DEMO-0001', 'title' => 'Workbench',                    'package' => 'cbx-demo-0001-workbench.zip',     'lists' => array('products'), 'gallery' => 'workbench', 'image' => 'workbench.jpg'),
			array('sku' => 'CBX-DEMO-0002', 'title' => 'Tool cabinet',                 'package' => 'cbx-demo-0002-tool-cabinet.zip',  'lists' => array('products'), 'gallery' => 'cabinet', 'image' => 'toolcabinet.jpg'),
			array('sku' => 'CBX-DEMO-0003', 'title' => 'Industrial shelving unit',     'builder' => 'bom-samples',                     'lists' => array('products'), 'image' => 'shelving.jpg'),
			array('sku' => 'CBX-DEMO-0004', 'title' => 'Cable tray run',               'builder' => 'bom-samples',                     'lists' => array('products'), 'image' => 'cabletray.jpg'),
			array('sku' => 'CBX-DEMO-0005', 'title' => 'Conference table',             'builder' => 'bom-samples',                     'lists' => array('products'), 'gallery' => 'table', 'image' => 'conference.jpg'),
			array('sku' => 'CBX-DEMO-0006', 'title' => 'Sign plate',                   'builder' => 'signplate',                       'lists' => array('products'), 'image' => 'signplate.jpg'),
			// The workshop range: simpler products a workshop buys with its benches - a few questions each,
			// priced by their answers, with a rule or two (builders/workshop-range.php).
			array('sku' => 'CBX-DEMO-0013', 'title' => 'Height-adjustable desk',       'builder' => 'workshop-range',                  'lists' => array('products'), 'image' => 'desk.jpg'),
			array('sku' => 'CBX-DEMO-0014', 'title' => 'Workshop stool',               'builder' => 'workshop-range',                  'lists' => array('products'), 'image' => 'stool.jpg'),
			array('sku' => 'CBX-DEMO-0015', 'title' => 'Bench vice',                   'builder' => 'workshop-range',                  'lists' => array('products'), 'image' => 'vice.jpg'),
			array('sku' => 'CBX-DEMO-0016', 'title' => 'LED work light',               'builder' => 'workshop-range',                  'lists' => array('products'), 'image' => 'lamp.jpg'),
			array('sku' => 'CBX-DEMO-0017', 'title' => 'Tool case',                    'builder' => 'workshop-range',                  'lists' => array('products'), 'image' => 'toolbox.jpg'),
			// The showcase: three products made to be looked at - a layered preview that changes with every
			// colour, fabric and extra, a price table, and rules whose greyed-out answers say why
			// (builders/showcase.php; the pictures are drawn by build/showcase-art.mjs).
			array('sku' => 'CBX-DEMO-0018', 'title' => 'Terrace awning Solvik',        'builder' => 'showcase',                        'lists' => array('products'), 'image' => 'awning.jpg'),
			array('sku' => 'CBX-DEMO-0019', 'title' => 'Lounge sofa Havn',             'builder' => 'showcase',                        'lists' => array('products'), 'image' => 'sofa.jpg'),
			array('sku' => 'CBX-DEMO-0020', 'title' => 'Garden house Stuga',           'builder' => 'showcase',                        'lists' => array('products'), 'image' => 'gardenhouse.jpg'),
			// The B2B showcase: what a manufacturer sells through a configurator - built-to-order machines
			// and a service priced from parameters, in technical renderings (same builder). The marketing
			// pictures are taken from these three.
			array('sku' => 'CBX-DEMO-0021', 'title' => 'Control cabinet Ström',        'builder' => 'showcase',                        'lists' => array('products'), 'image' => 'enclosure.jpg'),
			array('sku' => 'CBX-DEMO-0022', 'title' => 'Belt conveyor Flyt',           'builder' => 'showcase',                        'lists' => array('products'), 'image' => 'conveyor.jpg'),
			array('sku' => 'CBX-DEMO-0023', 'title' => 'Service contract Vakt',        'builder' => 'showcase',                        'lists' => array('products'), 'image' => 'service.jpg'),
			// The admin guide's example product. Made by hand before the set had SKUs: a site that has
			// it without one is given this SKU (adopted by its title).
			array('sku' => 'CBX-DEMO-0007', 'title' => 'Shirt Configurator',           'package' => 'cbx-demo-0007-shirt.zip',         'lists' => array('products')),
			// In no list: it is opened by its own address and does not show in the storefront listing.
			// The corrections take out the stray letters the earlier package's descriptions ended in.
			array('sku' => 'CAR',           'title' => 'Car',                          'package' => 'car.zip',                         'lists' => array(),
				'corrections' => array(
					array('field' => 'description', 'language' => 'en-GB', 'from' => 'option assignments. a</p>', 'to' => 'option assignments.</p>'),
					array('field' => 'description', 'language' => 'de-DE', 'from' => 'Optionszuweisungen. b</p>', 'to' => 'Optionszuweisungen.</p>'),
				)),
			array('sku' => 'LAB-EBIKE',     'title' => 'Trekking E-Bike Tourer',       'package' => 'lab-ebike.zip',                   'lists' => array('lab'), 'image' => 'ebike.jpg'),
			array('sku' => 'LAB-ESPRESSO',  'title' => 'Espresso Machine Barista Pro', 'package' => 'lab-espresso.zip',                'lists' => array('lab'), 'image' => 'espresso.jpg'),
			array('sku' => 'LAB-CARPORT',   'title' => 'Modular Carport Vario',        'package' => 'lab-carport.zip',                 'lists' => array('lab'), 'image' => 'carport.jpg'),
			array('sku' => 'LAB-PUMP',      'title' => 'Vacuum Pump VX Series',        'package' => 'lab-pump.zip',                    'lists' => array('lab'), 'image' => 'pump.jpg'),
			array('sku' => 'LAB-OFFICE',    'title' => 'Smart Garden Office',          'package' => 'lab-office.zip',                  'lists' => array('lab'), 'image' => 'office.jpg'),
		),


		// What a sales partner earns below the store's own percentages. A company's own figures are on
		// the company (below); these are the two finer levels.
		'rates' => array(
			array('product' => 'CBX-DEMO-0001', 'company' => 'rhein-main', 'commission' => 15, 'overage' => null),
			array('product' => 'CBX-DEMO-0001', 'group' => 'trade', 'commission' => 8, 'overage' => 40),
		),

		// Regional sales managers without a login: contact records. (The two that sign in to the back
		// office are accounts, below.) A manager's region is the territories of the sales partners they
		// look after - territories belong to sales partners (a country, or a state / province / canton /
		// département of it: ISO 3166-2); the notes say the region in words.
		//
		//   dach     DACH                Alpenland, Rhein-Main, Süddeutsche, Helvetia
		//   south    Western Europe      Mediterraneo, Atelier Ouest
		//   nordics  Nordics and Benelux Nordic Fit-Out, Benelux (paused)
		//   america  North America       Pacific Coast (US west coast, British Columbia), Maple Ridge (Ontario, Quebec, prairies)
		'managers' => array(
			'dach'    => array('first' => 'Katharina', 'last' => 'Leitner', 'email' => 'katharina.leitner@demo-partners.example', 'phone' => '+43 732 555 0101', 'notes' => 'DACH: Austria, Germany, Switzerland'),
			'south'   => array('first' => 'Marco', 'last' => 'Bianchi', 'email' => 'marco.bianchi@demo-partners.example', 'phone' => '+39 02 555 0102', 'notes' => 'Western Europe: France, Italy, Spain'),
			'nordics' => array('first' => 'Sanna', 'last' => 'Lindholm', 'email' => 'sanna.lindholm@demo-partners.example', 'phone' => '+46 31 555 0104', 'notes' => 'Nordics and Benelux: Sweden, Norway, Denmark, the Netherlands, Belgium, Luxembourg'),
			'america' => array('first' => 'Dana', 'last' => 'Whitfield', 'email' => 'dana.whitfield@demo-partners.example', 'phone' => '+1 415 555 0103', 'notes' => 'North America: USA and Canada'),
		),

		// Companies. type: sales_partner | direct_customer. 'manager' => '' means nobody looks after
		// it, null means "leave whoever it has". 'group' => null leaves the group it has (a new sales
		// partner gets the store's default group from the component). People: role is for companies
		// that buy for themselves (buyer | approver | admin); limits are net, per order / per month.
		// 'currency': the currency its quotes and orders are written in (an ISO code of the store's;
		// one the store does not have is left out). 'vatId': the company's VAT ID, also on its address -
		// what decides how its documents are taxed (domestic, intra-EU without VAT, export). Every VAT ID
		// is shaped right for its country and made up (documentation-style digits), nobody's real one.
		//
		// What a sales partner earns: the store's percentages (commission on the store's price, a share
		// of the overage it charges above it), or its own - some partners earn more commission, some a
		// bigger share of the overage.
		//
		// Alpenland, Nordlicht, Musterbau and Rasser are the companies the shared accounts hang off
		// (docs/testing/accounts.md). They keep the store's default group and percentages on purpose:
		// the suites sign in for them and assert prices.
		'companies' => array(
			'alpenland' => array(
				'type' => 'sales_partner', 'name' => 'Alpenland Vertrieb GmbH', 'code' => 'SP-1001', 'city' => 'Linz', 'country' => 'AT',
				'contact' => array('Vera', 'Nord'), 'manager' => 'dach', 'territories' => array(array('AT', ''), array('DE', 'DE-BY')), 'vatId' => 'ATU76543215',
				// Its employees see their own quotes and orders; its supervisors (the shared accounts below) see all.
				'employeeVisibility' => 'own',
				'address' => array('street' => 'Wiener Straße 131', 'postal' => '4020', 'region' => 'AT-4'),
				'people' => array(
					array('first' => 'Vera', 'last' => 'Nord', 'email' => 'employee-1@demo-partners.example'),
					array('first' => 'Tobias', 'last' => 'Huber', 'email' => 'employee-2@demo-partners.example'),
					array('first' => 'Miriam', 'last' => 'Koller', 'email' => 'employee-3@demo-partners.example'),
				),
				// Customers the partner keeps by name (the places of the history add one each); contact: the person
				// their documents are addressed to.
				'customers' => array(
					'gruber' => array('name' => 'Tischlerei Gruber', 'contact' => array('Andreas', 'Gruber'), 'email' => 'customer-gruber@demo-partners.example', 'city' => 'Wels', 'postal' => '4600', 'country' => 'AT', 'region' => 'AT-4', 'street' => 'Handwerkerstrasse 12'),
					'bayern-metall' => array('name' => 'Bayern Metallbau GmbH', 'contact' => array('Christina', 'Maier'), 'email' => 'customer-bayern-metall@demo-partners.example', 'city' => 'Rosenheim', 'postal' => '83022', 'country' => 'DE', 'region' => 'DE-BY', 'street' => 'Innstrasse 40'),
				),
			),
			'rhein-main' => array(
				'type' => 'sales_partner', 'name' => 'Rhein-Main Systeme AG', 'code' => 'SP-1002', 'city' => 'Frankfurt am Main', 'country' => 'DE',
				'contact' => array('Jonas', 'Kessler'), 'manager' => 'dach', 'group' => 'trade', 'commission' => 12.5, 'vatId' => 'DE123456788',
				'territories' => array(array('DE', 'DE-HE'), array('DE', 'DE-RP'), array('DE', 'DE-NW'), array('DE', 'DE-BW')),
				'address' => array('street' => 'Hanauer Landstraße 120', 'postal' => '60314', 'region' => 'DE-HE'),
				'people' => array(
					array('first' => 'Jonas', 'last' => 'Becker', 'email' => 'employee-4@demo-partners.example'),
					array('first' => 'Elif', 'last' => 'Yilmaz', 'email' => 'employee-5@demo-partners.example'),
				),
				'customers' => array(
					'mainz' => array('name' => 'Mainzer Messebau GmbH', 'contact' => array('Daniel', 'Schuster'), 'email' => 'customer-mainz@demo-partners.example', 'city' => 'Mainz', 'postal' => '55116', 'country' => 'DE', 'region' => 'DE-RP', 'street' => 'Rheinallee 7'),
				),
			),
			// Bavaria twice: the overlap the map and the records warn about.
			'sueddeutsche' => array(
				'type' => 'sales_partner', 'name' => 'Süddeutsche Montagepartner KG', 'code' => 'SP-1003', 'city' => 'München', 'country' => 'DE',
				'contact' => array('Miriam', 'Huber'), 'manager' => 'dach', 'group' => 'trade', 'territories' => array(array('DE', 'DE-BY'), array('DE', 'DE-SN'), array('DE', 'DE-TH')),
			),
			// Switzerland: buys in Swiss francs, earns a bigger share of the overage instead of more commission.
			'helvetia' => array(
				'type' => 'sales_partner', 'name' => 'Helvetia Werkraum AG', 'code' => 'SP-1009', 'city' => 'Zürich', 'country' => 'CH',
				'contact' => array('Reto', 'Baumann'), 'manager' => 'dach', 'group' => 'trade', 'overage' => 55, 'currency' => 'CHF',
				'territories' => array(array('CH', '')),
				'address' => array('street' => 'Hardturmstrasse 161', 'postal' => '8005', 'region' => 'CH-ZH'),
				'people' => array(
					array('first' => 'Reto', 'last' => 'Baumann', 'email' => 'employee-13@demo-partners.example'),
					array('first' => 'Nadia', 'last' => 'Keller', 'email' => 'employee-14@demo-partners.example'),
				),
				'customers' => array(
					'zug' => array('name' => 'Zuger Holzwerk AG', 'contact' => array('Monika', 'Frei'), 'email' => 'customer-zug@demo-partners.example', 'city' => 'Zug', 'postal' => '6300', 'country' => 'CH', 'region' => 'CH-ZG', 'street' => 'Industriestrasse 22'),
				),
			),
			'mediterraneo' => array(
				'type' => 'sales_partner', 'name' => 'Mediterraneo Soluzioni S.r.l.', 'code' => 'SP-1004', 'city' => 'Milano', 'country' => 'IT',
				'contact' => array('Luca', 'Ferri'), 'manager' => 'south', 'group' => 'trade', 'overage' => 60, 'vatId' => 'IT12345678901',
				'territories' => array(array('IT', ''), array('FR', 'FR-13'), array('ES', 'ES-B')),
				'address' => array('street' => 'Via Tortona 31', 'postal' => '20144', 'region' => 'IT-MI'),
				'people' => array(array('first' => 'Giulia', 'last' => 'Ferri', 'email' => 'employee-6@demo-partners.example')),
				'customers' => array(
					'navigli' => array('name' => 'Arredi Navigli S.r.l.', 'contact' => array('Paolo', 'Galli'), 'email' => 'customer-navigli@demo-partners.example', 'city' => 'Milano', 'postal' => '20143', 'country' => 'IT', 'region' => 'IT-MI', 'street' => 'Alzaia Naviglio Grande 64'),
				),
			),
			// Western France: Brittany and the Loire - more commission than the store's.
			'ouest' => array(
				'type' => 'sales_partner', 'name' => 'Atelier Ouest Agencement SAS', 'code' => 'SP-1010', 'city' => 'Nantes', 'country' => 'FR',
				'contact' => array('Yann', 'Le Gall'), 'manager' => 'south', 'group' => 'trade', 'commission' => 11, 'vatId' => 'FR40123456789',
				'territories' => array(array('FR', 'FR-44'), array('FR', 'FR-35'), array('FR', 'FR-29'), array('FR', 'FR-56'), array('FR', 'FR-49')),
				'address' => array('street' => '5 Quai de la Fosse', 'postal' => '44000', 'region' => 'FR-44'),
				'people' => array(
					array('first' => 'Yann', 'last' => 'Le Gall', 'email' => 'employee-15@demo-partners.example'),
					array('first' => 'Léa', 'last' => 'Garnier', 'email' => 'employee-16@demo-partners.example'),
				),
				'customers' => array(
					'rennes' => array('name' => 'Menuiserie Rennaise SARL', 'contact' => array('Nicolas', 'Le Roux'), 'email' => 'customer-rennes@demo-partners.example', 'city' => 'Rennes', 'postal' => '35000', 'country' => 'FR', 'region' => 'FR-35', 'street' => '18 Rue de Lorient'),
				),
			),
			// Paused: the one sales partner that is not active. Its history stays.
			'benelux' => array(
				'type' => 'sales_partner', 'name' => 'Benelux Trade Partners B.V.', 'code' => 'SP-1005', 'city' => 'Utrecht', 'country' => 'NL',
				'contact' => array('Sanne', 'de Vries'), 'manager' => 'nordics', 'group' => 'trade', 'status' => 'suspended',
				'statusNote' => 'Contract under renewal - paused until the new terms are signed.',
				'territories' => array(array('NL', ''), array('BE', ''), array('LU', '')),
			),
			// The US west coast and British Columbia, in dollars.
			'pacific' => array(
				'type' => 'sales_partner', 'name' => 'Pacific Coast Distribution Inc.', 'code' => 'SP-1006', 'city' => 'San Francisco', 'country' => 'US',
				'contact' => array('Riley', 'Okafor'), 'manager' => 'america', 'group' => 'trade', 'overage' => 45, 'currency' => 'USD',
				'territories' => array(array('US', 'US-CA'), array('US', 'US-OR'), array('US', 'US-WA'), array('CA', 'CA-BC')),
				'address' => array('street' => '500 Third Street, Suite 210', 'postal' => '94107', 'region' => 'US-CA'),
				'people' => array(
					array('first' => 'Riley', 'last' => 'Okafor', 'email' => 'employee-17@demo-partners.example'),
					array('first' => 'Jordan', 'last' => 'Reyes', 'email' => 'employee-18@demo-partners.example'),
				),
				'customers' => array(
					'bayview' => array('name' => 'Bayview Fixtures LLC', 'contact' => array('Samantha', 'Ortiz'), 'email' => 'customer-bayview@demo-partners.example', 'city' => 'Oakland', 'postal' => '94607', 'country' => 'US', 'region' => 'US-CA', 'street' => '1200 Embarcadero West'),
				),
			),
			// Canada east of the Rockies; the store has no Canadian dollar, so it buys in US dollars.
			'maple' => array(
				'type' => 'sales_partner', 'name' => 'Maple Ridge Workplace Ltd.', 'code' => 'SP-1011', 'city' => 'Toronto', 'country' => 'CA',
				'contact' => array('Priya', 'Natarajan'), 'manager' => 'america', 'group' => 'trade', 'commission' => 9, 'currency' => 'USD',
				'territories' => array(array('CA', 'CA-ON'), array('CA', 'CA-QC'), array('CA', 'CA-MB'), array('CA', 'CA-AB'), array('CA', 'CA-SK')),
				'address' => array('street' => '220 King Street West', 'postal' => 'M5H 1K4', 'region' => 'CA-ON'),
				'people' => array(
					array('first' => 'Priya', 'last' => 'Natarajan', 'email' => 'employee-19@demo-partners.example'),
					array('first' => 'Ethan', 'last' => 'Tremblay', 'email' => 'employee-20@demo-partners.example'),
				),
				'customers' => array(
					'kingston' => array('name' => 'Kingston Millwork Ltd.', 'contact' => array('Mark', 'Sullivan'), 'email' => 'customer-kingston@demo-partners.example', 'city' => 'Kingston', 'postal' => 'K7L 2Z1', 'country' => 'CA', 'region' => 'CA-ON', 'street' => '45 Ontario Street'),
				),
			),
			'nordic' => array(
				'type' => 'sales_partner', 'name' => 'Nordic Fit-Out AB', 'code' => 'SP-1007', 'city' => 'Göteborg', 'country' => 'SE',
				'contact' => array('Elsa', 'Lindqvist'), 'manager' => 'nordics', 'group' => 'trade', 'vatId' => 'SE123456789001',
				'territories' => array(array('SE', ''), array('NO', ''), array('DK', '')),
				'address' => array('street' => 'Lindholmspiren 9', 'postal' => '417 56', 'region' => 'SE-O'),
				'people' => array(array('first' => 'Elsa', 'last' => 'Lindqvist', 'email' => 'employee-21@demo-partners.example')),
			),
			// May not place orders: quotes are as far as it gets, and the store names its prices.
			'nordlicht' => array(
				'type' => 'sales_partner', 'name' => 'Nordlicht Handel GmbH', 'code' => 'SP-1008', 'city' => 'Kiel', 'country' => 'DE',
				'contact' => array('Henrik', 'Petersen'), 'manager' => null, 'mayPlaceOrders' => false,
				'territories' => array(array('DE', 'DE-SH'), array('DE', 'DE-MV')),
				'customers' => array(
					'kiel' => array('name' => 'Kieler Werftausbau GmbH', 'contact' => array('Birte', 'Jensen'), 'email' => 'customer-kiel@demo-partners.example', 'city' => 'Kiel', 'postal' => '24143', 'country' => 'DE', 'region' => 'DE-SH', 'street' => 'Werftstraße 112'),
				),
			),

			// Companies that buy for themselves - one for every way a document is taxed: Austria
			// (domestic, VAT), Germany and France (intra-EU with a VAT ID: no VAT), Switzerland and the USA
			// (export: no VAT).
			'werkhaus' => array(
				'type' => 'direct_customer', 'name' => 'Werkhaus Schreinerei GmbH', 'city' => 'Graz', 'country' => 'AT', 'contact' => array('Johanna', 'Steiner'), 'group' => 'key-account',
				'vatId' => 'ATU99999993',
				'people' => array(
					array('first' => 'Johanna', 'last' => 'Steiner', 'email' => 'employee-7@demo-partners.example', 'role' => 'admin'),
					array('first' => 'Paul', 'last' => 'Winkler', 'email' => 'employee-8@demo-partners.example', 'role' => 'approver'),
					array('first' => 'Lea', 'last' => 'Aigner', 'email' => 'employee-9@demo-partners.example', 'role' => 'buyer', 'limit' => 2000, 'limitMonth' => 10000),
				),
				'address' => array('street' => 'Lagergasse 57', 'postal' => '8020', 'region' => 'AT-6'),
			),
			'dubois' => array(
				'type' => 'direct_customer', 'name' => 'Atelier Dubois SARL', 'city' => 'Lyon', 'country' => 'FR', 'contact' => array('Camille', 'Dubois'), 'group' => 'on-request',
				'vatId' => 'FR83987654321',
				'people' => array(
					array('first' => 'Camille', 'last' => 'Dubois', 'email' => 'employee-10@demo-partners.example', 'role' => 'admin'),
					array('first' => 'Hugo', 'last' => 'Lambert', 'email' => 'employee-11@demo-partners.example', 'role' => 'buyer', 'limit' => 1500),
				),
				'address' => array('street' => '14 Rue de la Charité', 'postal' => '69002', 'region' => 'FR-69'),
			),
			'hansen' => array(
				'type' => 'direct_customer', 'name' => 'Hansen Ladenbau GmbH', 'city' => 'Hamburg', 'country' => 'DE', 'contact' => array('Jan', 'Hansen'), 'group' => 'trade',
				'vatId' => 'DE987654320',
				'people' => array(
					array('first' => 'Jan', 'last' => 'Hansen', 'email' => 'employee-22@demo-partners.example', 'role' => 'admin'),
					array('first' => 'Merle', 'last' => 'Vogt', 'email' => 'employee-23@demo-partners.example', 'role' => 'buyer', 'limit' => 5000),
				),
				'address' => array('street' => 'Billstraße 85', 'postal' => '20539', 'region' => 'DE-HH'),
			),
			'alpbau' => array(
				'type' => 'direct_customer', 'name' => 'Alpbau Innenausbau AG', 'city' => 'Luzern', 'country' => 'CH', 'contact' => array('Urs', 'Gerber'), 'group' => 'trade',
				'vatId' => 'CHE-123.456.788 MWST', 'currency' => 'CHF',
				'people' => array(array('first' => 'Urs', 'last' => 'Gerber', 'email' => 'employee-24@demo-partners.example', 'role' => 'admin')),
				'address' => array('street' => 'Tribschenstrasse 61', 'postal' => '6005', 'region' => 'CH-LU'),
			),
			'lakeside' => array(
				'type' => 'direct_customer', 'name' => 'Lakeside Fabrication Inc.', 'city' => 'Chicago', 'country' => 'US', 'contact' => array('Megan', 'Brooks'), 'group' => 'trade',
				'currency' => 'USD',
				'people' => array(array('first' => 'Megan', 'last' => 'Brooks', 'email' => 'employee-25@demo-partners.example', 'role' => 'admin')),
				'address' => array('street' => '1800 West Fulton Street', 'postal' => '60612', 'region' => 'US-IL'),
			),
			// A machine builder that buys the B2B showcase products: what the marketing picture of the customer
			// area shows. Its administrator is the shared account test-automation-company-admin@rovexo.com
			// ("Katharina Leitner"), which no spec touches - so its documents stay.
			'nordwerk' => array(
				'type' => 'direct_customer', 'name' => 'Nordwerk Anlagenbau GmbH', 'city' => 'Wels', 'country' => 'AT', 'contact' => array('Katharina', 'Leitner'), 'group' => 'trade',
				'people' => array(
					array('first' => 'Markus', 'last' => 'Hager', 'email' => 'employee-26@demo-partners.example', 'role' => 'approver'),
					array('first' => 'Sabine', 'last' => 'Eder', 'email' => 'employee-27@demo-partners.example', 'role' => 'buyer', 'limit' => 15000, 'limitMonth' => 60000),
				),
				'address' => array('street' => 'Dragonerstraße 38', 'postal' => '4600', 'region' => 'AT-4'),
			),
			'musterbau' => array(
				'type' => 'direct_customer', 'name' => 'Musterbau Direkt GmbH', 'city' => 'Salzburg', 'country' => 'AT', 'contact' => array('E2E', 'Direct'),
			),
			'rasser' => array(
				'type' => 'direct_customer', 'name' => 'Rasser Direct Test GmbH', 'city' => 'Wien', 'country' => 'AT', 'contact' => array('Martin', 'Direct-Test'),
				'people' => array(
					array('first' => 'Nina', 'last' => 'Hofer', 'email' => 'employee-12@demo-partners.example', 'role' => 'buyer', 'limit' => 2500, 'limitMonth' => 8000),
				),
				'address' => array('street' => 'Mariahilfer Strasse 101', 'postal' => '1060', 'region' => 'AT-9'),
			),
		),

		// People who buy for themselves, without a company: Austria and Germany (domestic and EU, with
		// VAT), France and the Czech Republic (EU consumers, with VAT), the United Kingdom (export, in
		// pounds).
		'persons' => array(
			'berger'  => array('first' => 'Anna', 'last' => 'Berger', 'email' => 'person-anna.berger@demo-partners.example', 'street' => 'Lindenweg 3', 'postal' => '5020', 'city' => 'Salzburg', 'country' => 'AT', 'region' => 'AT-5'),
			'schmitz' => array('first' => 'Tom', 'last' => 'Schmitz', 'email' => 'person-tom.schmitz@demo-partners.example', 'street' => 'Aachener Strasse 210', 'postal' => '50931', 'city' => 'Köln', 'country' => 'DE', 'region' => 'DE-NW'),
			'moreau'  => array('first' => 'Élise', 'last' => 'Moreau', 'email' => 'person-elise.moreau@demo-partners.example', 'street' => '8 Quai des Chartrons', 'postal' => '33000', 'city' => 'Bordeaux', 'country' => 'FR', 'region' => 'FR-33'),
			'novak'   => array('first' => 'Petra', 'last' => 'Nováková', 'email' => 'person-petra.novakova@demo-partners.example', 'street' => 'Údolní 12', 'postal' => '602 00', 'city' => 'Brno', 'country' => 'CZ', 'region' => 'CZ-64'),
			'clarke'  => array('first' => 'Oliver', 'last' => 'Clarke', 'email' => 'person-oliver.clarke@demo-partners.example', 'street' => '14 Ancoats Street', 'postal' => 'M4 6DE', 'city' => 'Manchester', 'country' => 'GB', 'region' => 'GB-MAN', 'currency' => 'GBP'),
		),

		// People waiting for a sales partner account. The first names a company the store already has,
		// so the screen offers it ("Sounds like one of your sales partners").
		'requests' => array(
			array('first' => 'Lukas', 'last' => 'Brandner', 'email' => 'request-1@demo-partners.example', 'company' => 'Alpenland Vertrieb',
				'info' => array('city' => 'Innsbruck', 'country_code' => 'AT', 'application_note' => 'I joined the Innsbruck office in November and need my own sign-in.')),
			array('first' => 'Sofia', 'last' => 'Marchetti', 'email' => 'request-2@demo-partners.example', 'company' => 'Marchetti Interni S.p.A.',
				'info' => array('city' => 'Bologna', 'country_code' => 'IT', 'website' => 'https://marchetti-interni.example', 'application_note' => 'We fit out shops in Emilia-Romagna and would like to offer your workbenches.')),
		),

		// Two years of orders and quotes, generated: who bought where. Each place gets one buyer.
		// country, region, city, company key ('' = bought directly), orders per year, average net,
		// growth (the share of the orders that falls into the last twelve months; 0.5 = flat).
		'history' => array(
			'batch'        => 'demo-sales-partners',
			'numberPrefix' => 'DEMO-SP-',
			'buyerEmail'   => 'buyer-%d@demo-partners.example',
			'places' => array(
				array('AT', 'AT-4', 'Linz', 'alpenland', 14, 4200, 0.7),
				array('AT', 'AT-9', 'Wien', 'alpenland', 9, 5100, 0.6),
				array('AT', 'AT-6', 'Graz', '', 4, 1900, 0.35),
				array('DE', 'DE-BY', 'München', 'alpenland', 6, 6100, 0.75),
				array('DE', 'DE-BY', 'Nürnberg', 'sueddeutsche', 11, 4700, 0.55),
				array('DE', 'DE-HE', 'Frankfurt am Main', 'rhein-main', 17, 5600, 0.65),
				array('DE', 'DE-NW', 'Köln', 'rhein-main', 12, 3900, 0.45),
				array('DE', 'DE-BW', 'Stuttgart', 'rhein-main', 7, 4400, 0.3),
				array('DE', 'DE-BE', 'Berlin', '', 13, 2300, 0.6),
				array('DE', 'DE-HH', 'Hamburg', '', 8, 2700, 0.5),
				array('CH', 'CH-ZH', 'Zürich', 'helvetia', 5, 8200, 0.8),
				array('IT', 'IT-MI', 'Milano', 'mediterraneo', 10, 3600, 0.55),
				array('IT', 'IT-RM', 'Roma', 'mediterraneo', 6, 3100, 0.4),
				array('FR', 'FR-13', 'Marseille', 'mediterraneo', 4, 2900, 0.7),
				array('FR', 'FR-75', 'Paris', '', 9, 2600, 0.5),
				array('ES', 'ES-B', 'Barcelona', 'mediterraneo', 3, 3300, 0.65),
				array('NL', 'NL-UT', 'Utrecht', 'benelux', 8, 3000, 0.5),
				array('BE', 'BE-VAN', 'Antwerpen', 'benelux', 5, 2800, 0.35),
				array('SE', 'SE-O', 'Göteborg', 'nordic', 7, 4000, 0.75),
				array('NO', 'NO-03', 'Oslo', 'nordic', 3, 5200, 0.6),
				array('GB', 'GB-LND', 'London', '', 11, 3400, 0.45),
				array('PL', 'PL-MZ', 'Warszawa', '', 5, 1800, 0.7),
				array('US', 'US-CA', 'San Francisco', 'pacific', 15, 7400, 0.7),
				array('US', 'US-WA', 'Seattle', 'pacific', 6, 6800, 0.55),
				array('US', 'US-NY', 'New York', '', 10, 3900, 0.4),
				array('US', 'US-TX', 'Austin', '', 6, 3100, 0.6),
				array('CA', 'CA-BC', 'Vancouver', 'pacific', 4, 5900, 0.75),
				array('CA', 'CA-ON', 'Toronto', 'maple', 5, 2700, 0.5),
				array('AU', 'AU-NSW', 'Sydney', '', 4, 3500, 0.3),
				array('JP', 'JP-13', 'Tokyo', '', 3, 4100, 0.65),
			),
			// The buyer of each place, by its city: a company that fits the country, the person who orders
			// there, an address in the city's postcode format and a phone number with the city's area code
			// in the 555 01xx range (as the seeder's other made-up numbers; London: Ofcom's 020 7946 0xxx range
			// for drama). All made up - no real company,
			// no real person; the streets are ordinary ones of the city.
			//
			// Earlier runs wrote "Demo buyer <city>", "Demo street 1", "00000" and no phone. The seeder
			// replaces those with these values where they still stand - on the buyer, its address and the
			// addresses frozen into the history's quotes and orders (ConfigboxSampleDataHelper::repairHistoryBuyers()).
			'buyers' => array(
				'Linz'              => array('name' => 'Donautal Möbelwerkstätten GmbH',        'first' => 'Stefan',    'last' => 'Wimmer',     'street' => 'Industriezeile 47',              'postal' => '4020',     'phone' => '+43 732 555 0131'),
				'Wien'              => array('name' => 'Hofbauer & Seidl Objekteinrichtung GmbH', 'first' => 'Clara',   'last' => 'Seidl',      'street' => 'Neubaugasse 64',                 'postal' => '1070',     'phone' => '+43 1 555 0132'),
				'Graz'              => array('name' => 'Tischlerei Pichler',                    'first' => 'Thomas',    'last' => 'Pichler',    'street' => 'Kärntner Straße 212',            'postal' => '8053',     'phone' => '+43 316 555 0133'),
				'München'           => array('name' => 'Isarwerk Ladenbau GmbH',                'first' => 'Florian',   'last' => 'Brandl',     'street' => 'Sendlinger Straße 28',           'postal' => '80331',    'phone' => '+49 89 555 0134'),
				'Nürnberg'          => array('name' => 'Frankenholz Innenausbau GmbH',          'first' => 'Michael',   'last' => 'Seitz',      'street' => 'Fürther Straße 212',             'postal' => '90429',    'phone' => '+49 911 555 0135'),
				'Frankfurt am Main' => array('name' => 'Mainufer Messe- und Ladenbau GmbH',     'first' => 'Katrin',    'last' => 'Albrecht',   'street' => 'Mainzer Landstraße 176',         'postal' => '60327',    'phone' => '+49 69 555 0136'),
				'Köln'              => array('name' => 'Domstadt Werkstattausrüstung GmbH',     'first' => 'Dirk',      'last' => 'Hoffmann',   'street' => 'Vogelsanger Straße 321',         'postal' => '50827',    'phone' => '+49 221 555 0137'),
				'Stuttgart'         => array('name' => 'Neckarblick Betriebseinrichtungen GmbH', 'first' => 'Anja',     'last' => 'Schäfer',    'street' => 'Heilbronner Straße 150',         'postal' => '70191',    'phone' => '+49 711 555 0138'),
				'Berlin'            => array('name' => 'Spreewerk Manufaktur GmbH',             'first' => 'Lars',      'last' => 'Neumann',    'street' => 'Lehrter Straße 57',              'postal' => '10557',    'phone' => '+49 30 555 0139'),
				'Hamburg'           => array('name' => 'Elbkai Werkstätten GmbH',               'first' => 'Svenja',    'last' => 'Krüger',     'street' => 'Schnackenburgallee 116',         'postal' => '22525',    'phone' => '+49 40 555 0140'),
				'Zürich'            => array('name' => 'Limmat Schreinerei AG',                 'first' => 'Beat',      'last' => 'Meier',      'street' => 'Hohlstrasse 216',                'postal' => '8004',     'phone' => '+41 44 555 0141'),
				'Milano'            => array('name' => 'Officine Solferino S.r.l.',             'first' => 'Francesca', 'last' => 'Colombo',    'street' => 'Via Solferino 22',               'postal' => '20121',    'phone' => '+39 02 555 0142'),
				'Roma'              => array('name' => 'Falegnameria Tiburtina S.r.l.',         'first' => 'Alessandro', 'last' => 'Russo',     'street' => 'Via Tiburtina 512',              'postal' => '00159',    'phone' => '+39 06 555 0143'),
				'Marseille'         => array('name' => 'Ateliers du Vieux-Port SARL',           'first' => 'Julien',    'last' => 'Mercier',    'street' => '42 Rue de la République',        'postal' => '13002',    'phone' => '+33 4 555 0144'),
				'Paris'             => array('name' => 'Agencement Roquette SAS',               'first' => 'Claire',    'last' => 'Fontaine',   'street' => '27 Rue de la Roquette',          'postal' => '75011',    'phone' => '+33 1 555 0145'),
				'Barcelona'         => array('name' => 'Taller Poblenou S.L.',                  'first' => 'Jordi',     'last' => 'Puig',       'street' => 'Carrer de Pujades 102',          'postal' => '08005',    'phone' => '+34 93 555 0146'),
				'Utrecht'           => array('name' => 'Vechtdal Interieurbouw B.V.',           'first' => 'Pieter',    'last' => 'Bakker',     'street' => 'Kanaalweg 18',                   'postal' => '3526 KL',  'phone' => '+31 30 555 0147'),
				'Antwerpen'         => array('name' => 'Scheldewerk Inrichting BV',             'first' => 'Els',       'last' => 'Peeters',    'street' => 'Noorderlaan 112',                'postal' => '2030',     'phone' => '+32 3 555 0148'),
				'Göteborg'          => array('name' => 'Hisingen Snickeri AB',                  'first' => 'Johan',     'last' => 'Berg',       'street' => 'Sankt Eriksgatan 6',             'postal' => '411 05',   'phone' => '+46 31 555 0149'),
				'Oslo'              => array('name' => 'Akerselva Verksted AS',                 'first' => 'Ingrid',    'last' => 'Solberg',    'street' => 'Maridalsveien 87',               'postal' => '0461',     'phone' => '+47 22 555 0150'),
				'London'            => array('name' => 'Clerkenwell Workshop Supplies Ltd',     'first' => 'Hannah',    'last' => 'Wright',     'street' => '112 Old Street',                 'postal' => 'EC1V 2NX', 'phone' => '+44 20 7946 0151'),
				'Warszawa'          => array('name' => 'Wola Meble Warsztatowe Sp. z o.o.',     'first' => 'Tomasz',    'last' => 'Kowalczyk',  'street' => 'ul. Grzybowska 87',              'postal' => '00-844',   'phone' => '+48 22 555 0152'),
				'San Francisco'     => array('name' => 'Dogpatch Shopfitters Inc.',             'first' => 'Daniel',    'last' => 'Kim',        'street' => '1150 Illinois Street',           'postal' => '94107', 'phone' => '+1 415 555 0153'),
				'Seattle'           => array('name' => 'Puget Fixture Works LLC',               'first' => 'Emily',     'last' => 'Larsen',     'street' => '3601 Fremont Avenue North',      'postal' => '98103', 'phone' => '+1 206 555 0154'),
				'New York'          => array('name' => 'West Chelsea Millwork LLC',             'first' => 'Marcus',    'last' => 'Bell',       'street' => '520 West 27th Street',           'postal' => '10001', 'phone' => '+1 212 555 0155'),
				'Austin'            => array('name' => 'Lone Oak Fabrication LLC',              'first' => 'Rachel',    'last' => 'Moreno',     'street' => '2201 East Cesar Chavez Street',  'postal' => '78702', 'phone' => '+1 512 555 0156'),
				'Vancouver'         => array('name' => 'False Creek Joinery Ltd.',              'first' => 'Nathan',    'last' => 'Wong',       'street' => '1525 West 6th Avenue',           'postal' => 'V6J 1R1', 'phone' => '+1 604 555 0157'),
				'Toronto'           => array('name' => 'Spadina Shopworks Inc.',                'first' => 'Sophie',    'last' => 'Gagnon',     'street' => '95 Spadina Avenue',              'postal' => 'M5V 2T6', 'phone' => '+1 416 555 0158'),
				'Sydney'            => array('name' => 'Surry Hills Joinery Pty Ltd',           'first' => 'Liam',      'last' => "O'Connor",   'street' => '88 Bourke Street, Surry Hills',  'postal' => '2010', 'phone' => '+61 2 555 0159'),
				'Tokyo'             => array('name' => 'Jingumae Interior Works K.K.',          'first' => 'Kenji',     'last' => 'Watanabe',   'street' => '3-28-10 Jingumae, Shibuya-ku',   'postal' => '150-0001', 'phone' => '+81 3 555 0160'),
			),
		),

		// The documents a person reads: three months of quotes and orders, one in every state a quote or an
		// order can be in, through partners and direct, in every currency and every way of taxing.
		//
		// MADE THE WAY THE STORE MAKES THEM ('via' => 'freeze'): each line is configured in a cart - the
		// product's preset answers, then the ones the line picks, through the configurator's rules - the
		// cart is frozen into a quote or an order (Commerce2FreezeService: the calculated prices, the
		// customer group's discount, the VAT treatment of the customer's address, the currency, what a
		// sales partner earns), an order of a quote is converted from it (Commerce2ConvertService), and
		// the prices of the store and of the partner go through the services that set them. Then number,
		// state and dates are written as the definition says - no service that mails or tells anybody
		// runs. The suite layer writes its documents directly (fixed figures the specs assert).
		//
		// by:   who raised it - 'company:<key>' (a sales partner: its first employee raises it; a partner
		//       without people raises it as the company), 'person:<e-mail>' (an employee or a customer).
		// for:  'customer:<company key>/<customer key>', 'self', or 'undisclosed'.
		// lines: sku, quantity, pick (0 = the product's preset answers; any other number changes the
		//       answers by a fixed pattern, so every run makes the same document), answers (optional:
		//       question internal name => answer SKU, or the value of a text box - on top of the pick,
		//       for a line whose texts have to make sense together, e.g. what the buyer's note asks for).
		//       A text box that is the basket's quantity (drives_cart_quantity) takes the line's quantity.
		// Further: status (draft | requested | sent | accepted | converted | declined | returned |
		//       expired), pricing (auto | on_request), daysAgo, releasedDaysAgo, note, reference,
		//       costCenter, currency (ISO code, else the customer's preferred currency), discountPct (the
		//       store's discount on the quote, %), storePrice (the store's own unit prices: a factor on the
		//       calculated ones - the approver layer), partnerMarkup (the partner's price to its customer:
		//       % above the store's - the partner layer), storeMessage (declined / returned), approval,
		//       order (number, status pending | confirmed | shipped | completed | cancelled, paid, daysAgo).
		// deal: a sales partner's deal on its quote (Commerce2DealService; seeded by sampledata seedDeals()) - stage
		//       (a stage key), status (open | won | lost; a quote with an order is won), closeAfter / stageAfter /
		//       closedAfter (days after the quote was made), lostReason.
		'documents' => array(
			'via'         => 'freeze',
			'quotePrefix' => 'DEMO-Q-',
			'orderPrefix' => 'DEMO-O-',
			'quotes' => array(
				// A sales partner's quotes, in every state.
				array('number' => 'DEMO-Q-01', 'by' => 'company:alpenland', 'for' => 'customer:alpenland/gruber', 'status' => 'converted', 'daysAgo' => 34, 'partnerMarkup' => 12,
					'reference' => 'Gruber workshop refit', 'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 2, 'pick' => 1), array('sku' => 'CBX-DEMO-0002', 'quantity' => 2, 'pick' => 0), array('sku' => 'CBX-DEMO-0004', 'quantity' => 1, 'pick' => 1)),
					'order' => array('number' => 'DEMO-O-01', 'status' => 'shipped', 'paid' => true, 'daysAgo' => 30)),
				array('number' => 'DEMO-Q-02', 'deal' => array('stage' => 'negotiation', 'closeAfter' => 16, 'stageAfter' => 3), 'by' => 'company:alpenland', 'for' => 'customer:alpenland/bayern-metall', 'status' => 'sent', 'daysAgo' => 6, 'partnerMarkup' => 15,
					'reference' => 'Assembly hall 2', 'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 6, 'pick' => 2), array('sku' => 'CBX-DEMO-0005', 'quantity' => 1, 'pick' => 0))),
				array('number' => 'DEMO-Q-03', 'deal' => array('stage' => 'qualified', 'closeAfter' => 30), 'by' => 'company:alpenland', 'for' => 'customer:alpenland/gruber', 'status' => 'draft', 'daysAgo' => 1,
					'lines' => array(array('sku' => 'CBX-DEMO-0002', 'quantity' => 1, 'pick' => 1), array('sku' => 'CBX-DEMO-0015', 'quantity' => 2, 'pick' => 1))),
				array('number' => 'DEMO-Q-04', 'deal' => array('stage' => 'verbal_agreement', 'closeAfter' => 5, 'stageAfter' => 2), 'by' => 'company:alpenland', 'for' => 'customer:alpenland/bayern-metall', 'status' => 'accepted', 'daysAgo' => 3,
					'lines' => array(array('sku' => 'CBX-DEMO-0002', 'quantity' => 4, 'pick' => 2))),
				array('number' => 'DEMO-Q-05', 'deal' => array('status' => 'lost', 'stage' => 'offer_sent', 'closedAfter' => 9, 'lostReason' => 'The customer decided for a smaller model.'), 'by' => 'company:alpenland', 'for' => 'customer:alpenland/gruber', 'status' => 'declined', 'daysAgo' => 48,
					'note' => 'The customer decided for a smaller model.', 'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 1, 'pick' => 3))),
				array('number' => 'DEMO-Q-06', 'deal' => array('status' => 'lost', 'stage' => 'negotiation', 'closedAfter' => 40, 'lostReason' => 'The customer postponed the project to next year.'), 'by' => 'company:alpenland', 'for' => 'customer:alpenland/bayern-metall', 'status' => 'expired', 'daysAgo' => 75,
					'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 3, 'pick' => 0))),
				// The partner sells the B2B products too: two control cabinets and a belt conveyor for a machine
				// builder's customer, at prices of its own (commission and overage show), in negotiation.
				array('number' => 'DEMO-Q-35', 'deal' => array('stage' => 'negotiation', 'closeAfter' => 21, 'stageAfter' => 2), 'by' => 'company:alpenland', 'for' => 'customer:alpenland/bayern-metall', 'status' => 'sent', 'daysAgo' => 4, 'partnerMarkup' => 12,
					'reference' => 'Montagelinie Halle 3', 'lines' => array(array('sku' => 'CBX-DEMO-0021', 'quantity' => 2, 'pick' => 1), array('sku' => 'CBX-DEMO-0022', 'quantity' => 1, 'pick' => 2))),
				// The store names the prices: one waiting, one released at prices of its own. The company may not order.
				array('number' => 'DEMO-Q-07', 'deal' => array('stage' => 'qualified', 'closeAfter' => 21), 'by' => 'company:nordlicht', 'for' => 'customer:nordlicht/kiel', 'status' => 'requested', 'pricing' => 'on_request', 'daysAgo' => 2,
					'note' => 'Please quote for delivery to Kiel, unloading by crane.', 'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 4, 'pick' => 1))),
				array('number' => 'DEMO-Q-08', 'deal' => array('stage' => 'offer_sent', 'closeAfter' => 20, 'stageAfter' => 5), 'by' => 'company:nordlicht', 'for' => 'customer:nordlicht/kiel', 'status' => 'sent', 'pricing' => 'on_request', 'releasedDaysAgo' => 4, 'daysAgo' => 9, 'storePrice' => 0.92,
					'lines' => array(array('sku' => 'CBX-DEMO-0002', 'quantity' => 3, 'pick' => 0))),
				// A company that buys for itself: above the buyer's limit - waiting, approved, declined.
				array('number' => 'DEMO-Q-09', 'by' => 'person:employee-9@demo-partners.example', 'for' => 'self', 'status' => 'sent', 'daysAgo' => 1, 'costCenter' => 'WS-210',
					'approval' => array('status' => 'pending', 'note' => 'Replacement for the bench in bay 3 - needed before the audit.'),
					'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 2, 'pick' => 2))),
				array('number' => 'DEMO-Q-10', 'by' => 'person:employee-9@demo-partners.example', 'for' => 'self', 'status' => 'converted', 'daysAgo' => 20, 'costCenter' => 'WS-210',
					'approval' => array('status' => 'approved', 'by' => 'employee-8@demo-partners.example', 'note' => 'Two cabinets for the new apprentices.', 'decisionNote' => 'Approved - within the training budget.'),
					'lines' => array(array('sku' => 'CBX-DEMO-0002', 'quantity' => 3, 'pick' => 1)),
					'order' => array('number' => 'DEMO-O-02', 'status' => 'confirmed', 'paid' => false, 'daysAgo' => 18)),
				array('number' => 'DEMO-Q-11', 'by' => 'person:employee-9@demo-partners.example', 'for' => 'self', 'status' => 'sent', 'daysAgo' => 12,
					'approval' => array('status' => 'declined', 'by' => 'employee-8@demo-partners.example', 'note' => 'Stainless tops for all four benches.', 'decisionNote' => 'Not this quarter - please ask again in January.'),
					'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 4, 'pick' => 3))),
				// One for the manual account: martin+direct-customer@… administers this company and can decide it.
				array('number' => 'DEMO-Q-12', 'by' => 'person:employee-12@demo-partners.example', 'for' => 'self', 'status' => 'sent', 'daysAgo' => 0,
					'approval' => array('status' => 'pending', 'note' => 'Workbench for the new service van.'),
					'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 2, 'pick' => 1))),

				// Switzerland, in Swiss francs (export: no VAT).
				array('number' => 'DEMO-Q-13', 'deal' => array('stage' => 'negotiation', 'closeAfter' => 18, 'stageAfter' => 6), 'by' => 'company:helvetia', 'for' => 'customer:helvetia/zug', 'status' => 'sent', 'daysAgo' => 11, 'partnerMarkup' => 18,
					'reference' => 'Werkstatt Baar', 'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 3, 'pick' => 2), array('sku' => 'CBX-DEMO-0014', 'quantity' => 6, 'pick' => 1))),
				array('number' => 'DEMO-Q-14', 'by' => 'company:helvetia', 'for' => 'customer:helvetia/zug', 'status' => 'converted', 'daysAgo' => 52, 'partnerMarkup' => 10,
					'lines' => array(array('sku' => 'CBX-DEMO-0003', 'quantity' => 4, 'pick' => 1), array('sku' => 'CBX-DEMO-0016', 'quantity' => 4, 'pick' => 2)),
					'order' => array('number' => 'DEMO-O-08', 'status' => 'shipped', 'paid' => true, 'daysAgo' => 47)),
				// Western France: one with the store's discount, one the store sent back for changes.
				array('number' => 'DEMO-Q-15', 'deal' => array('stage' => 'offer_sent', 'closeAfter' => 30, 'stageAfter' => 2), 'by' => 'company:ouest', 'for' => 'customer:ouest/rennes', 'status' => 'sent', 'daysAgo' => 16, 'discountPct' => 5,
					'reference' => 'Atelier Saint-Hélier', 'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 4, 'pick' => 1), array('sku' => 'CBX-DEMO-0015', 'quantity' => 4, 'pick' => 0))),
				array('number' => 'DEMO-Q-16', 'deal' => array('stage' => 'qualified', 'closeAfter' => 45), 'by' => 'company:ouest', 'for' => 'customer:ouest/rennes', 'status' => 'returned', 'pricing' => 'on_request', 'daysAgo' => 27,
					'note' => 'Could you offer the tables with a linoleum top?', 'storeMessage' => 'We can - please choose the linoleum top in the configuration and ask again; the price differs.',
					'lines' => array(array('sku' => 'CBX-DEMO-0005', 'quantity' => 2, 'pick' => 2))),
				// Canada, in US dollars: one ordered and not paid yet, one waiting for the store's prices.
				array('number' => 'DEMO-Q-17', 'by' => 'company:maple', 'for' => 'customer:maple/kingston', 'status' => 'converted', 'daysAgo' => 25,
					'lines' => array(array('sku' => 'CBX-DEMO-0013', 'quantity' => 8, 'pick' => 2), array('sku' => 'CBX-DEMO-0014', 'quantity' => 8, 'pick' => 0)),
					'order' => array('number' => 'DEMO-O-09', 'status' => 'confirmed', 'paid' => false, 'daysAgo' => 21)),
				array('number' => 'DEMO-Q-18', 'deal' => array('stage' => 'qualified', 'closeAfter' => 40), 'by' => 'company:maple', 'for' => 'customer:maple/kingston', 'status' => 'requested', 'pricing' => 'on_request', 'daysAgo' => 3,
					'note' => 'Thirty benches for a training centre - is there a project price?', 'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 30, 'pick' => 1))),
				// The US west coast, in US dollars: the store's own prices and the partner's on one quote.
				array('number' => 'DEMO-Q-19', 'deal' => array('stage' => 'verbal_agreement', 'closeAfter' => 12, 'stageAfter' => 6), 'by' => 'company:pacific', 'for' => 'customer:pacific/bayview', 'status' => 'sent', 'daysAgo' => 8, 'storePrice' => 0.9, 'partnerMarkup' => 20,
					'reference' => 'Bayview shop floor', 'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 10, 'pick' => 2), array('sku' => 'CBX-DEMO-0002', 'quantity' => 5, 'pick' => 1))),
				array('number' => 'DEMO-Q-20', 'by' => 'company:pacific', 'for' => 'customer:pacific/bayview', 'status' => 'converted', 'daysAgo' => 70,
					'lines' => array(array('sku' => 'CBX-DEMO-0003', 'quantity' => 6, 'pick' => 0)),
					'order' => array('number' => 'DEMO-O-10', 'status' => 'completed', 'paid' => true, 'daysAgo' => 66)),
				array('number' => 'DEMO-Q-21', 'deal' => array('status' => 'lost', 'stage' => 'offer_sent', 'closedAfter' => 35, 'lostReason' => 'The customer went with a local joinery.'), 'by' => 'company:mediterraneo', 'for' => 'customer:mediterraneo/navigli', 'status' => 'expired', 'daysAgo' => 88,
					'lines' => array(array('sku' => 'CBX-DEMO-0005', 'quantity' => 1, 'pick' => 1), array('sku' => 'CBX-DEMO-0013', 'quantity' => 6, 'pick' => 1))),
				array('number' => 'DEMO-Q-22', 'deal' => array('stage' => 'negotiation', 'closeAfter' => 18, 'stageAfter' => 8), 'by' => 'company:rhein-main', 'for' => 'customer:rhein-main/mainz', 'status' => 'sent', 'daysAgo' => 20, 'discountPct' => 3,
					'reference' => 'Messestand Halle 4', 'lines' => array(array('sku' => 'CBX-DEMO-0006', 'quantity' => 12, 'pick' => 1), array('sku' => 'CBX-DEMO-0016', 'quantity' => 6, 'pick' => 1))),
				// The store declined a request: no prices for it.
				array('number' => 'DEMO-Q-23', 'deal' => array('status' => 'lost', 'stage' => 'qualified', 'closedAfter' => 1, 'lostReason' => 'We could not deliver to Tromsø in time.'), 'by' => 'company:nordic', 'for' => 'self', 'status' => 'declined', 'pricing' => 'on_request', 'daysAgo' => 30,
					'note' => 'Delivery to Tromsø by the end of the month?', 'storeMessage' => 'We cannot deliver to Tromsø this month - please ask again in January.',
					'lines' => array(array('sku' => 'CBX-DEMO-0002', 'quantity' => 2, 'pick' => 0))),
				// Direct: Germany with a VAT ID (intra-EU, no VAT), Switzerland (export, francs), the USA (export, dollars), Austria (VAT) with a discount.
				array('number' => 'DEMO-Q-24', 'by' => 'person:employee-22@demo-partners.example', 'for' => 'self', 'status' => 'converted', 'daysAgo' => 44,
					'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 4, 'pick' => 2), array('sku' => 'CBX-DEMO-0017', 'quantity' => 4, 'pick' => 1)),
					'order' => array('number' => 'DEMO-O-11', 'status' => 'shipped', 'paid' => true, 'daysAgo' => 40)),
				array('number' => 'DEMO-Q-25', 'by' => 'person:employee-24@demo-partners.example', 'for' => 'self', 'status' => 'converted', 'daysAgo' => 15,
					'lines' => array(array('sku' => 'CBX-DEMO-0013', 'quantity' => 5, 'pick' => 1)),
					'order' => array('number' => 'DEMO-O-12', 'status' => 'confirmed', 'paid' => true, 'daysAgo' => 12)),
				array('number' => 'DEMO-Q-26', 'by' => 'person:employee-25@demo-partners.example', 'for' => 'self', 'status' => 'sent', 'daysAgo' => 5, 'storePrice' => 0.95,
					'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 8, 'pick' => 1), array('sku' => 'CBX-DEMO-0016', 'quantity' => 8, 'pick' => 2))),
				array('number' => 'DEMO-Q-27', 'by' => 'person:employee-7@demo-partners.example', 'for' => 'self', 'status' => 'sent', 'daysAgo' => 9, 'discountPct' => 4, 'costCenter' => 'WS-100',
					'lines' => array(array('sku' => 'CBX-DEMO-0003', 'quantity' => 2, 'pick' => 1), array('sku' => 'CBX-DEMO-0015', 'quantity' => 3, 'pick' => 2))),
				// Nordwerk Anlagenbau, a machine builder, buys the B2B showcase products: control cabinets, a
				// conveyor line and a service contract - an approval waiting, orders in several states.
				array('number' => 'DEMO-Q-29', 'by' => 'person:employee-27@demo-partners.example', 'for' => 'self', 'status' => 'sent', 'daysAgo' => 2, 'costCenter' => 'PL-B',
					'reference' => 'Line 2, hall B', 'approval' => array('status' => 'pending', 'note' => 'Second conveyor line for hall B - it has to run before the line start in March.'),
					'lines' => array(array('sku' => 'CBX-DEMO-0022', 'quantity' => 2, 'pick' => 1), array('sku' => 'CBX-DEMO-0021', 'quantity' => 1, 'pick' => 0))),
				array('number' => 'DEMO-Q-30', 'by' => 'person:employee-26@demo-partners.example', 'for' => 'self', 'status' => 'converted', 'daysAgo' => 38,
					'reference' => 'Control cabinets, export order 4711', 'lines' => array(array('sku' => 'CBX-DEMO-0021', 'quantity' => 6, 'pick' => 2)),
					'order' => array('number' => 'DEMO-O-17', 'status' => 'shipped', 'paid' => true, 'daysAgo' => 33)),
				array('number' => 'DEMO-Q-31', 'by' => 'person:employee-27@demo-partners.example', 'for' => 'self', 'status' => 'converted', 'daysAgo' => 21, 'costCenter' => 'SV-01',
					'approval' => array('status' => 'approved', 'by' => 'employee-26@demo-partners.example', 'note' => 'Service contract for the presses in hall A.', 'decisionNote' => 'Approved - replaces the old contract.'),
					'lines' => array(array('sku' => 'CBX-DEMO-0023', 'quantity' => 1, 'pick' => 1)),
					'order' => array('number' => 'DEMO-O-18', 'status' => 'confirmed', 'paid' => false, 'daysAgo' => 18)),
				array('number' => 'DEMO-Q-32', 'by' => 'person:employee-27@demo-partners.example', 'for' => 'self', 'status' => 'sent', 'daysAgo' => 9, 'discountPct' => 3,
					'reference' => 'Packaging line 3', 'lines' => array(array('sku' => 'CBX-DEMO-0022', 'quantity' => 1, 'pick' => 2), array('sku' => 'CBX-DEMO-0021', 'quantity' => 2, 'pick' => 1))),
				array('number' => 'DEMO-Q-33', 'by' => 'person:employee-26@demo-partners.example', 'for' => 'self', 'status' => 'requested', 'pricing' => 'on_request', 'daysAgo' => 1,
					'note' => 'Twelve cabinets for an export order to Canada, UL 508A at 115 V - is there a project price?',
					// What the note asks for, in a combination the configurator allows: a filter fan at 115 V
					// with the UL listing, stainless 1.4301 (ships in 4 weeks like steel - with the cooling
					// unit or 1.4404 the "Standard - 4 weeks" answer would contradict the product's 6 weeks).
					'lines' => array(array('sku' => 'CBX-DEMO-0021', 'quantity' => 12, 'pick' => 0, 'answers' => array(
						'width' => '1000', 'height' => '2000', 'material' => 'V2A', 'door' => 'D1', 'protection' => 'IP55',
						'climate' => 'F', 'voltage' => '115', 'entry' => 'EG', 'plinth' => 'S', 'ul' => 'UL', 'delivery' => 'STD',
					)))),
				array('number' => 'DEMO-Q-34', 'by' => 'person:employee-26@demo-partners.example', 'for' => 'self', 'status' => 'expired', 'daysAgo' => 72,
					'lines' => array(array('sku' => 'CBX-DEMO-0022', 'quantity' => 1, 'pick' => 0))),

				// The customer group "Prices on request": the store prices it.
				array('number' => 'DEMO-Q-28', 'by' => 'person:employee-10@demo-partners.example', 'for' => 'self', 'status' => 'requested', 'pricing' => 'on_request', 'daysAgo' => 1,
					'lines' => array(array('sku' => 'CBX-DEMO-0005', 'quantity' => 1, 'pick' => 0))),
			),
			'orders' => array(
				array('number' => 'DEMO-O-03', 'by' => 'person:person-anna.berger@demo-partners.example', 'for' => 'self', 'status' => 'pending', 'paid' => false, 'daysAgo' => 0,
					'lines' => array(array('sku' => 'CBX-DEMO-0002', 'quantity' => 1, 'pick' => 0))),
				array('number' => 'DEMO-O-04', 'by' => 'person:person-tom.schmitz@demo-partners.example', 'for' => 'self', 'status' => 'shipped', 'paid' => true, 'daysAgo' => 8,
					'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 1, 'pick' => 2))),
				array('number' => 'DEMO-O-05', 'by' => 'person:person-elise.moreau@demo-partners.example', 'for' => 'self', 'status' => 'completed', 'paid' => true, 'daysAgo' => 40,
					'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 1, 'pick' => 0), array('sku' => 'CBX-DEMO-0002', 'quantity' => 1, 'pick' => 2))),
				array('number' => 'DEMO-O-06', 'by' => 'person:person-tom.schmitz@demo-partners.example', 'for' => 'self', 'status' => 'cancelled', 'paid' => false, 'daysAgo' => 22,
					'lines' => array(array('sku' => 'CBX-DEMO-0002', 'quantity' => 2, 'pick' => 1))),
				array('number' => 'DEMO-O-07', 'by' => 'person:employee-7@demo-partners.example', 'for' => 'self', 'status' => 'confirmed', 'paid' => false, 'daysAgo' => 5, 'costCenter' => 'WS-100',
					'lines' => array(array('sku' => 'CBX-DEMO-0001', 'quantity' => 1, 'pick' => 1))),
				array('number' => 'DEMO-O-13', 'by' => 'person:person-oliver.clarke@demo-partners.example', 'for' => 'self', 'status' => 'shipped', 'paid' => true, 'daysAgo' => 19,
					'lines' => array(array('sku' => 'CBX-DEMO-0013', 'quantity' => 1, 'pick' => 2), array('sku' => 'CBX-DEMO-0016', 'quantity' => 1, 'pick' => 0))),
				array('number' => 'DEMO-O-14', 'by' => 'person:person-petra.novakova@demo-partners.example', 'for' => 'self', 'status' => 'completed', 'paid' => true, 'daysAgo' => 61,
					'lines' => array(array('sku' => 'CBX-DEMO-0014', 'quantity' => 2, 'pick' => 1), array('sku' => 'CBX-DEMO-0017', 'quantity' => 1, 'pick' => 0))),
				array('number' => 'DEMO-O-15', 'by' => 'person:employee-23@demo-partners.example', 'for' => 'self', 'status' => 'confirmed', 'paid' => false, 'daysAgo' => 2,
					'lines' => array(array('sku' => 'CBX-DEMO-0015', 'quantity' => 3, 'pick' => 1))),
				array('number' => 'DEMO-O-16', 'by' => 'person:person-anna.berger@demo-partners.example', 'for' => 'self', 'status' => 'completed', 'paid' => true, 'daysAgo' => 83,
					'lines' => array(array('sku' => 'CBX-DEMO-0017', 'quantity' => 2, 'pick' => 2))),
				array('number' => 'DEMO-O-19', 'by' => 'person:employee-26@demo-partners.example', 'for' => 'self', 'status' => 'completed', 'paid' => true, 'daysAgo' => 64, 'costCenter' => 'PL-A',
					'lines' => array(array('sku' => 'CBX-DEMO-0021', 'quantity' => 2, 'pick' => 1))),
			),
		),

		// Invitations, one in every state. The links are dead on purpose: the token is thrown away.
		// state: sent | opened | accepted | expired | withdrawn. company: a key above.
		'invitations' => array(
			array('email' => 'invite-sent@demo-partners.example', 'first' => 'Florian', 'last' => 'Mayr', 'kind' => 'sales_partner', 'company' => 'alpenland', 'state' => 'sent', 'daysAgo' => 1, 'language' => 'de-DE',
				'note' => 'Welcome to the team - your sign-in for the partner area.'),
			array('email' => 'invite-opened@demo-partners.example', 'first' => 'Chiara', 'last' => 'Romano', 'kind' => 'sales_partner', 'company' => 'mediterraneo', 'state' => 'opened', 'daysAgo' => 3, 'language' => 'en-GB'),
			array('email' => 'invite-accepted@demo-partners.example', 'first' => 'Paul', 'last' => 'Winkler', 'kind' => 'direct_customer', 'company' => 'werkhaus', 'role' => 'approver', 'state' => 'accepted', 'daysAgo' => 26, 'language' => 'de-DE'),
			array('email' => 'invite-expired@demo-partners.example', 'first' => 'Greta', 'last' => 'Olsen', 'kind' => 'sales_partner', 'company' => 'nordic', 'state' => 'expired', 'daysAgo' => 21, 'language' => 'en-GB'),
			array('email' => 'invite-withdrawn@demo-partners.example', 'first' => 'Hugo', 'last' => 'Lambert', 'kind' => 'direct_customer', 'company' => 'dubois', 'role' => 'buyer', 'state' => 'withdrawn', 'daysAgo' => 14, 'language' => 'en-GB',
				'note' => 'Sent to the wrong address.'),
		),

		// What AI assistants did in the store, as the agent activity log tells it. person: the e-mail
		// of somebody above (their company is filled in); subject: 'quote:<number>' | 'order:<number>'.
		'activity' => array(
			'connection' => 'Purchasing assistant (demo)',
			'entries' => array(
				array('hoursAgo' => 30, 'person' => 'employee-9@demo-partners.example', 'tool' => 'cbx_shop_search_products', 'kind' => 'catalog', 'level' => 3, 'outcome' => 'ok', 'summary' => 'Looked for "workbench with drawers".'),
				array('hoursAgo' => 30, 'person' => 'employee-9@demo-partners.example', 'tool' => 'cbx_shop_start_configuration', 'kind' => 'configuration', 'level' => 3, 'outcome' => 'ok', 'summary' => 'Configured Workbench.', 'subjectLabel' => 'Workbench'),
				array('hoursAgo' => 29, 'person' => 'employee-9@demo-partners.example', 'tool' => 'cbx_shop_add_to_cart', 'kind' => 'cart', 'level' => 2, 'outcome' => 'ok', 'summary' => 'Put 2 x Workbench into the cart.', 'subjectLabel' => 'Workbench'),
				array('hoursAgo' => 29, 'person' => 'employee-9@demo-partners.example', 'tool' => 'cbx_shop_request_quote', 'kind' => 'quote', 'level' => 1, 'outcome' => 'ok', 'summary' => 'Raised quote DEMO-Q-09.', 'subject' => 'quote:DEMO-Q-09'),
				array('hoursAgo' => 28, 'person' => 'employee-9@demo-partners.example', 'tool' => 'cbx_shop_accept_quote', 'kind' => 'order', 'level' => 1, 'outcome' => 'parked', 'summary' => 'Wanted to order quote DEMO-Q-09 - it waits for an approval.', 'subject' => 'quote:DEMO-Q-09',
					'reason' => 'It is above what Werkhaus Schreinerei GmbH lets the buyer order per order.'),
				array('hoursAgo' => 20 * 24, 'person' => 'employee-8@demo-partners.example', 'tool' => 'cbx_shop_decide_approval', 'kind' => 'approval', 'level' => 1, 'outcome' => 'ok', 'summary' => 'Approved quote DEMO-Q-10, which became order DEMO-O-02.', 'subject' => 'order:DEMO-O-02'),
				array('hoursAgo' => 12 * 24, 'person' => 'employee-8@demo-partners.example', 'tool' => 'cbx_shop_decide_approval', 'kind' => 'approval', 'level' => 1, 'outcome' => 'ok', 'summary' => 'Declined quote DEMO-Q-11.', 'subject' => 'quote:DEMO-Q-11'),
				array('hoursAgo' => 50, 'person' => 'employee-1@demo-partners.example', 'tool' => 'cbx_shop_list_customers', 'kind' => 'customer', 'level' => 3, 'outcome' => 'ok', 'summary' => 'Read the customer list.'),
				array('hoursAgo' => 49, 'person' => 'employee-1@demo-partners.example', 'tool' => 'cbx_shop_request_quote', 'kind' => 'quote', 'level' => 1, 'outcome' => 'ok', 'summary' => 'Raised quote DEMO-Q-03 for Tischlerei Gruber.', 'subject' => 'quote:DEMO-Q-03'),
				array('hoursAgo' => 48, 'person' => 'employee-1@demo-partners.example', 'tool' => 'cbx_shop_place_order', 'kind' => 'order', 'level' => 1, 'outcome' => 'refused', 'summary' => 'Wanted to place an order without naming the customer.',
					'reason' => 'Quotes and orders of a sales partner name the customer they are for.'),
				array('hoursAgo' => 5, 'person' => 'person-anna.berger@demo-partners.example', 'tool' => 'cbx_shop_place_order', 'kind' => 'order', 'level' => 1, 'outcome' => 'ok', 'summary' => 'Placed order DEMO-O-03.', 'subject' => 'order:DEMO-O-03'),
				array('hoursAgo' => 4, 'person' => 'person-anna.berger@demo-partners.example', 'tool' => 'cbx_shop_get_order', 'kind' => 'order', 'level' => 3, 'outcome' => 'error', 'summary' => 'Could not read the order status.', 'reason' => 'The connection timed out.'),
			),
		),

		// The shared accounts of docs/testing/accounts.md, tied to their companies. The seeder never
		// makes a host user: an address the host does not know is skipped and reported.
		// role: for companies that buy for themselves. manages: the companies a back-office user
		// looks after as regional sales manager (a manager record is made for them). group: the
		// website group (or groups, as a list) of a ConfigBox role it is put into (ConfigboxSetupGroups::ROLES);
		// approvalsDefault: among the store's default approvals recipients (Settings › Approvals, row "Every
		// kind"); quotePricer: among the accounts "Who prices requested quotes" names. Both add the account
		// and keep the others, so several accounts can share a role (martin+approver decides everything).
		'accounts' => array(
			// partnerRole: employee or supervisor of a sales partner (ConfigboxCommerce2PartnerTeam). The suites'
			// partner accounts are supervisors: they see every document of their partner, as before roles.
			// ownDocuments: the partner's newest documents without a named maker become the account's own.
			array('email' => 'test-automation-partner@rovexo.com', 'company' => 'alpenland', 'partnerRole' => 'supervisor'),
			array('email' => 'test-automation-partner-quoteonly@rovexo.com', 'company' => 'nordlicht', 'partnerRole' => 'supervisor'),
			array('email' => 'test-automation-direct@rovexo.com', 'company' => 'musterbau', 'role' => 'admin'),
			// The marketing pictures' company administrator; no spec signs in as it.
			array('email' => 'test-automation-company-admin@rovexo.com', 'company' => 'nordwerk', 'role' => 'admin'),
			array('email' => 'test-automation-applicant@rovexo.com', 'request' => array('company' => 'Bergblick Innenausbau GmbH',
				'info' => array('city' => 'Innsbruck', 'country_code' => 'AT', 'application_note' => 'We fit out mountain lodges in Tyrol and would like to offer your products.'))),
			array('email' => 'test-automation-regional-manager@rovexo.com', 'manages' => array('alpenland'), 'manager' => array('first' => 'E2E', 'last' => 'Regional-Manager', 'notes' => 'E2E - Austria and Bavaria')),
			array('email' => 'martin+customer@rovexo.com'),
			array('email' => 'martin+sales-partner@rovexo.com', 'company' => 'alpenland', 'partnerRole' => 'supervisor'),
			array('email' => 'martin+sales-partner-employee@rovexo.com', 'company' => 'alpenland', 'partnerRole' => 'employee', 'ownDocuments' => array('quotes' => 4, 'orders' => 2)),
			array('email' => 'martin+direct-customer@rovexo.com', 'company' => 'rasser', 'role' => 'admin'),
			array('email' => 'martin+regional-manager@rovexo.com', 'manages' => array('nordlicht'), 'manager' => array('first' => 'Martin', 'last' => 'Regional-Manager-Test', 'notes' => 'Northern Germany')),
			array('email' => 'martin+account-approval@rovexo.com', 'group' => 'store_approvers', 'approvalsDefault' => true),
			array('email' => 'martin+quote-approval@rovexo.com', 'group' => 'pricers', 'quotePricer' => true),
			array('email' => 'martin+approver@rovexo.com', 'group' => array('store_approvers', 'pricers'), 'approvalsDefault' => true, 'quotePricer' => true),
		),
	),

	// =============================================================================================
	// SUITE - standing fixtures of the E2E suites. Read-only for specs: a spec that changes a record
	// makes its own.
	// =============================================================================================

	'suite' => array(

		'domain' => 'e2e-fixtures.example',

		'settings' => array('mode' => 'eval', 'always' => array(), 'ifUnset' => array()),

		'groups' => array(
			'visible'    => array('title' => 'E2E-Group Visible', 'fields' => array('enable_checkout_order' => 1, 'enable_see_pricing' => 1, 'enable_save_order' => 1, 'enable_request_quotation' => 1, 'b2b_mode' => 1)),
			'hidden'     => array('title' => 'E2E-Group Hidden', 'fields' => array('enable_checkout_order' => 0, 'enable_see_pricing' => 0, 'enable_save_order' => 1, 'enable_request_quotation' => 1, 'b2b_mode' => 1)),
			'quote-only' => array('title' => 'E2E-Group QuoteOnly', 'fields' => array('enable_checkout_order' => 0, 'enable_see_pricing' => 1, 'enable_save_order' => 1, 'enable_request_quotation' => 1, 'b2b_mode' => 1)),
		),

		// Fixture products are in no product list: they never show on a storefront page.
		'lists' => array(),

		'products' => array(
			array('sku' => 'CBX-E2E-FIXTURE', 'title' => 'E2E fixture product', 'package' => 'cbx-e2e-fixture.zip', 'lists' => array()),
			array('sku' => 'E2E-CASC-GH', 'title' => 'Cascade Greenhouse', 'package' => 'e2e-casc-gh.zip', 'lists' => array()),
		),

		'materials' => array(),
		'rates' => array(),

		'managers' => array(
			'e2e' => array('first' => 'E2E', 'last' => 'Manager', 'email' => 'manager@e2e-fixtures.example', 'phone' => '', 'notes' => 'E2E fixture - looks after E2E-Partner Orders GmbH'),
		),

		// Iceland and Malta: territories no demo partner has, so the fixtures add no overlap warning.
		'companies' => array(
			'orders' => array(
				'type' => 'sales_partner', 'name' => 'E2E-Partner Orders GmbH', 'code' => 'E2E-SP-1', 'city' => 'Reykjavik', 'country' => 'IS',
				'contact' => array('E2E', 'Orders'), 'manager' => 'e2e', 'group' => 'visible', 'territories' => array(array('IS', '')),
				'people' => array(array('first' => 'E2E', 'last' => 'Seller', 'email' => 'seller@e2e-fixtures.example')),
				'customers' => array(
					'customer' => array('name' => 'E2E-Customer Nordur ehf.', 'email' => 'customer@e2e-fixtures.example', 'city' => 'Akureyri', 'postal' => '600', 'country' => 'IS', 'region' => '', 'street' => 'Hafnarstraeti 1'),
				),
			),
			'quote-only' => array(
				'type' => 'sales_partner', 'name' => 'E2E-Partner QuoteOnly GmbH', 'code' => 'E2E-SP-2', 'city' => 'Valletta', 'country' => 'MT',
				'contact' => array('E2E', 'QuoteOnly'), 'manager' => '', 'group' => 'quote-only', 'mayPlaceOrders' => false, 'pricing' => 'on_request', 'territories' => array(array('MT', '')),
			),
			'direct' => array(
				'type' => 'direct_customer', 'name' => 'E2E-Direct GmbH', 'city' => 'Wien', 'country' => 'AT', 'contact' => array('E2E', 'Admin'), 'group' => 'visible',
				'people' => array(
					array('first' => 'E2E', 'last' => 'Admin', 'email' => 'admin@e2e-fixtures.example', 'role' => 'admin'),
					array('first' => 'E2E', 'last' => 'Approver', 'email' => 'approver@e2e-fixtures.example', 'role' => 'approver'),
					array('first' => 'E2E', 'last' => 'Buyer', 'email' => 'buyer@e2e-fixtures.example', 'role' => 'buyer', 'limit' => 500, 'limitMonth' => 2000),
				),
				'address' => array('street' => 'Teststrasse 1', 'postal' => '1010', 'region' => 'AT-9'),
			),
		),

		'persons' => array(),
		'requests' => array(
			array('first' => 'E2E', 'last' => 'Applicant', 'email' => 'applicant@e2e-fixtures.example', 'company' => 'E2E-Applicant Works GmbH',
				'info' => array('city' => 'Graz', 'country_code' => 'AT', 'application_note' => 'E2E fixture - a request that waits.')),
		),

		'history' => null,

		// The fixture product has one priced question, so the lines add up without a calculation.
		'documents' => array(
			'quotePrefix' => 'E2E-Q-',
			'orderPrefix' => 'E2E-O-',
			'quotes' => array(
				array('number' => 'E2E-Q-0001', 'by' => 'company:orders', 'for' => 'customer:orders/customer', 'status' => 'sent', 'daysAgo' => 2,
					'lines' => array(array('sku' => 'CBX-E2E-FIXTURE', 'quantity' => 2, 'pick' => 0))),
				array('number' => 'E2E-Q-0002', 'by' => 'company:orders', 'for' => 'customer:orders/customer', 'status' => 'converted', 'daysAgo' => 10,
					'lines' => array(array('sku' => 'CBX-E2E-FIXTURE', 'quantity' => 1, 'pick' => 1)),
					'order' => array('number' => 'E2E-O-0001', 'status' => 'confirmed', 'paid' => true, 'daysAgo' => 9)),
				array('number' => 'E2E-Q-0003', 'by' => 'company:quote-only', 'for' => 'self', 'status' => 'requested', 'pricing' => 'on_request', 'daysAgo' => 1,
					'lines' => array(array('sku' => 'CBX-E2E-FIXTURE', 'quantity' => 3, 'pick' => 0))),
				array('number' => 'E2E-Q-0004', 'by' => 'person:buyer@e2e-fixtures.example', 'for' => 'self', 'status' => 'sent', 'daysAgo' => 1,
					'approval' => array('status' => 'pending', 'note' => 'E2E fixture - above the buyer limit.'),
					'lines' => array(array('sku' => 'CBX-E2E-FIXTURE', 'quantity' => 8, 'pick' => 0))),
			),
			'orders' => array(
				array('number' => 'E2E-O-0002', 'by' => 'person:admin@e2e-fixtures.example', 'for' => 'self', 'status' => 'pending', 'paid' => false, 'daysAgo' => 0,
					'lines' => array(array('sku' => 'CBX-E2E-FIXTURE', 'quantity' => 1, 'pick' => 0))),
			),
		),

		'invitations' => array(
			array('email' => 'invite-sent@e2e-fixtures.example', 'first' => 'E2E', 'last' => 'Invited', 'kind' => 'sales_partner', 'company' => 'orders', 'state' => 'sent', 'daysAgo' => 0, 'language' => 'en-GB'),
			array('email' => 'invite-withdrawn@e2e-fixtures.example', 'first' => 'E2E', 'last' => 'Withdrawn', 'kind' => 'direct_customer', 'company' => 'direct', 'role' => 'buyer', 'state' => 'withdrawn', 'daysAgo' => 5, 'language' => 'en-GB'),
		),

		'activity' => array(
			'connection' => 'E2E fixture assistant',
			'entries' => array(
				array('hoursAgo' => 26, 'person' => 'buyer@e2e-fixtures.example', 'tool' => 'cbx_shop_request_quote', 'kind' => 'quote', 'level' => 1, 'outcome' => 'ok', 'summary' => 'Raised quote E2E-Q-0004.', 'subject' => 'quote:E2E-Q-0004'),
				array('hoursAgo' => 25, 'person' => 'buyer@e2e-fixtures.example', 'tool' => 'cbx_shop_accept_quote', 'kind' => 'order', 'level' => 1, 'outcome' => 'parked', 'summary' => 'Wanted to order quote E2E-Q-0004 - it waits for an approval.', 'subject' => 'quote:E2E-Q-0004'),
			),
		),

		'accounts' => array(),
	),

);
