<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerceHelper — shared helpers for the Commerce 2 models.
 *
 * Small static builders for the property-definition fragments that repeat across the quote/order document
 * models and the line/config models (pseudo-joins to parties/addresses, money columns, invisible timestamp
 * props). Keeping them here — rather than as protected methods on one model — lets both document models and
 * the line models reuse them without a fragile cross-class dependency, and keeps each model concrete
 * (the framework has no abstract-model support). See docs/cb4-specs/com_configbox_commerce2_spec.md §8.
 */
class ConfigboxCommerceHelper {

	/**
	 * A display-only pseudo-join to a party. Used for duplicate-target FKs (author + customer on a document),
	 * where a stock `join` would collide on the parent-model SQL alias (join.php:230).
	 */
	public static function partyJoin($name, $labelKey, $required = 1, $positionList = 0, $positionForm = 0, $apiTitle = '', $apiDescription = '') {
		$def = array(
			'name' => $name, 'label' => KText::_($labelKey),
			'type' => 'join', 'isPseudoJoin' => true,
			'propNameKey' => 'id', 'propNameDisplay' => 'display_name',
			'defaultlabel' => KText::_('COMMERCE2_SELECT_PARTY'),
			'modelClass' => 'ConfigboxModelParty', 'modelMethod' => 'getRecords',
			'required' => $required,
			'positionForm' => $positionForm,
			'apiTitle' => $apiTitle,
			'apiDescription' => $apiDescription,
		);
		if ($positionList) {
			$def['positionList'] = $positionList;
			// A pseudo join selects no display column, so a list would show the party's ID.
			// (Named methods rather than a closure: property definitions are cached and exported.)
			$def['listValue'] = array('ConfigboxCommerceHelper', $name == 'author_party_id' ? 'getAuthorListValue' : 'getCustomerListValue');
		}
		return $def;
	}

	/**
	 * A list's `listValue` draws the cell, so it returns HTML: the name escaped - customers and sales partners type their
	 * own names.
	 *
	 * @param object $record A document record  @return string Who raised it, HTML
	 */
	public static function getAuthorListValue($record) {
		return hsc(self::getPartyName($record->author_party_id ?? 0));
	}

	/** @param object $record A document record  @return string Who it is for, HTML (see getAuthorListValue()) */
	public static function getCustomerListValue($record) {
		return hsc(self::getPartyName($record->customer_party_id ?? 0));
	}

	/**
	 * The order of a payment in the back office's list of payments: its number, linked to the order. An order that waits
	 * for this payment has no number yet (ConfigboxCommerce2Provisional): its id then.
	 *
	 * @param object $record A #__cbx_payment row
	 * @return string HTML
	 */
	public static function getPaymentOrderListValue($record) {

		$orderId = (int) ($record->order_id ?? 0);
		if ($orderId === 0) {
			return KText::_('LIST_CELL_NONE');
		}

		if (!array_key_exists($orderId, self::$orderNumbers)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `order_number` FROM `#__cbx_order` WHERE `id` = :id", array('id' => $orderId));
			self::$orderNumbers[$orderId] = trim((string) $db->loadResult());
		}
		$number = (self::$orderNumbers[$orderId] !== '') ? self::$orderNumbers[$orderId] : '#'.$orderId;

		$returnUrl = KLink::base64UrlEncode(KLink::getRoute('index.php?option=com_configbox&controller=commercepayments', false));
		$href = KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=edit&id='.$orderId.'&return='.$returnUrl);

		return '<a class="cb-payment-order-link" data-order-id="'.$orderId.'" href="'.$href.'">'.hsc($number).'</a>';
	}

	/**
	 * The provider of a payment in the back office's list of payments: its name ("Nexi Checkout"), else its key.
	 *
	 * @param object $record A #__cbx_payment row
	 * @return string HTML
	 */
	public static function getPaymentProviderListValue($record) {
		$key = (string) ($record->provider_key ?? '');
		$provider = ($key !== '') ? Commerce2PaymentProviderRegistry::getProvider($key) : null;
		return hsc($provider ? $provider->getTitle() : $key);
	}

	/**
	 * The provider's own id of a payment in the back office's list of payments. Long ids are cut short by admin.css
	 * (.cb-payment-provider-ref), the whole id is in the title.
	 *
	 * @param object $record A #__cbx_payment row
	 * @return string HTML
	 */
	public static function getPaymentReferenceListValue($record) {
		$ref = trim((string) ($record->transaction_id ?? ''));
		return ($ref === '') ? '' : '<span class="cb-payment-provider-ref" title="'.hsc($ref).'">'.hsc($ref).'</span>';
	}

