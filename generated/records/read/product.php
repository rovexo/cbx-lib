<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     ConfigboxModelProducts::getPropertyDefinitions()
 * Table:      #__configbox_products
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * ConfigboxModelProducts, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__configbox_products record, as returned by
 * ConfigboxModelProducts::getRecord() and ::getRecords().
 *
 * getRecord() and getRecords() HYDRATE into this class (KenedoModel::hydrateRecord()); it
 * extends stdClass so dynamic properties stay allowed and consumers keep their loose ways.
 * It holds shape only - no methods, no logic, ever (see the type-generation docs).
 * Numeric columns arrive as real ints and floats - KenedoModel::castRecordValues() converts
 * them on read. Everything else is a string; the column type each field maps to is noted.
 *
 * THIS IS THE IN-PROCESS SHAPE, NOT THE API RESPONSE. The API projects a record before
 * answering (ConfigboxApiRecord::project): translatables become a language map and lose the
 * flat <field>_<languageTag> keys below, and writeOnly fields are dropped. What a client
 * receives is generated/schemas/read/product.json.
 *
 * @property string   $ai_agent_advice                            AI assistant advice — Free-text guidance for an AI assistant configuring this product, surfaced in the storefront MCP tools as `aiAdvice`. For what is specific to THIS product and not derivable from its questions and rules - a sensible order to ask in, which answers usually decide the rest, a constraint the rules cannot express, vocabulary a customer is likely to use. Empty for most products; the generic advice about how a configurator behaves is already given to assistants. [text NOT NULL]
 * @property float    $baseprice                                  Base price — Starting price of the configuration before any answer or calculation adds to it, in the store's base currency and net of tax. [decimal(20,4) unsigned NOT NULL; platforms: joomla, standalone, wordpress]
 * @property string   $baseprice_overrides                        Base price overrides — Per customer-group base prices, as a JSON array. Empty is `[]`, never an empty string - a blank here is what once produced a 500 on the product list. [text NOT NULL; logical: json; platforms: joomla, standalone, wordpress]
 * @property float    $baseprice_recurring                        Recurring base price — Starting recurring (subscription) price. Only used when `use_recurring_pricing` is set. [decimal(20,4) unsigned NOT NULL; platforms: joomla, standalone, wordpress]
 * @property string   $baseprice_recurring_overrides              Recurring base price overrides — Per customer-group recurring base prices, as a JSON array. Empty is `[]`, never an empty string. [text NOT NULL; logical: json; platforms: joomla, standalone, wordpress]
 * @property float    $baseweight                                 Base weight — Weight of the configuration before any answer adds to it, in the store's weight unit. [decimal(20,4) unsigned NOT NULL; platforms: joomla, standalone, wordpress; default differs on magento2: 0]
 * @property int      $bom_revision                               Materials list revision — Read-only. Incremented by every change to the product's rows, groups or references; frozen onto order lines. [int NOT NULL]
 * @property string   $bom_status                                 Materials list status — `draft` (the list is being built and is not frozen onto orders) or `active` (every order line of this product gets its resolved materials). [varchar(20) NOT NULL; logical: enum]
 * @property ?string  $brand                                      Brand — Brand or manufacturer name. [varchar(255) NULL]
 * @property string   $configuration_code_pattern                 Configuration code pattern — A pattern with placeholders in braces naming the product's questions by internal name - `WB-{frame}-{width}` - filled from the chosen answers' SKUs (or the typed value) into a readable configuration code. Empty for none. The code is carried as the `configuration_code` attribute of every resolved and frozen materials line. [varchar(255) NOT NULL]
 * @property string   $custom_price_text                          Custom Price Text — A custom text to display instead of the base price, e.g. 100-600 Euro. Use %s as placeholder for the price or use [100] to change 100 in the current currency. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; platforms: joomla, standalone, wordpress]
 * @property string   $custom_price_text_de_DE                    derived; de-DE text of `custom_price_text`
 * @property string   $custom_price_text_en_US                    derived; en-US text of `custom_price_text`
 * @property string   $custom_price_text_recurring                Custom Price Text Recurring Price — A custom text to display instead of the base price, e.g. 100-600 Euro. Use %s as placeholder for the price or use [100] to change 100 in the current currency. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; platforms: joomla, standalone, wordpress]
 * @property string   $custom_price_text_recurring_de_DE          derived; de-DE text of `custom_price_text_recurring`
 * @property string   $custom_price_text_recurring_en_US          derived; en-US text of `custom_price_text_recurring`
 * @property string   $description                                Description — Rich text shown on the product's own page. Accepts HTML. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; platforms: joomla, standalone, wordpress]
 * @property string   $description_de_DE                          derived; de-DE text of `description`
 * @property string   $description_en_US                          derived; en-US text of `description`
 * @property ?int     $dispatch_time                              Dispatch time — Delivery lead time shown to customers, as free text. Display only; it does not affect any calculation. [int unsigned NULL; platforms: joomla, standalone, wordpress]
 * @property ?string  $eclass_code                                ECLASS code — Classification code in the ECLASS standard, e.g. 21-01-04-90. [varchar(255) NULL]
 * @property string   $enable_reviews                             Reviews — Whether customer reviews are shown and accepted for this product. [varchar(50) NOT NULL; logical: enum; platforms: joomla, standalone, wordpress]
 * @property string   $external_reviews_id                        External reviews id — Identifier used by a third-party review provider to match this product. [varchar(255) NOT NULL; platforms: joomla, standalone, wordpress; applies when enable_reviews in [1, 2]]
 * @property ?string  $gtin                                       GTIN — Global Trade Item Number (EAN/UPC), 8 to 14 digits. Published in the catalogue and in the product page's structured data. [varchar(255) NULL]
 * @property int      $id                                         ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string   $label                                      URL segment — The product's slug in storefront URLs. Generated from the title when left empty; must be unique. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; platforms: joomla, standalone, wordpress]
 * @property string   $label_de_DE                                derived; de-DE text of `label`
 * @property string   $label_en_US                                derived; en-US text of `label`
 * @property ?string  $layoutname                                 Layout — Template override used to render this product's configurator. Empty uses the store default. [varchar(100) NULL; platforms: joomla, standalone, wordpress; applies when product_details_page_type in [configbox_page]]
 * @property string   $longdescription                            Long description — Secondary rich text for a product detail pane. Accepts HTML. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; platforms: joomla, standalone, wordpress; applies when product_details_page_type in [configbox_page]]
 * @property string   $longdescription_de_DE                      derived; de-DE text of `longdescription`
 * @property string   $longdescription_en_US                      derived; en-US text of `longdescription`
 * @property ?string  $mpn                                        Manufacturer part number — The manufacturer's own part number, where it differs from the SKU. [varchar(255) NULL]
 * @property ?string  $order_unit                                 Order unit — Unit of measure as a UN/ECE Recommendation 20 code (C62 = piece). Empty means piece. [varchar(255) NULL]
 * @property string   $page_nav_block_on_missing_selections       Block Navigation if selections are missing. — Choose yes to force the customer to make all required selections before moving to the next page. Adding to the cart is always blocked until all selections are made. [varchar(50) NOT NULL; logical: enum; platforms: joomla, standalone, wordpress; default differs on magento2: 0]
 * @property string   $page_nav_cart_button_last_page_only        Show cart button only on last page — When you choose yes, the add-to-cart button shows only on the last page. Otherwise it will show on all pages. [varchar(50) NOT NULL; logical: enum; platforms: joomla, standalone, wordpress; default differs on magento2: 0; applies when page_nav_show_buttons in [1, 2]]
 * @property string   $page_nav_show_buttons                      Show page navigation with next and previous buttons — Choose yes to show next and previous buttons below the page questions. [varchar(50) NOT NULL; logical: enum; platforms: joomla, standalone, wordpress; default differs on magento2: 0]
 * @property string   $page_nav_show_tabs                         Show page navigation using tabs — Choose yes to show page tabs above the page questions. [varchar(50) NOT NULL; logical: enum]
 * @property ?float   $partner_commission_percent                 Sales partner commission — Commission a sales partner earns on this product, as a percentage of its net value. Empty = the partner's or the store's percentage applies. A sales-partner-product row wins over this. [decimal(5,2) NULL]
 * @property ?float   $partner_overage_percent                    Sales partner overage share — The share of the overage (what a partner sells for above the store's price) a sales partner keeps on this product, as a percentage. Empty = the partner's or the store's percentage applies. [decimal(5,2) NULL]
 * @property string   $pm_recurring_expand_categories             Expand Configurator Pages — Whether the page groups in the overview of the recurring prices start opened. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_recurring_show_cart_button              Show cart button — Whether the overview of the recurring prices carries its own add-to-cart button. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum; platforms: joomla, standalone, wordpress; default differs on magento2: 0]
 * @property string   $pm_recurring_show_categories               Show Configurator Pages — Whether the overview of the recurring prices groups its lines by configurator page. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_recurring_show_overview                 Show overview — Whether the configurator page shows the price overview of the recurring prices at all. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_recurring_show_prices                   Show Prices — Whether the overview of the recurring prices shows prices, or only lists what was selected. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_recurring_show_questionprices           Show question prices — Whether the overview of the recurring prices shows a price per question. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_recurring_show_questions                Show questions — Whether the overview of the recurring prices names the question of each selection. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_recurring_show_taxes                    Show taxes — Whether the overview of the recurring prices shows the tax lines. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_regular_expand_categories               Expand Configurator Pages — Whether the page groups in the overview of the one-off (regular) prices start opened. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_regular_show_cart_button                Show cart button — Whether the overview of the one-off (regular) prices carries its own add-to-cart button. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum; platforms: joomla, standalone, wordpress; default differs on magento2: 0]
 * @property string   $pm_regular_show_categories                 Show Configurator Pages — Whether the overview of the one-off (regular) prices groups its lines by configurator page. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_regular_show_overview                   Show overview — Whether the configurator page shows the price overview of the one-off (regular) prices at all. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_regular_show_prices                     Show Prices — Whether the overview of the one-off (regular) prices shows prices, or only lists what was selected. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_regular_show_questionprices             Show question prices — Whether the overview of the one-off (regular) prices shows a price per question. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_regular_show_questions                  Show questions — Whether the overview of the one-off (regular) prices names the question of each selection. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_regular_show_taxes                      Show taxes — Whether the overview of the one-off (regular) prices shows the tax lines. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_show_delivery_options                   Show delivery option — Whether the price overview on the configurator page shows the delivery (shipping) line. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_show_net_in_b2c                         Show net in B2C mode — Whether the price overview shows net amounts as well in a store that shows gross prices (B2C mode). This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_show_payment_options                    Show payment option — Whether the price overview shows the payment line. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name. [varchar(50) NOT NULL; logical: enum]
 * @property string   $pm_show_regular_first                      Overview shown first — Which of the two selection overviews (one-off and recurring prices) comes first on configurator pages: 1 one-off, 0 recurring, 2 the shop-wide setting. Only relevant when `use_recurring_pricing` is set. [varchar(50) NOT NULL; logical: enum; applies when use_recurring_pricing in [1]]
 * @property string   $pricelabel                                 Price Label — Use this text to explain the purpose of the price. E.g. Setup cost, downpayment etc. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; platforms: joomla, standalone, wordpress; applies when use_recurring_pricing in [1]]
 * @property string   $pricelabel_de_DE                           derived; de-DE text of `pricelabel`
 * @property string   $pricelabel_en_US                           derived; en-US text of `pricelabel`
 * @property string   $pricelabel_recurring                       Price Label Recurring — Use this text to explain the purpose of the price. E.g. Setup cost, downpayment etc. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; platforms: joomla, standalone, wordpress]
 * @property string   $pricelabel_recurring_de_DE                 derived; de-DE text of `pricelabel_recurring`
 * @property string   $pricelabel_recurring_en_US                 derived; en-US text of `pricelabel_recurring`
 * @property string   $prod_image                                 Product image — Image shown in product lists and on the product page. Unrelated to the configurator visualisation - that uses `visualization_base_image`. [varchar(255) NOT NULL; platforms: joomla, standalone, wordpress]
 * @property string   $prod_image_href                            derived; URL of `prod_image`, '' when unset
 * @property string   $prod_image_path                            derived; filesystem path of `prod_image`, '' when unset
 * @property string   $product_custom_1                           Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox; readable as `product_custom_1`. [text NOT NULL]
 * @property string   $product_custom_2                           Custom field 2 — Free-text slot for integrations. Readable as `product_custom_2`. [text NOT NULL]
 * @property string   $product_custom_3                           Custom field 3 — Free-text slot for integrations. Readable as `product_custom_3`. [text NOT NULL]
 * @property string   $product_custom_4                           Custom field 4 — Free-text slot for integrations. Readable as `product_custom_4`. [text NOT NULL]
 * @property string   $product_custom_5                           Custom Field 5 — You can access this field with the key product_custom_5. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string   $product_custom_5_de_DE                     derived; de-DE text of `product_custom_5`
 * @property string   $product_custom_5_en_US                     derived; en-US text of `product_custom_5`
 * @property string   $product_custom_6                           Custom Field 6 — You can access this field with the key product_custom_6. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string   $product_custom_6_de_DE                     derived; de-DE text of `product_custom_6`
 * @property string   $product_custom_6_en_US                     derived; en-US text of `product_custom_6`
 * @property string   $product_detail_panes_in_configurator_steps Show product detail panes in configurator pages — See the section product detail panes below. [varchar(1) NOT NULL; logical: boolean; platforms: joomla, standalone, wordpress]
 * @property string   $product_detail_panes_in_product_pages      Show product detail panes in product pages — See the section product detail panes below. [varchar(1) NOT NULL; logical: boolean; platforms: joomla, standalone, wordpress; applies when product_details_page_type in [configbox_page]]
 * @property string   $product_detail_panes_method                Product panes display method — Choose the way the product detail panes should be displayed. [varchar(50) NOT NULL; logical: enum; platforms: joomla, standalone, wordpress]
 * @property string   $product_details_page_type                  Details page — Which kind of product detail page is rendered before the configurator, if any. [varchar(50) NOT NULL; logical: enum; platforms: joomla, standalone, wordpress]
 * @property string   $product_details_url                        Details URL — External URL used when the details page type points elsewhere. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; platforms: joomla, standalone, wordpress; applies when product_details_page_type in [cms_page]]
 * @property string   $product_details_url_de_DE                  derived; de-DE text of `product_details_url`
 * @property string   $product_details_url_en_US                  derived; en-US text of `product_details_url`
 * @property string[] $product_list_ids                           In which product lists do you want to show this product? — Manage product lists in the menu to the left. [derived array of assigned ids, from the xref table; references product-list; platforms: joomla, standalone, wordpress]
 * @property string   $published                                  Published — Whether the product is live. An unpublished product stays readable through the API but cannot be configured or bought. [varchar(1) NOT NULL; logical: boolean; platforms: joomla, standalone, wordpress]
 * @property string   $recurring_interval                         Recurring Interval — The interval recurring prices are due. E.g. 'monthly'. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; platforms: joomla, standalone, wordpress]
 * @property string   $recurring_interval_de_DE                   derived; de-DE text of `recurring_interval`
 * @property string   $recurring_interval_en_US                   derived; en-US text of `recurring_interval`
 * @property string   $shapediver_model_data                      ShapeDiver model — Configuration payload identifying the ShapeDiver model to load. Only used when `visualization_type` is `shapediver`. [text NOT NULL; form-required; applies when visualization_type in [shapediver]]
 * @property string   $show_buy_button                            Show buy button — Whether the configurator offers an add-to-cart action. Off makes the product configurable but not purchasable - the usual setting for a quote-only product. [varchar(1) NOT NULL; logical: boolean; platforms: joomla, standalone, wordpress]
 * @property string   $show_product_details_button                Show a product details button on product list page? — Be sure to make appropriate settings at Display on Product detail pages. [varchar(1) NOT NULL; logical: boolean; platforms: joomla, standalone, wordpress]
 * @property string   $sku                                        SKU — Stock keeping unit for the product. Carried onto order lines, so it is what an ERP or fulfilment integration matches on. [varchar(255) NOT NULL; platforms: joomla, standalone, wordpress; default differs on magento2: 0]
 * @property ?int     $taxclass_id                                Tax class — Tax class applied to the one-off total. [int unsigned NULL; references tax-class; platforms: joomla, standalone, wordpress]
 * @property ?string  $taxclass_id_display_value                  derived; display value of the referenced record, NULL when unset
 * @property ?int     $taxclass_recurring_id                      Recurring tax class — Tax class applied to the recurring total, which may differ from the one-off rate. [int unsigned NULL; references tax-class; platforms: joomla, standalone, wordpress]
 * @property ?string  $taxclass_recurring_id_display_value        derived; display value of the referenced record, NULL when unset
 * @property string   $title                                      Title — The product name as customers read it, in listings, the configurator and summaries. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string   $title_de_DE                                derived; de-DE text of `title`
 * @property string   $title_en_US                                derived; en-US text of `title`
 * @property ?string  $unspsc_code                                UNSPSC code — Classification code in the UNSPSC standard, eight digits. [varchar(255) NULL]
 * @property string   $use_recurring_pricing                      Recurring pricing — Whether this product carries a second, recurring total alongside the one-off one. Off makes every `*_recurring` field inert. [varchar(1) NOT NULL; logical: boolean; platforms: joomla, standalone, wordpress]
 * @property string   $visualization_base_image                   Base image — Bottom layer of a `composite` visualisation, over which the selected answers' images are stacked. Ignored for the other visualisation types. The record also carries read-only `visualization_base_image_href` and `visualization_base_image_path`. [varchar(255) NOT NULL; applies when visualization_type in [composite]]
 * @property string   $visualization_base_image_href              derived; URL of `visualization_base_image`, '' when unset
 * @property string   $visualization_base_image_path              derived; filesystem path of `visualization_base_image`, '' when unset
 * @property string   $visualization_type                         Visualisation — Which viewer the configurator renders beside the questions. `none` shows no visualisation; `composite` stacks the selected answers' images over `visualization_base_image`, ordered by each answer's `visualization_stacking`; `shapediver` embeds a live 3D model driven by the questions flagged `is_shapediver_control`. [varchar(50) NOT NULL; logical: enum]
 * @property float    $was_price                                  Reference price — Struck-through price shown beside the total to indicate a reduction. Display only; never enters a total. [decimal(20,4) NOT NULL; platforms: joomla, standalone, wordpress]
 * @property float    $was_price_recurring                        Recurring reference price — Struck-through recurring price. Display only; never enters a total. [decimal(20,4) NOT NULL; platforms: joomla, standalone, wordpress]
 */
class ConfigboxRecordProduct extends stdClass {}
