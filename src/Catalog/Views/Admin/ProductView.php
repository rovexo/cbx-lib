<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use KenedoPlatform;
use Rovexo\CbxCore\Catalog\Models\ProductsModel as ConfigboxModelProducts;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductView as ConfigboxViewAdminproduct;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\RecordPages;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Throwable;

use function array_unique;
use function method_exists;
use function ob_get_clean;
use function ob_start;
use function strtok;

#[LegacyName('ConfigboxViewAdminproduct')]
class ProductView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproduct';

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
	 * Under the title: a link to the product's page in the shop (every platform) and, on WordPress,
	 * the product's shortcode.
	 */
	function prepareTemplateVarsForm() {

		parent::prepareTemplateVarsForm();

		if (empty($this->record->id)) {
			return;
		}

		$this->contentAfterTitle = $this->getShopLinksHtml((int) $this->record->id);

		if (Cbx::container()->has(RecordPages::class)) {
			$this->contentAfterTitle .= '<div class="cb-product-shortcode">'.KText::_('WORDPRESS_RECORD_SHORTCODES_PRODUCT_HINT').'<br /><br />';
			$this->contentAfterTitle .= hsc(Cbx::get(RecordPages::class)->getEmbedCode('product', (int) $this->record->id)).'</div>';
		}

	}

	/**
	 * The address of the product's page in the shop, for the link under the form's title: in the language the
	 * back office is shown in, otherwise in the store's main language.
	 *
	 * Routing in the back office gives back-office addresses, so each host is asked its own way: a platform
	 * that knows better answers through getStorefrontProductUrls() (Magento: the mapped Magento product, per
	 * store view), the others route for the shop through getStorefrontRoute().
	 *
	 * @param int $productId
	 * @return string '' when the shop has no page for it
	 */
	protected function getShopUrl($productId) {

		$platform = KenedoPlatform::p();
		$languageTags = array_unique(array(KText::getLanguageTag(), KenedoLanguageHelper::getMainLanguageTag()));

		$pages = method_exists($platform, 'getStorefrontProductUrls') ? $platform->getStorefrontProductUrls((int) $productId) : null;

		if (is_array($pages)) {
			return $this->pickShopUrl($pages, $languageTags[0]);
		}

		$link = 'index.php?option=com_configbox&view=product&prod_id='.(int) $productId;

		if (!method_exists($platform, 'getStorefrontRoute')) {
			return (string) KLink::getRoute($link, false);
		}

		foreach ($languageTags as $languageTag) {
			try {
				$url = (string) $platform->getStorefrontRoute($link, $languageTag);
			}
			catch (Throwable $e) {
				KLog::log('Could not build the shop address of product '.(int) $productId.' for '.$languageTag.': '.$e->getMessage(), 'warning');
				continue;
			}
			if ($url !== '') {
				return $url;
			}
		}

		return '';

	}

	/**
	 * @param array[] $entries What getStorefrontProductUrls() answers: url, language (de-DE) and default (the
	 *                         host's default store view)
	 * @param string $languageTag
	 * @return string The entry in that language, else in the same language of another country (de-AT for de-DE), else
	 *                the default one, else the first. The default one goes first where several match equally.
	 */
	protected function pickShopUrl(array $entries, $languageTag) {

		$best = '';
		$bestRank = -1;

		foreach ($entries as $entry) {
			$entryTag = (string) ($entry['language'] ?? '');
			$sameLanguage = ($entryTag !== '' && strtok($entryTag, '-') === strtok((string) $languageTag, '-'));
			$rank = ($entryTag === $languageTag ? 4 : ($sameLanguage ? 2 : 0)) + (!empty($entry['default']) ? 1 : 0);
			if ($rank > $bestRank) {
				$best = (string) $entry['url'];
				$bestRank = $rank;
			}
		}

		return $best;

	}

	/**
	 * @param int $productId
	 * @return string
	 */
	protected function getShopLinksHtml($productId) {

		$url = $this->getShopUrl($productId);

		if ($url === '') {
			return '<div class="cb-product-shop-links text-body-secondary">'.KText::_('PRODUCT_SHOP_LINK_NONE', 'This product has no page in the shop yet.').'</div>';
		}

		$text = KText::_('PRODUCT_SHOP_LINK', 'View in the shop');

		ob_start();
		?>
		<div class="cb-product-shop-links">
			<a class="btn btn-sm btn-outline-secondary cb-product-shop-link" target="_blank" rel="noopener" href="<?php echo hsc($url);?>"><?php echo hsc($text);?></a>
			<?php if (isset($this->record->published) && !$this->record->published) { ?>
				<span class="cb-product-shop-links-note text-body-secondary"><?php echo KText::_('PRODUCT_SHOP_LINK_UNPUBLISHED', 'The product is not published, so visitors cannot open this page.');?></span>
			<?php } ?>
		</div>
		<?php
		return ob_get_clean();

	}

}