	/** @var string[] Order numbers by order ID, as far as the list of payments asked for them */
	protected static $orderNumbers = array();

	/**
	 * @var string[] Party names by party ID, as far as a list asked for them
	 * @see ConfigboxCommerceHelper::getPartyName()
	 */
	protected static $partyNames = array();

	/**
	 * A party's name for a list cell. Looked up once per party and request - a list page names a
	 * few dozen parties, and they repeat.
	 *
	 * @param int $partyId
	 * @return string The display name, the e-mail address if there is none, or the "None" cell text
	 */
	public static function getPartyName($partyId) {

		$partyId = intval($partyId);

		if ($partyId == 0) {
			return KText::_('LIST_CELL_NONE');
		}

		if (!array_key_exists($partyId, self::$partyNames)) {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `display_name`, `email` FROM `#__cbx_party` WHERE `id` = :id", array('id' => $partyId));
			$party = $db->loadObject();

			self::$partyNames[$partyId] = $party ? (trim((string)$party->display_name) !== '' ? $party->display_name : (string)$party->email) : '';

		}

		return self::$partyNames[$partyId] !== '' ? self::$partyNames[$partyId] : '#'.$partyId;

	}

	/** A display-only pseudo-join to an address (billing/shipping duplicate targets on a document). */
	public static function addressJoin($name, $labelKey, $positionForm = 0, $apiTitle = '', $apiDescription = '') {
		return array(
			'name' => $name, 'label' => KText::_($labelKey),
			'type' => 'join', 'isPseudoJoin' => true,
			'propNameKey' => 'id', 'propNameDisplay' => 'label',
			'defaultlabel' => KText::_('COMMERCE2_SELECT_ADDRESS'),
			'modelClass' => 'ConfigboxModelAddress', 'modelMethod' => 'getRecords',
			'required' => 0,
			// The address FKs are ON DELETE SET NULL, so the column cannot be NOT NULL - and a
			// document may legitimately have no address yet while it is being drafted.
			'nullable' => true,
			'positionForm' => $positionForm,
			'apiTitle' => $apiTitle,
			'apiDescription' => $apiDescription,
		);
	}

	/**
	 * A money (DECIMAL) column — the `number` property type in its `money` variant. In a list the amount
	 * prints in the document's own currency (its `currency` column).
	 */
	public static function money($name, $labelKey, $positionList = 0, $positionForm = 0, $apiTitle = '', $apiDescription = '') {
		$def = array(
			'name' => $name, 'label' => KText::_($labelKey),
			'type' => 'number', 'numberType' => 'money', 'default' => 0,
			'required' => 0, 'positionForm' => $positionForm,
			'apiTitle' => $apiTitle,
			'apiDescription' => $apiDescription,
		);
		if ($positionList) {
			$def['positionList'] = $positionList;
			$def['canSortBy'] = true;
			$def['currencyProperty'] = 'currency';
		}
		return $def;
	}

	/**
	 * Facts of a document as label and text side by side - in the boxes of the back office's quote and order.
	 *
	 * @param array[] $facts label, text (both as is; line breaks kept), optionally class (on the text), url
	 * @return string HTML, '' without facts
	 */
	public static function getFactListHtml(array $facts) {

		if (!$facts) {
			return '';
		}

		ob_start();
		?>
		<dl class="cb-facts">
			<?php foreach ($facts as $fact) { ?>
				<dt><?php echo hsc($fact['label']);?></dt>
				<dd<?php echo !empty($fact['class']) ? ' class="'.hsc($fact['class']).'"' : '';?>><?php echo !empty($fact['url']) ? '<a href="'.hsc($fact['url']).'">'.self::getBreakableTextHtml($fact['text']).'</a>' : nl2br(self::getBreakableTextHtml($fact['text']));?></dd>
			<?php } ?>
		</dl>
		<?php
		return ob_get_clean();
	}

	/**
	 * Text for a narrow box, escaped: an e-mail address in it may break only before its @ and its dots (a <wbr>
	 * there; the pieces between, in a .cb-email, do not break - admin.css), never inside a word or after a
	 * hyphen ("person-" / "anna.berger@…").
	 *
	 * @param string $text
	 * @return string HTML
	 */
	public static function getBreakableTextHtml($text) {
		$html = hsc((string) $text);
		return (string) preg_replace_callback('/[^\s@<>"\'&;]+@[^\s@<>"\'&;]+\.[A-Za-z]{2,}/u', function($match) {
			// Pieces that do not break (a hyphen would be a break opportunity too), a <wbr> before each @ and dot.
			$pieces = preg_split('/(?<=.)(?=[@.])/u', $match[0]);
			return '<span class="cb-email"><span>'.implode('</span><wbr><span>', $pieces).'</span></span>';
		}, $html);
	}

