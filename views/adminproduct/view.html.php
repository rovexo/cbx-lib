<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminproduct extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminproducts';

	/**
	 * @return ConfigboxModelProducts
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProducts');
	}

	function getPageTitle() {
		return KText::_('Product');
	}

    /**
     * @inheritDoc
     */
    function getJsInitCallsOnce() {
        $calls = parent::getJsInitCallsOnce();
        $calls[] = 'configbox/adminShapediverV2::initBackendPropsOnce';
        return $calls;
    }

	/**
	 * @inheritDoc
	 */
	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminShapediverV2::initBackendPropsEach';
		return $calls;
	}

	/**
	 * Under the title: a link to the product's page in the shop (every platform) and, on WordPress,
	 * the product's shortcode.
	 */
	function prepareTemplateVarsForm() {

		parent::prepareTemplateVarsForm();

		if (empty($this->record->id)) {
			return;
		}

		$this->contentAfterTitle = $this->getShopLinksHtml((int) $this->record->id);

		if (KenedoPlatform::getName() == 'wordpress') {
			$this->contentAfterTitle .= '<div class="cb-product-shortcode">'.KText::_('WORDPRESS_RECORD_SHORTCODES_PRODUCT_HINT').'<br /><br />';
			$this->contentAfterTitle .= '[configbox view="product" id="'.(int) $this->record->id.'"]</div>';
		}

	}

	/**
	 * The addresses of the product's page in the shop, for the link under the form's title.
	 *
	 * Routing in the back office gives back-office addresses, so each host is asked its own way:
	 * Joomla routes for the site (one address per active language), a platform that knows better
	 * answers through getStorefrontProductUrls() (Magento: the mapped Magento product, per store
	 * view), everything else routes the product view as the storefront does.
	 *
	 * @param int $productId
	 * @return array[] each with label (may be empty) and url; empty when the shop has no page for it
	 */
	protected function getShopLinks($productId) {

		$link = 'index.php?option=com_configbox&view=product&prod_id='.(int) $productId;
		$platform = KenedoPlatform::p();

		if (method_exists($platform, 'getStorefrontProductUrls')) {
			return (array) $platform->getStorefrontProductUrls((int) $productId);
		}

		if (KenedoPlatform::getName() == 'joomla' && is_callable(array('\\Joomla\\CMS\\Router\\Route', 'link'))) {

			$links = array();
			$languages = KenedoLanguageHelper::getActiveLanguages();

			foreach ($languages as $tag => $language) {
				try {
					$routed = (string) \Joomla\CMS\Router\Route::link('site', $link.'&lang='.$tag, false, \Joomla\CMS\Router\Route::TLS_IGNORE, true);
				}
				catch (\Throwable $e) {
					KLog::log('Could not build the shop address of product '.(int) $productId.' for '.$tag.': '.$e->getMessage(), 'warning');
					continue;
				}
				if ($routed === '' || strpos($routed, '/administrator/') !== false) {
					continue;
				}
				$links[] = array(
					'label' => (count($languages) > 1) ? KenedoLanguageHelper::getLabel($language) : '',
					'url' => $routed,
				);
			}

			return $links;
		}

		return array(array('label' => '', 'url' => KLink::getRoute($link, false)));

	}

	/**
	 * @param int $productId
	 * @return string
	 */
	protected function getShopLinksHtml($productId) {

		$links = $this->getShopLinks($productId);

		if (!$links) {
			return '<div class="cb-product-shop-links text-body-secondary">'.KText::_('PRODUCT_SHOP_LINK_NONE', 'This product has no page in the shop yet.').'</div>';
		}

		$text = KText::_('PRODUCT_SHOP_LINK', 'View in the shop');

		ob_start();
		?>
		<div class="cb-product-shop-links">
			<?php foreach ($links as $link) { ?>
				<a class="btn btn-sm btn-outline-secondary cb-product-shop-link" target="_blank" rel="noopener" href="<?php echo hsc($link['url']);?>">
					<?php echo hsc($text);?><?php echo ($link['label'] !== '') ? ' &ndash; '.hsc($link['label']) : '';?>
				</a>
			<?php } ?>
			<?php if (isset($this->record->published) && !$this->record->published) { ?>
				<span class="cb-product-shop-links-note text-body-secondary"><?php echo KText::_('PRODUCT_SHOP_LINK_UNPUBLISHED', 'The product is not published, so visitors cannot open this page.');?></span>
			<?php } ?>
		</div>
		<?php
		return ob_get_clean();

	}

}
