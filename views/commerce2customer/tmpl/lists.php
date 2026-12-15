<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The tables and bars the overview, the quotes tab and the orders tab share. Required once by the
 * tab that needs them; defines closures, prints nothing.
 *
 * @var $this ConfigboxViewCommerce2customer
 */

$totalLabel = $this->showsNet ? KText::_('COMMERCE2_STORE_TOTAL_NET') : KText::_('COMMERCE2_STORE_TOTAL_GROSS');

// Who made a document matters where colleagues see each other's - and where an AI assistant made
// one for the person: that is said, also to somebody who buys alone.
$showAuthor = $this->membership ? true : false;

foreach (array_merge((array) $this->quotes, (array) $this->orders) as $document) {
	if (ConfigboxAgentAccess::getAgentLabel($document) !== '') {
		$showAuthor = true;
		break;
	}
}

$partyId = (int) $this->partyId;

$renderQuotes = function() use ($totalLabel, $showAuthor, $partyId) { ?>
	<div class="c2p-table-wrap cb-line-cards-wrap">
		<table class="c2p-table cb-line-cards commerce2-customer-quotes-table">
			<thead>
				<tr>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_NUMBER');?></th>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></th>
					<?php if ($showAuthor) { ?><th><?php echo KText::_('COMMERCE2_CUSTOMER_COLUMN_BY', 'Created by');?></th><?php } ?>
					<th class="num"><?php echo hsc($totalLabel);?></th>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_VALID_UNTIL');?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->quotes as $quote) { ?>
					<tr class="commerce2-customer-quote-row status-<?php echo hsc($quote->status);?>" data-quote-id="<?php echo (int) $quote->id;?>">
						<td>
							<a class="c2p-doc-number" href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo hsc($quote->quote_number);?></a>
							<div class="c2p-muted"><?php echo hsc(KenedoTimeHelper::getFormatted($quote->created_at, 'date'));?><?php if (!empty($quote->customer_reference)) { ?> · <?php echo hsc($quote->customer_reference);?><?php } ?></div>
						</td>
						<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_STATUS'));?>">
							<span class="c2p-badge c2p-badge-<?php echo hsc($quote->status);?>"><?php echo hsc(isset($this->quoteStatusLabels[$quote->status]) ? $this->quoteStatusLabels[$quote->status] : $quote->status);?></span>
							<?php if ($quote->approval_status === 'pending') { ?><span class="c2p-badge c2p-badge-pending commerce2-customer-quote-approval" title="<?php echo hsc(ConfigboxCommerce2Mandate::describeRequest(isset($quote->approval_requested_at) ? $quote->approval_requested_at : ''));?>"><?php echo KText::_('COMMERCE2_CUSTOMER_BADGE_APPROVAL', 'Waits for approval');?></span><?php } ?>
						</td>
						<?php if ($showAuthor) { ?><td data-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_COLUMN_BY', 'Created by'));?>" class="commerce2-customer-quote-author<?php echo (ConfigboxAgentAccess::getAgentLabel($quote) !== '') ? ' by-agent' : '';?>"><?php echo hsc(ConfigboxAgentAccess::getAuthorLine($quote, $partyId, (string) $quote->author_name));?></td><?php } ?>
						<td class="num" data-label="<?php echo hsc($totalLabel);?>"><?php echo $quote->prices_released ? cbdocprice($this->showsNet ? $quote->total_net : $quote->total_gross, $quote) : '<span class="c2p-muted">'.KText::_('COMMERCE2_PARTNER_PRICES_FOLLOW', 'follows').'</span>';?></td>
						<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_VALID_UNTIL'));?>"><?php echo hsc(($quote->valid_until && substr((string) $quote->valid_until, 0, 4) !== '0000') ? KenedoTimeHelper::getFormattedOnly($quote->valid_until, 'date') : '—');?></td>
						<td class="c2p-actions">
							<a class="commerce2-customer-quote-open" href="<?php echo $this->quoteUrls[$quote->id];?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a>
							<a class="c2p-quote-pdf commerce2-customer-quote-pdf" href="<?php echo $this->quotePdfUrls[$quote->id];?>" target="_blank" rel="noopener">PDF</a>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
<?php };

$renderOrders = function() use ($totalLabel, $showAuthor, $partyId) { ?>
	<div class="c2p-table-wrap cb-line-cards-wrap">
		<table class="c2p-table cb-line-cards commerce2-customer-orders-table">
			<thead>
				<tr>
					<th><?php echo KText::_('COMMERCE2_PARTNER_ORDER_NUMBER', 'Order no.');?></th>
					<th><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></th>
					<?php if ($showAuthor) { ?><th><?php echo KText::_('COMMERCE2_CUSTOMER_COLUMN_ORDERED_BY', 'Ordered by');?></th><?php } ?>
					<th class="num"><?php echo hsc($totalLabel);?></th>
					<th><?php echo KText::_('Date');?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->orders as $order) { ?>
					<tr class="commerce2-customer-order-row status-<?php echo hsc($order->status);?>" data-order-id="<?php echo (int) $order->id;?>">
						<td>
							<a class="c2p-doc-number" href="<?php echo $this->orderUrls[$order->id];?>"><?php echo hsc($order->order_number);?></a>
							<?php if (isset($this->hostOrderRefs[$order->id])) { ?><div class="c2p-muted c2p-order-host-number"><?php echo KText::_('COMMERCE2_STORE_HOST_ORDER_NUMBER', 'Number in the shop');?>: <?php echo hsc($this->hostOrderRefs[$order->id]);?></div><?php } ?>
							<?php if (!empty($order->customer_reference)) { ?><div class="c2p-muted"><?php echo hsc($order->customer_reference);?></div><?php } ?>
						</td>
						<td data-label="<?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_STATUS'));?>">
							<span class="c2p-badge c2p-badge-<?php echo hsc($order->status);?>"><?php echo hsc(isset($this->orderStatusLabels[$order->status]) ? $this->orderStatusLabels[$order->status] : $order->status);?></span>
							<?php if ((int) $order->paid === 1) { ?><span class="c2p-badge c2p-badge-ok"><?php echo KText::_('COMMERCE2_PARTNER_PAID', 'paid');?></span><?php } ?>
						</td>
						<?php if ($showAuthor) { ?><td data-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_COLUMN_ORDERED_BY', 'Ordered by'));?>" class="commerce2-customer-order-author<?php echo (ConfigboxAgentAccess::getAgentLabel($order) !== '') ? ' by-agent' : '';?>"><?php echo hsc(ConfigboxAgentAccess::getAuthorLine($order, $partyId, (string) $order->author_name));?></td><?php } ?>
						<?php // With tax, the total is the one the shop charges; the net total is the goods', so the shop's goes under it. ?>
						<td class="num" data-label="<?php echo hsc($totalLabel);?>"><?php if ($this->showsNet) { ?>
							<?php echo cbdocprice($order->total_net, $order);?>
							<?php if (isset($this->hostCharges[$order->id])) { ?><div class="c2p-muted c2p-order-host-total"><?php echo hsc(sprintf(KText::_('COMMERCE2_STORE_HOST_TOTAL', '%s with shipping and tax'), cbdocprice($this->hostCharges[$order->id]['grandTotal'], $order)));?></div><?php } ?>
						<?php } else { ?>
							<?php echo cbdocprice(isset($this->hostCharges[$order->id]) ? $this->hostCharges[$order->id]['grandTotal'] : $order->total_gross, $order);?>
						<?php } ?></td>
						<td data-label="<?php echo hsc(KText::_('Date'));?>"><?php echo hsc(KenedoTimeHelper::getFormatted($order->created_at, 'date'));?></td>
						<td class="c2p-actions">
							<a class="commerce2-customer-order-open" href="<?php echo $this->orderUrls[$order->id];?>"><?php echo KText::_('COMMERCE2_STORE_QUOTE_VIEW');?></a>
							<a class="c2p-quote-pdf commerce2-customer-order-pdf" href="<?php echo $this->orderPdfUrls[$order->id];?>" target="_blank" rel="noopener">PDF</a>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
<?php };

// The search and status bar of the quotes and orders tabs.
$renderFilters = function($tab, array $statuses) { ?>
	<form method="get" action="<?php echo hsc(strtok($this->tabUrls[$tab], '?'));?>" class="c2p-filters commerce2-customer-filters">
		<?php
		// A GET form drops the query of its action: where the tab's address has one (a site
		// without search-engine-friendly addresses), its parameters go along as fields.
		parse_str((string) parse_url($this->tabUrls[$tab], PHP_URL_QUERY), $tabQuery);
		foreach ($tabQuery as $name => $value) {
			if (is_scalar($value)) { ?>
				<input type="hidden" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" />
			<?php }
		} ?>
		<?php
		// A label next to its field, not around it: the status select becomes a Tom Select
		// (configbox/storefrontarea), and a click inside a label is passed on to the hidden select. ?>
		<div class="c2p-filter c2p-filter-search">
			<label for="commerce2-customer-<?php echo hsc($tab);?>-filter-q"><?php echo KText::_('COMMERCE2_PARTNER_FILTER_SEARCH', 'Search');?></label>
			<input type="search" id="commerce2-customer-<?php echo hsc($tab);?>-filter-q" name="filter_q" value="<?php echo hsc($this->filters['q']);?>" placeholder="<?php echo hsc($this->membership ? KText::_('COMMERCE2_CUSTOMER_FILTER_SEARCH_HINT_COMPANY', 'Number, reference or colleague') : KText::_('COMMERCE2_CUSTOMER_FILTER_SEARCH_HINT', 'Number or reference'));?>" />
		</div>
		<div class="c2p-filter c2p-filter-status">
			<label for="commerce2-customer-<?php echo hsc($tab);?>-filter-status"><?php echo KText::_('COMMERCE2_STORE_QUOTE_STATUS');?></label>
			<select id="commerce2-customer-<?php echo hsc($tab);?>-filter-status" name="filter_status">
				<option value=""><?php echo KText::_('COMMERCE2_PARTNER_FILTER_ALL_STATUSES', 'Every status');?></option>
				<?php foreach ($statuses as $key => $label) { ?>
					<option value="<?php echo hsc($key);?>"<?php echo ($key === $this->filters['status']) ? ' selected="selected"' : '';?>><?php echo hsc($label);?></option>
				<?php } ?>
			</select>
		</div>
		<button type="submit" class="btn btn-outline-secondary c2p-filter-button"><?php echo KText::_('COMMERCE2_PARTNER_FILTER_APPLY', 'Show');?></button>
	</form>
<?php };

// "1-20 of 43", and the pages before and after.
$renderPaging = function() {
	if ($this->paging['pages'] <= 1) {
		return;
	} ?>
	<nav class="c2p-pager commerce2-customer-pager" aria-label="<?php echo hsc(KText::_('COMMERCE2_CUSTOMER_PAGER_LABEL', 'Pages'));?>">
		<span class="c2p-pager-range"><?php echo hsc(sprintf(KText::_('COMMERCE2_CUSTOMER_PAGER_RANGE', '%1$s to %2$s of %3$s'), (int) $this->paging['from'], (int) $this->paging['to'], (int) $this->paging['total']));?></span>
		<?php if ($this->paging['urlPrevious'] !== '') { ?>
			<a class="btn btn-outline-secondary c2p-pager-previous" href="<?php echo hsc($this->paging['urlPrevious']);?>" rel="prev"><?php echo KText::_('COMMERCE2_CUSTOMER_PAGER_NEWER', 'Newer');?></a>
		<?php } ?>
		<?php if ($this->paging['urlNext'] !== '') { ?>
			<a class="btn btn-outline-secondary c2p-pager-next" href="<?php echo hsc($this->paging['urlNext']);?>" rel="next"><?php echo KText::_('COMMERCE2_CUSTOMER_PAGER_OLDER', 'Older');?></a>
		<?php } ?>
	</nav>
<?php };

// What to do where a list is empty: one sentence and, where the store has a product list, the way there.
$renderEmpty = function($cssClass, $text) { ?>
	<div class="c2p-empty c2p-empty-next <?php echo hsc($cssClass);?>">
		<p><?php echo hsc($text);?></p>
		<?php if ($this->urlProducts !== '') { ?>
			<a class="btn btn-outline-secondary" href="<?php echo hsc($this->urlProducts);?>"><?php echo KText::_('COMMERCE2_PARTNER_NEW_QUOTE', 'Configure a product');?></a>
		<?php } ?>
	</div>
<?php };