	/**
	 * A frozen address of a quote or an order (its billing or delivery snapshot) as lines to print: the organisation,
	 * the recipient, street, postal code and city, and the region and country by name in the reader's language.
	 *
	 * @param array|null $address The decoded snapshot (Commerce2QuoteService::decode())
	 * @return string[] '' lines left out; empty without an address
	 */
	public static function getAddressLines($address) {

		if (!is_array($address)) {
			return array();
		}

		$get = function($key) use ($address) {
			return isset($address[$key]) ? trim((string) $address[$key]) : '';
		};

		$organization = $get('organization');
		$recipient = $get('recipient_name');

		$lines = array(
			$organization,
			($recipient !== $organization) ? $recipient : '',
			$get('line1'),
			$get('line2'),
			trim($get('postal_code').' '.$get('city')),
			ConfigboxCountryHelper::getRegionLine($get('country_code'), $get('subdivision_code')),
		);

		// The fields the store added to the address
		$lines = array_merge($lines, ConfigboxAddressStoreFields::getSnapshotLines($address));

		return array_values(array_filter($lines, function($line) { return $line !== ''; }));
	}

	/**
	 * A percentage as the reader writes it: no trailing zeros, the language's decimal mark ("12,5 %").
	 *
	 * @param float|string $percent
	 * @return string
	 */
	public static function getFormattedPercent($percent) {
		return ConfigboxCurrencyHelper::getFormattedDecimal($percent, 2).' %';
	}

	/**
	 * A box of facts of a quote or an order in the back office. Observers can add, change and remove its facts
	 * (onConfigboxGetDocumentFacts), so a store shows a field of its own without overriding a template.
	 *
	 * @param string $document 'quote', 'salesorder' (a Commerce order) or 'order' (a classic order)
	 * @param string $box      The box: 'customer', 'partner', 'dates', 'deal', 'agent', 'billing', 'shipping', 'other', 'custom'
	 * @param array  $facts    label => text, or rows as getFactListHtml() takes them
	 * @param object $record   The document's record
	 * @return string HTML, '' without facts
	 */
	public static function getDocumentFactsHtml($document, $box, array $facts, $record) {

		$rows = array();
		foreach ($facts as $label => $fact) {
			$rows[] = is_array($fact) ? $fact : array('label' => $label, 'text' => $fact);
		}

		$changed = $rows;
		try {
			KenedoObserver::triggerEvent('onConfigboxGetDocumentFacts', array(&$changed, $document, $box, $record));
		}
		catch (Throwable $e) {
			// A faulty observer must not take the screen with it
			KLog::log('An observer of onConfigboxGetDocumentFacts failed ('.$document.', '.$box.'): '.$e->getMessage(), 'error');
			$changed = $rows;
		}

		return self::getFactListHtml($changed);
	}

