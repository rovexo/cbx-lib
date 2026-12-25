<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Invoice" in the order's head: a menu with the invoice PDF and the e-invoice XML. A <details> element, so it opens
 * without script; it closes again when the focus or a click leaves it (configbox/adminOrders::initSalesOrderOnce).
 * Uses $this->invoiceCard.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$card = $this->invoiceCard;
?>
<details class="cb-invoice-menu">
	<summary class="btn btn-outline-primary cb-invoice-menu-toggle"><span class="fa fa-download me-1" aria-hidden="true"></span><?php echo KText::_('ORDER_INVOICE_MENU', 'Invoice');?></summary>
	<ul class="dropdown-menu show cb-invoice-menu-list">
		<li><a class="dropdown-item cb-order-invoice-pdf-menu" href="<?php echo hsc($card['urlPdf']);?>"><span class="fa fa-file-pdf me-2" aria-hidden="true"></span><?php echo KText::_('ORDER_INVOICE_MENU_PDF', 'PDF invoice');?></a></li>
		<?php if ($card['hasXml']) { ?>
			<li><a class="dropdown-item cb-order-invoice-xml-menu" href="<?php echo hsc($card['urlXml']);?>"><span class="fa fa-file-code me-2" aria-hidden="true"></span><?php echo hsc(sprintf(KText::_('ORDER_INVOICE_MENU_XML', 'E-invoice XML (%s)'), $card['formatShort']));?></a></li>
		<?php } ?>
	</ul>
</details>
