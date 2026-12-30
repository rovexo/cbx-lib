<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\ProductsModel::getPropertyDefinitions()
 * Table:      #__cbx_products
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\ProductsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_products record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\ProductsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordProduct.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $ai_agent_advice                            AI assistant advice — Free-text guidance for an AI assistant configuring this product, surfaced in the storefront MCP tools as `aiAdvice`. For what is specific to THIS product and not derivable from its questions and rules - a sensible order to ask in, which answers usually decide the rest, a constraint the rules cannot express, vocabulary a customer is likely to use. Empty for most products; the generic advice about how a configurator behaves is already given to assistants.
 * @property float|string    $baseprice                                  Base price — Starting price of the configuration before any answer or calculation adds to it, in the store's base currency and net of tax.
 * @property string          $baseprice_overrides                        Base price overrides — Per customer-group base prices, as a JSON array. Empty is `[]`, never an empty string - a blank here is what once produced a 500 on the product list. JSON document as a STRING - assign the serialised form, not the array.
 * @property float|string    $baseprice_recurring                        Recurring base price — Starting recurring (subscription) price. Only used when `use_recurring_pricing` is set.
 * @property string          $baseprice_recurring_overrides              Recurring base price overrides — Per customer-group recurring base prices, as a JSON array. Empty is `[]`, never an empty string. JSON document as a STRING - assign the serialised form, not the array.
 * @property float|string    $baseweight                                 Base weight — Weight of the configuration before any answer adds to it, in the store's weight unit.
 * @property int|string      $bom_revision                               Materials list revision — Read-only. Incremented by every change to the product's rows, groups or references; frozen onto order lines.
 * @property string          $bom_status                                 Materials list status — `draft` (the list is being built and is not frozen onto orders) or `active` (every order line of this product gets its resolved materials).
 * @property string          $brand                                      Brand — Brand or manufacturer name.
 * @property string          $configuration_code_generator               Configuration code generator — What makes the product's configuration code: `none`, `pattern` (from `configuration_code_pattern`), `automatic` (the product's SKU and the chosen answers' SKUs, joined by `csetting_automatic_separator`) or the key of a generator this store added in its customization folder. Its settings are written as fields `csetting_<generator>_<setting>`. Giving a product without a generator its first pattern sets `pattern`.
 * @property string          $configuration_code_pattern                 Configuration code pattern — For the generator `pattern`: a text with placeholders in braces naming the product's questions by internal name - `WB-{frame}-{width}` - filled from the chosen answers' SKUs (or the typed value) into a readable configuration code.
 * @property string|null     $custom_price_text_de_DE                    de-DE text of `custom_price_text`; NULL when the request did not carry it
 * @property string|null     $custom_price_text_en_GB                    en-GB text of `custom_price_text`; NULL when the request did not carry it
 * @property string|null     $custom_price_text_recurring_de_DE          de-DE text of `custom_price_text_recurring`; NULL when the request did not carry it
 * @property string|null     $custom_price_text_recurring_en_GB          en-GB text of `custom_price_text_recurring`; NULL when the request did not carry it
 * @property int|string|null $customs_origin_country                     Made in — ID of the country the product is made in. Goes on the customs papers.
 * @property string          $customs_tariff_number                      Customs tariff number — The HS or tariff number of the product, digits only. Goes on the customs papers of parcels that leave the customs area.
 * @property string|null     $description_de_DE                          de-DE text of `description`; NULL when the request did not carry it
 * @property string|null     $description_en_GB                          en-GB text of `description`; NULL when the request did not carry it
 * @property int|string      $dispatch_time                              Dispatch time — Delivery lead time shown to customers, as free text. Display only; it does not affect any calculation.
 * @property string          $eclass_code                                ECLASS code — Classification code in the ECLASS standard, e.g. 21-01-04-90.
 * @property string          $enable_reviews                             Reviews — Whether customer reviews are shown and accepted for this product.
 * @property string          $external_reviews_id                        External reviews id — Identifier used by a third-party review provider to match this product.
 * @property string          $gallery_ratio                              Gallery picture shape — The aspect ratio of the product page slideshow's picture boxes and small pictures: `4-3` (the default), `3-2`, `16-9` or `1-1`. A picture of another shape is trimmed to fill the box; the large view in the dialog shows it whole. Presentation only.
 * @property string          $gtin                                       GTIN — Global Trade Item Number (EAN/UPC), 8 to 14 digits. Published in the catalogue and in the product page's structured data.
 * @property int|string      $id                                         Identifies the record on an update; empty or absent on a create.
 * @property string|null     $label_de_DE                                de-DE text of `label`; NULL when the request did not carry it
 * @property string|null     $label_en_GB                                en-GB text of `label`; NULL when the request did not carry it
 * @property string          $layoutname                                 Layout — Template override used to render this product's configurator. Empty uses the store default.
 * @property string|null     $longdescription_de_DE                      de-DE text of `longdescription`; NULL when the request did not carry it
 * @property string|null     $longdescription_en_GB                      en-GB text of `longdescription`; NULL when the request did not carry it
 * @property string          $made_to_spec                               Made to specification — Whether the product is made to the customer's specification or clearly personalised, so the consumer's right of withdrawal does not apply (Art. 16(c) Directive 2011/83/EU): 1 = yes, 0 = no, 2 = follow the store setting `made_to_spec_default`. The checkout shows a notice for such products and the withdrawal button leaves them out.
 * @property string          $mpn                                        Manufacturer part number — The manufacturer's own part number, where it differs from the SKU.
 * @property string          $order_unit                                 Order unit — Unit of measure as a UN/ECE Recommendation 20 code (C62 = piece). Empty means piece.
 * @property array           $page_layout                                Configurator page layout — Where the product picture (`visualization`), the selections overview (`overview`) and the questions (`configurator`) go on the configurator page, per screen size: a preset by name, or `custom` with `desktop`, `tablet` and `phone`. `{"preset":"default"}` uses the store's default (settings `page_layout`). Normalised on write: the questions are always visible, each block appears once, a left column width outside 3-9 becomes 7. A block hidden at every size is not rendered. Not used on Magento. A shape the property declares - see the JSON schema.
 * @property string          $page_nav_block_on_missing_selections       Block Navigation if selections are missing. — Choose yes to force the customer to make all required selections before moving to the next page. Adding to the cart is always blocked until all selections are made.
 * @property string          $page_nav_cart_button_last_page_only        Show cart button only on last page — When you choose yes, the add-to-cart button shows only on the last page. Otherwise it will show on all pages.
 * @property string          $page_nav_show_buttons                      Show page navigation with next and previous buttons — Choose yes to show next and previous buttons below the page questions.
 * @property string          $page_nav_show_tabs                         Show page navigation using tabs — Choose yes to show page tabs above the page questions.
 * @property float|string    $parcel_padding                             Packaging on each side — Thickness of the packaging on every side of a parcel, in the store's length unit. Added twice to each side.
 * @property int|string      $parcel_pieces                              Pieces per parcel — How many pieces go into one parcel. The ordered quantity is split by it; pieces are stacked on their shortest side.
 * @property float|string    $parcel_weight                              Weight of the packaging — What the packaging of one parcel weighs, in the store's weight unit.
 * @property float|string    $partner_commission_percent                 Sales partner commission — Commission a sales partner earns on this product, as a percentage of its net value. Empty = the partner's or the store's percentage applies. A sales-partner-product row wins over this.
 * @property float|string    $partner_overage_percent                    Sales partner overage share — The share of the overage (what a partner sells for above the store's price) a sales partner keeps on this product, as a percentage. Empty = the partner's or the store's percentage applies.
 * @property string          $pm_recurring_expand_categories             Expand Configurator Pages — Whether the page groups in the overview of the recurring prices start opened. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_recurring_show_categories               Show Configurator Pages — Whether the overview of the recurring prices groups its lines by configurator page. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_recurring_show_overview                 Show overview — Whether the configurator page shows the price overview of the recurring prices at all. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_recurring_show_prices                   Show Prices — Whether customers see the recurring prices of the product: on the product and configurator pages, in the cart, in the assistant and in the storefront API. Off: none of them names a figure. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_recurring_show_questionprices           Show question prices — Whether customers see what each question and answer adds to the recurring price, and each configurator page's subtotal of it: in the overview, on the answers, in the cart and in the storefront API. Off: the product's price and total stay. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_recurring_show_questions                Show questions — Whether the overview of the recurring prices names the question of each selection. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_recurring_show_taxes                    Show taxes — Whether the overview of the recurring prices shows the tax lines. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_regular_expand_categories               Expand Configurator Pages — Whether the page groups in the overview of the one-off (regular) prices start opened. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_regular_show_categories                 Show Configurator Pages — Whether the overview of the one-off (regular) prices groups its lines by configurator page. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_regular_show_overview                   Show overview — Whether the configurator page shows the price overview of the one-off (regular) prices at all. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_regular_show_prices                     Show Prices — Whether customers see the one-off (regular) prices of the product: on the product and configurator pages, in the cart, in the assistant and in the storefront API. Off: none of them names a figure and the cart has no total; the product can then be quoted, not ordered. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_regular_show_questionprices             Show question prices — Whether customers see what each question and answer adds to the one-off (regular) price, and each configurator page's subtotal of it: in the overview, on the answers, in the cart and in the storefront API. Off: the product's price and total stay. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_regular_show_questions                  Show questions — Whether the overview of the one-off (regular) prices names the question of each selection. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_regular_show_taxes                      Show taxes — Whether the overview of the one-off (regular) prices shows the tax lines. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_show_delivery_options                   Show delivery option — Whether the price overview on the configurator page shows the delivery (shipping) line. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_show_net_in_b2c                         Show net in B2C mode — Whether the price overview shows net amounts as well in a store that shows gross prices (B2C mode). This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_show_payment_options                    Show payment option — Whether the price overview shows the payment line. This product's own choice: 1 = yes, 0 = no, 2 = follow the store's setting of the same name.
 * @property string          $pm_show_regular_first                      Overview shown first — Which of the two selection overviews (one-off and recurring prices) comes first on configurator pages: 1 one-off, 0 recurring, 2 the shop-wide setting. Only relevant when `use_recurring_pricing` is set.
 * @property string|null     $pricelabel_de_DE                           de-DE text of `pricelabel`; NULL when the request did not carry it
 * @property string|null     $pricelabel_en_GB                           en-GB text of `pricelabel`; NULL when the request did not carry it
 * @property string|null     $pricelabel_recurring_de_DE                 de-DE text of `pricelabel_recurring`; NULL when the request did not carry it
 * @property string|null     $pricelabel_recurring_en_GB                 en-GB text of `pricelabel_recurring`; NULL when the request did not carry it
 * @property string          $prod_image                                 Product image — Image shown in product lists and on the product page. Unrelated to the configurator visualisation - that uses `visualization_base_image`. Server-set: replaced with the stored filename, or with the uploaded file's name on save.
 * @property string          $product_custom_1                           Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox; readable as `product_custom_1`.
 * @property string          $product_custom_2                           Custom field 2 — Free-text slot for integrations. Readable as `product_custom_2`.
 * @property string          $product_custom_3                           Custom field 3 — Free-text slot for integrations. Readable as `product_custom_3`.
 * @property string          $product_custom_4                           Custom field 4 — Free-text slot for integrations. Readable as `product_custom_4`.
 * @property string|null     $product_custom_5_de_DE                     de-DE text of `product_custom_5`; NULL when the request did not carry it
 * @property string|null     $product_custom_5_en_GB                     en-GB text of `product_custom_5`; NULL when the request did not carry it
 * @property string|null     $product_custom_6_de_DE                     de-DE text of `product_custom_6`; NULL when the request did not carry it
 * @property string|null     $product_custom_6_en_GB                     en-GB text of `product_custom_6`; NULL when the request did not carry it
 * @property bool|string     $product_detail_panes_in_configurator_steps Show product detail panes in configurator pages — See the section product detail panes below.
 * @property bool|string     $product_detail_panes_in_product_pages      Show product detail panes in product pages — See the section product detail panes below.
 * @property string          $product_detail_panes_method                Product panes display method — Choose the way the product detail panes should be displayed.
 * @property string          $product_details_page_type                  Details page — Which kind of product detail page is rendered before the configurator, if any.
 * @property string|null     $product_details_url_de_DE                  de-DE text of `product_details_url`; NULL when the request did not carry it
 * @property string|null     $product_details_url_en_GB                  en-GB text of `product_details_url`; NULL when the request did not carry it
 * @property array           $product_list_ids                           In which product lists do you want to show this product? — Manage product lists in the menu to the left. Array of referenced ids.
 * @property bool|string     $published                                  Published — Whether the product is live. An unpublished product stays readable through the API but cannot be configured or bought.
 * @property string|null     $recurring_interval_de_DE                   de-DE text of `recurring_interval`; NULL when the request did not carry it
 * @property string|null     $recurring_interval_en_GB                   en-GB text of `recurring_interval`; NULL when the request did not carry it
 * @property bool|string     $show_buy_as_shown                          Offer to buy it as shown — For a configurable product with `show_buy_button` on: whether the product list and the product page offer Buy beside Configure when the preset answers already make a complete configuration. Off, the customer always goes through the configurator.
 * @property bool|string     $show_buy_button                            Show buy button — Whether the product list and the product page offer Buy. Off, neither does; for a configurable product `show_buy_as_shown` decides as well.
 * @property bool|string     $show_product_details_button                Show a product details button on product list page? — Be sure to make appropriate settings at Display on Product detail pages.
 * @property float|string    $size_height                                Height — The height of one piece before any choice changes it, in the store's length unit. 0 means not known: carriers give no price then.
 * @property float|string    $size_length                                Length — The length of one piece before any choice changes it, in the store's length unit. 0 means not known: carriers give no price then.
 * @property float|string    $size_width                                 Width — The width of one piece before any choice changes it, in the store's length unit. 0 means not known: carriers give no price then.
 * @property string          $sku                                        SKU — Stock keeping unit for the product. Carried onto order lines, so it is what an ERP or fulfilment integration matches on.
 * @property int|string|null $taxclass_id                                Tax class — Tax class applied to the one-off total.
 * @property int|string|null $taxclass_recurring_id                      Recurring tax class — Tax class applied to the recurring total, which may differ from the one-off rate.
 * @property string|null     $title_de_DE                                de-DE text of `title`; NULL when the request did not carry it
 * @property string|null     $title_en_GB                                en-GB text of `title`; NULL when the request did not carry it
 * @property string          $tracking_category                          Tracking category — Levels separated by ` > `, five at most: `item_category` to `item_category5`, `product_type` in Google feeds.
 * @property string          $tracking_google_category                   Google product category — Numeric ID of the Google product taxonomy.
 * @property string          $tracking_group_id                          Item group ID — `item_group_id` in the Google and Meta catalogues.
 * @property string          $tracking_item_id                           Tracking ID — `item_id` in GA4, `id` in the Google and Meta catalogues, `product_id` at Pinterest. 1-50 characters `A-Z a-z 0-9 - _`, unique. Generated from the title when empty.
 * @property string          $tracking_item_name                         Tracking name — `item_name` in GA4. Taken from the title once, then independent of it.
 * @property string          $tracking_linkedin_id                       LinkedIn conversion ID — ID of a LinkedIn conversion rule for this product.
 * @property string          $unspsc_code                                UNSPSC code — Classification code in the UNSPSC standard, eight digits.
 * @property bool|string     $use_recurring_pricing                      Recurring pricing — Whether this product carries a second, recurring total alongside the one-off one. Off makes every `*_recurring` field inert.
 * @property string          $visualization_base_image                   Base image — Bottom layer of a `composite` visualisation, over which the selected answers' images are stacked. Ignored for the other visualisation types. The record also carries read-only `visualization_base_image_href` and `visualization_base_image_path`. Server-set: replaced with the stored filename, or with the uploaded file's name on save.
 * @property string          $visualization_renderer                     Visualization renderer — For the visualization type `generated`: what makes the image of the selections. `store` takes the renderer of the settings; `endpoint` posts the selections to a web address and shows what comes back; any other value is the key of a renderer this store added in its customization folder. A renderer's settings are written as fields `vsetting_<renderer>_<setting>`, for `endpoint`: `vsetting_endpoint_url`, `vsetting_endpoint_secret`, `vsetting_endpoint_authorization` and `vsetting_endpoint_timeout`.
 * @property string          $visualization_type                         Visualisation — Which viewer the configurator renders beside the questions. `none` shows no visualisation; `composite` stacks the selected answers' images over `visualization_base_image`, ordered by each answer's `visualization_stacking`; `generated` shows the image or 3D model that `visualization_renderer` makes of the selections.
 * @property float|string    $was_price                                  Reference price — Struck-through price shown beside the total to indicate a reduction. Display only; never enters a total.
 * @property float|string    $was_price_recurring                        Recurring reference price — Struck-through recurring price. Display only; never enters a total.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - configuration_code_settings (codegeneratorsettings)
 *   - materials_groups (childentries)
 *   - materials_references (childentries)
 *   - materials_rows (childentries)
 *   - partner_group_rates (childentries)
 *   - product_detail_panes (childentries)
 *   - product_media (childentries)
 *   - visualization_settings (visualizationsettings)
 */
class ConfigboxWriteProduct extends stdClass {}