	/**
	 * Amounts of a document one below the other, the figures right-aligned - its totals, what a sales
	 * partner earns on it.
	 *
	 * @param array[]  $rows     label, amount (a number in the document's currency), optionally class,
	 *                           strong (the sum)
	 * @param string   $currency The document's currency (ISO code)
	 * @param string   $class    Class of the table
	 * @return string HTML
	 */
	public static function getAmountRowsHtml(array $rows, $currency, $class) {

		ob_start();
		?>
		<table class="cb-amounts <?php echo hsc($class);?>">
			<tbody>
				<?php foreach ($rows as $row) {
					$classes = trim((!empty($row['class']) ? $row['class'] : '').(!empty($row['strong']) ? ' cb-amounts-sum' : '')); ?>
					<tr<?php echo ($classes !== '') ? ' class="'.hsc($classes).'"' : '';?>>
						<th scope="row"><?php echo hsc($row['label']);?></th>
						<td><?php echo hsc(ConfigboxCurrencyHelper::getFormattedIn($row['amount'], $currency));?></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
		<?php
		return ob_get_clean();
	}

	/**
	 * A document's totals as rows for getAmountRowsHtml(): the tax per frozen rate, one tax row without one.
	 *
	 * @param array  $totals      net, tax, discount, gross and taxes (Commerce2QuoteService::getTaxesByRate())
	 * @param string $classPrefix Start of the class of the discount and the tax rows, e.g. 'cb-quote'
	 * @return array[]
	 */
	public static function getTotalsRows(array $totals, $classPrefix) {

		$rows = array();

		if ((float) $totals['discount'] != 0.0) {
			$rows[] = array('label' => KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount'), 'amount' => -1 * (float) $totals['discount'], 'class' => $classPrefix.'-discount');
		}

		$rows[] = array('label' => KText::_('COMMERCE2_STORE_TOTAL_NET'), 'amount' => $totals['net']);

		foreach ((array) $totals['taxes'] as $tax) {
			$rows[] = array('label' => Commerce2QuoteService::taxAtRateLabel($tax['rate'], isset($tax['name']) ? $tax['name'] : ''), 'amount' => $tax['amount'], 'class' => $classPrefix.'-tax-rate');
		}

		if (empty($totals['taxes'])) {
			$rows[] = array('label' => KText::_('COMMERCE2_STORE_TOTAL_TAX'), 'amount' => $totals['tax']);
		}

		$rows[] = array('label' => KText::_('COMMERCE2_STORE_TOTAL_GROSS'), 'amount' => $totals['gross'], 'strong' => true);

		return $rows;
	}

	/**
	 * How a document is taxed, as the line below its totals - shown also when there is no tax to list.
	 *
	 * A document whose treatment charges VAT (domestic, standard) but whose totals carry none - its products have no tax
	 * class or one at 0 % - does not say "VAT charged": it says that no VAT was charged and where to look.
	 *
	 * @param object     $taxTreatment ConfigboxTaxTreatment::forQuote(), forSalesOrder()
	 * @param string     $class
	 * @param array|null $totals       The document's totals (tax, gross) - null: not known, the label as it is
	 * @return string HTML, '' when it is not known
	 */
	public static function getTaxTreatmentHtml($taxTreatment, $class, $totals = null) {

		if ($taxTreatment->kind === '') {
			return '';
		}

		$label = $taxTreatment->label;
		if (self::chargesVatButHasNone($taxTreatment->kind, $totals)) {
			$label = KText::_('TAX_TREATMENT_ZERO_TAX', 'No VAT charged - the products are taxed at 0 %. Check their tax class.');
		}

		$html = hsc(KText::_('TAX_TREATMENT_HEADING', 'Tax treatment').': '.$label);

		if ($taxTreatment->buyerVatId !== '') {
			$html .= '<br>'.hsc(sprintf(KText::_('TAX_TREATMENT_CUSTOMER_VAT_ID', 'Customer VAT ID %s'), $taxTreatment->buyerVatId));
		}

		return '<div class="text-body-secondary text-end mt-1 '.hsc($class).'" data-tax-treatment="'.hsc($taxTreatment->kind).'">'.$html.'</div>';
	}

	/**
	 * Whether a document is taxed as one that charges VAT (domestic, standard) while its totals carry no tax at all - the
	 * products have no tax class, or one at 0 %. The back office then says so instead of "VAT charged".
	 *
	 * @param string     $kind   ConfigboxTaxTreatment kind
	 * @param array|null $totals tax, gross (or total_tax, total_gross)
	 * @return bool
	 */
	public static function chargesVatButHasNone($kind, $totals) {
		if ($totals === null || !in_array((string) $kind, array(ConfigboxTaxTreatment::DOMESTIC, ConfigboxTaxTreatment::STANDARD), true)) {
			return false;
		}
		$totals = (array) $totals;
		$tax = isset($totals['tax']) ? (float) $totals['tax'] : (float) ($totals['total_tax'] ?? 0);
		$gross = isset($totals['gross']) ? (float) $totals['gross'] : (float) ($totals['total_gross'] ?? 0);
		return (abs($tax) < 0.005 && $gross > 0.004);
	}

	/**
	 * What a sales partner earns on a document, as rows for getAmountRowsHtml().
	 *
	 * @param array $earnings Commerce2CommissionService::getEarnings()
	 * @return array[]
	 */
	public static function getEarningsRows(array $earnings) {

		$rows = array(
			array('label' => KText::_('COMMERCE2_LABEL_COMMISSION_TOTAL', 'Commission'), 'amount' => $earnings['commission']),
			array('label' => KText::_('COMMERCE2_LABEL_OVERAGE_SHORT', 'Overage share'), 'amount' => $earnings['overage']),
			array('label' => KText::_('COMMERCE2_PARTNER_EARNS', 'The sales partner earns'), 'amount' => $earnings['total'], 'strong' => true),
		);

		// After refunds, where the store takes commission back: each deduction, and what the partner keeps
		if (!empty($earnings['deductions'])) {
			$kept = (float) $earnings['total'];
			foreach ($earnings['deductions'] as $deduction) {
				$kept -= $deduction['total'];
				$rows[] = array('label' => sprintf(KText::_('PARTNER_DEDUCTED_REFUND_OF', 'Deducted for the refund of %s'), KenedoTimeHelper::getFormatted($deduction['date'], 'date')), 'amount' => -$deduction['total'], 'class' => 'cb-amounts-deduction');
			}
			$rows[] = array('label' => KText::_('PARTNER_KEEPS_AFTER_REFUNDS', 'The sales partner keeps'), 'amount' => round($kept, 4), 'strong' => true, 'class' => 'cb-amounts-kept');
		}

		if ($earnings['customerTotalNet'] !== null) {
			$rows[] = array('label' => KText::_('COMMERCE2_PARTNER_CUSTOMER_PAYS', 'Its customer pays, net'), 'amount' => $earnings['customerTotalNet'], 'class' => 'cb-amounts-aside');
		}

		return $rows;
	}

	/**
	 * A document's "Created" cell in its list: the day, the time small below it.
	 *
	 * @param object $record
	 * @return string HTML
	 */
	public static function getCreatedListValue($record) {

		$created = (string) $record->created_at;

		if ($created === '' || strpos($created, '0000-00-00') === 0) {
			return '';
		}

		return hsc(KenedoTimeHelper::getFormatted($created, 'date'))
			.'<span class="cb-list-subline">'.hsc(KenedoTimeHelper::getFormatted($created, 'H:i')).'</span>';
	}

	/** A plain, non-form column that must still persist (bookkeeping / programmatic value). */
	public static function hidden($name, $positionForm = 900000) {
		return array(
			'name' => $name, 'type' => 'string', 'default' => null,
			'required' => 0, 'invisible' => true, 'positionForm' => $positionForm,
		);
	}

	/** A non-form integer foreign key that must still persist (bookkeeping / programmatic value). */
	public static function hiddenId($name, $positionForm = 900000, $label = '', $tooltip = '') {

		// A LABEL EVEN THOUGH THE FIELD IS INVISIBLE. `invisible` keeps it off the admin form; it does
		// NOT keep it out of the API, where this id is a real, writable field. Without a label the
		// generated schemas described it with nothing at all, which is how a documented API ends up
		// with holes in exactly the places a reader most needs prose. Callers that pass none get a
		// readable fallback derived from the name rather than an empty string.
		if ($label === '') {
			$label = ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $name)));
		}

