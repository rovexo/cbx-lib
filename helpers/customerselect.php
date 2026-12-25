<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The select for one of the customers somebody keeps - a sales partner's person, or staff who raise
 * documents for customers: a <select> that configbox/tomselect makes searchable by name, company and
 * e-mail address.
 *
 * A short list is printed in full. A long one (more than PRINT_MAX customers) is not: the script asks
 * the server for the matches as somebody types (ConfigboxControllerCommerce2Partner::findCustomers(),
 * which answers with search()). Either way the customers come from
 * ConfigboxCommerce2Party::listCustomersForAgent(), so nobody gets to see another partner's.
 *
 * In the page:
 *
 *     echo ConfigboxCustomerSelectHelper::getSelectHtml($partyId, array(
 *         'name'        => 'customer_id',
 *         'id'          => 'my-customer',
 *         'placeholder' => KText::_(...),                       // shown while nobody is chosen
 *         'kept'        => array('new' => KText::_(...)),       // stay at the list's end while searching
 *     ));
 *
 * In the script: `if (tomselect.wantsSearch(select)) tomselect.enhance(select);`. The page needs Tom
 * Select's stylesheet and storefront.css.
 */
class ConfigboxCustomerSelectHelper {

	/** @var int Up to this many customers are printed into the page */
	const PRINT_MAX = 50;

	/** @var int The most matches one search answers with */
	const SEARCH_MAX = 50;

	/**
	 * @param int   $agentPartyId Whose customers
	 * @param array $settings     name, id, class (default cb-field), placeholder ('' = the first option is
	 *                            chosen), selected (the value chosen, '' for none), kept (value => label of
	 *                            the choices that are not customers), overDialog (true in a dialog: the list
	 *                            lies over it)
	 * @return string
	 */
	public static function getSelectHtml($agentPartyId, array $settings) {

		$settings += array('class' => 'cb-field', 'placeholder' => '', 'selected' => '', 'kept' => array(), 'overDialog' => false);

		$customers = ConfigboxCommerce2Party::listCustomersForAgent($agentPartyId, '', self::PRINT_MAX + 1);
		$isLong = (count($customers) > self::PRINT_MAX);

		if ($isLong) {
			// Only the one chosen; the others come from the server.
			$customers = array_filter(array(ConfigboxCommerce2Party::getCustomerOfAgent((int) $settings['selected'], $agentPartyId)));
		}

		$attributes = array(
			'class'                => $settings['class'],
			'name'                 => $settings['name'],
			'id'                   => $settings['id'],
			'data-text-search'     => KText::_('CUSTOMER_SELECT_SEARCH', 'Name, company or email'),
			'data-text-no-results' => KText::_('CUSTOMER_SELECT_NO_MATCH', 'No customer found'),
			'data-text-more'       => KText::_('CUSTOMER_SELECT_MORE', 'There are more customers. Type a name to find them.'),
			'data-text-failed'     => KText::_('XHRFORM_FAILED', 'That did not work. Please try again.'),
		);

		if ($settings['overDialog']) {
			$attributes['data-over-dialog'] = '1';
		}

		if ($isLong) {
			$attributes['data-picker-search-url'] = KLink::getRoute('index.php?option=com_configbox&controller=commerce2partner&task=findCustomers&output_mode=view_only&format=raw', false);
		}

		$html = '<select';
		foreach ($attributes as $name => $value) {
			$html .= ' '.$name.'="'.hsc($value).'"';
		}
		$html .= '>';

		if ($settings['placeholder'] !== '') {
			// A prompt, not a choice: Tom Select shows it in the empty field, not as a row of the list (configbox/tomselect)
			$html .= '<option value="" data-placeholder>'.hsc($settings['placeholder']).'</option>';
		}

		foreach ($customers as $customer) {
			$option = self::getOption($customer);
			$html .= '<option value="'.hsc($option['value']).'" data-detail="'.hsc($option['detail']).'" data-customer="'.hsc($option['customer']).'"'.self::getSelectedAttribute($option['value'], $settings['selected']).'>'.hsc($option['text']).'</option>';
		}

		foreach ($settings['kept'] as $value => $label) {
			$html .= '<option value="'.hsc($value).'" data-keep="1"'.self::getSelectedAttribute($value, $settings['selected']).'>'.hsc($label).'</option>';
		}

		return $html.'</select>';
	}

	/**
	 * @param int    $agentPartyId Whose customers
	 * @param string $term         What was typed; '' for the first customers of the list
	 * @return array options (see getOption()), more (bool: there are further matches)
	 */
	public static function search($agentPartyId, $term) {

		$customers = ConfigboxCommerce2Party::listCustomersForAgent($agentPartyId, $term, self::SEARCH_MAX + 1);

		return array(
			'options' => array_map(array(__CLASS__, 'getOption'), array_slice($customers, 0, self::SEARCH_MAX)),
			'more'    => (count($customers) > self::SEARCH_MAX),
		);
	}

	/**
	 * @param object $customer A row of ConfigboxCommerce2Party::listCustomersForAgent()
	 * @return string[] value, text (the name), detail (the line under it: the person, unless the name says it
	 *                  already, and the e-mail address), customer (JSON: the details a form can fill in)
	 */
	protected static function getOption($customer) {

		$person = trim($customer->first_name.' '.$customer->last_name);

		if (mb_strtolower($person) === mb_strtolower(trim((string) $customer->display_name))) {
			$person = '';
		}

		return array(
			'value'    => (string) (int) $customer->id,
			'text'     => (string) $customer->display_name,
			'detail'   => implode(' · ', array_filter(array($person, (string) $customer->email), 'strlen')),
			'customer' => (string) json_encode(array(
				'kind'  => (string) $customer->kind,
				'name'  => (string) $customer->display_name,
				'email' => (string) $customer->email,
				'phone' => (string) $customer->phone,
				'taxId' => (string) $customer->tax_id,
			)),
		);
	}

	/**
	 * @param string|int $value
	 * @param string|int $selected
	 * @return string
	 */
	protected static function getSelectedAttribute($value, $selected) {
		return ((string) $value === (string) $selected) ? ' selected' : '';
	}

}