		if ($tooltip === '') {
			$tooltip = 'Internal reference, set programmatically rather than through a form.';
		}

		return array(
			'name' => $name, 'type' => 'number', 'numberType' => 'integer', 'signed' => false,
			'dataType' => 'int unsigned', 'default' => null, 'nullable' => true,
			'required' => 0, 'invisible' => true, 'positionForm' => $positionForm,
			'label' => $label, 'tooltip' => $tooltip,
		);
	}

	/** The two invisible timestamp properties every table carries. Merge into a propDefs array. */
	public static function timestamps() {
		return array(
			'created_at' => array('name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'nullable' => true, 'invisible' => true, 'positionForm' => 900000,
				'label' => KText::_('COMMERCE2_LABEL_CREATED_AT', 'Created'),
				'tooltip' => KText::_('COMMERCE2_TOOLTIP_CREATED_AT', 'When this record was first written. Set once, on insert, and maintained automatically - never send it.')),
			'updated_at' => array('name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'nullable' => true, 'invisible' => true, 'positionForm' => 900100,
				'label' => KText::_('COMMERCE2_LABEL_UPDATED_AT', 'Last changed'),
				'tooltip' => KText::_('COMMERCE2_TOOLTIP_UPDATED_AT', 'When this record was last written. Maintained automatically - never send it.')),
		);
	}

	/**
	 * Stamp created_at (on insert) + updated_at onto a data object during prepareForStorage(). Mutates in place.
	 * @param object $data
	 */
	public static function stampTimestamps($data) {
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		if (empty($data->id) && empty($data->created_at)) {
			$data->created_at = $now;
		}
		$data->updated_at = $now;
	}

}
