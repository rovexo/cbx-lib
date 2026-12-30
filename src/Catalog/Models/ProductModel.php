<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxCacheHelper;
use ConfigboxModelReviews;
use ConfigboxProductData;
use ConfigboxProductMediaHelper;
use ConfigboxRecordPage;
use ConfigboxStorefrontCatalogHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Products\FormerAddresses;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Http\Responses;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function substr;
use function trim;
use function var_export;

#[LegacyName('ConfigboxModelProduct')]
class ProductModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'product';

    /**
     * @param int $productId
     * @deprecated will be removed in CB 4.0. Use ConfigboxModelConfiguratorpage::getPages instead
     *
     * @return ConfigboxRecordPage[]
     */
    public function getPages($productId)
    {
        return KenedoModel::getModel('ConfigboxModelConfiguratorpage')->getPages($productId);
    }

    /**
     * @param int $productId
     * @return ConfigboxProductData|null
     * @throws Exception without an id
     */
    public function getProduct($productId)
    {
        if (!$productId) {
            $msg = 'Product requested without a valid product ID. $productId was ' . var_export($productId, true);
            KLog::log($msg, 'error');
            throw new Exception($msg, 500);
        }

        return ConfigboxCacheHelper::getProduct($productId);
    }

    /**
     * An address whose words nobody has now: finds the product and the page it means (FormerAddresses) and sends the
     * visitor to their address of today. Without a find the request goes on as it is.
     *
     * The words come from the router: $GLOBALS['productLabel'] and $GLOBALS['pageLabel'].
     *
     * @return bool False for a page that is neither a product's nor the configurator
     */
    public function fixLabels()
    {
        $productId = KRequest::getInt('prod_id', 0);
        $productWord = $this->getAddressWord('productLabel');
        $pageWord = $this->getAddressWord('pageLabel');
        $languageTag = KText::getLanguageTag();
        $addresses = Cbx::get(FormerAddresses::class);
        $isPageMissing = KRequest::getInt('page_id', 0) === 0 && $pageWord !== '';
        $product = null;

        if ($productId === 0 && $productWord !== '') {
            $product = $addresses->findProduct($productWord, $languageTag);

            if ($product === null) {
                return true;
            }

            $productId = $product['id'];
        } elseif (!$isPageMissing) {
            return true;
        }

        // The product was found by a word it had, or by its word in another language; the page's own word may be right
        $pageId = $product !== null ? $addresses->findCurrentPage($productId, $pageWord) : 0;
        $pageId = $pageId ?: $addresses->findPage($productId, $pageWord, $languageTag, $product['foundIn'] ?? null);

        if ($product === null && $pageId === 0) {
            return true;
        }

        KLog::log('The address with the words "' . $productWord . '" and "' . $pageWord . '" means product ' . $productId . ' and page ' . $pageId);
        KRequest::setVar('prod_id', $productId);

        if ($pageId) {
            KRequest::setVar('page_id', $pageId);
        }

        return $this->redirectToAddress();
    }

    /**
     * @param string $name productLabel or pageLabel
     */
    protected function getAddressWord(string $name): string
    {
        $word = $GLOBALS[$name] ?? '';

        return \is_scalar($word) ? (string) $word : '';
    }

    /**
     * To the address of the product or the page the request is about now, if it is not there already.
     *
     * @return bool False for a page that is neither a product's nor the configurator
     */
    protected function redirectToAddress(): bool
    {
        $view = KRequest::getKeyword('view', '');
        $url = 'index.php?option=com_configbox&view=' . $view . '&prod_id=' . KRequest::getInt('prod_id', 0);

        if ($view === 'configuratorpage') {
            $url .= '&page_id=' . KRequest::getInt('page_id', 0);
        } elseif ($view !== 'product') {
            KLog::log('View is neither product or configuratorpage.', 'error', KText::_('A system error occured.'));

            return false;
        }

        $address = KLink::getRoute($url, false);
        $request = Cbx::get(Request::class);
        $scheme = KenedoPlatform::p()->requestUsesHttps() ? 'https' : 'http';

        if ($address !== $scheme . '://' . $request->getServer('HTTP_HOST') . $request->getServer('REQUEST_URI')) {
            KLog::log('Redirecting to "' . $address . '"');
            // Ends the task with the redirect as its response (through the platform when no kernel runs it)
            Cbx::get(Kernel::class)->endTask(Cbx::get(Responses::class)->redirect($address, 301));
        }

        return true;
    }

    /**
     * @param int $productId
     * @param bool $withReviews Whether the page shows the product's reviews - only then search engines may be told of them
     * @return array<string, mixed> The product as JSON-LD; empty when it is not there
     * @throws Exception without an id
     */
    public function getStructuredData($productId, $withReviews = false)
    {

        $product = $this->getProduct($productId);

        if ($product === null) {
            return [];
        }

        // setup json-ld output variable
        $productJsonLdModel = [
            '@context'		=> 'http://schema.org',
            '@type' 		=> 'Product',
            'name' 			=> $product->title,
            'image' 		=> $product->prod_image_href,
        ];

        // Every picture of the product: the product image first, then the media gallery's pictures.
        // schema.org takes a list here; a product with one picture keeps the single URL it always had.
        $images = ConfigboxProductMediaHelper::getImageUrls($product);

        if (count($images) > 1) {
            $productJsonLdModel['image'] = $images;
        }

        if (!empty($product->description)) {
            $productJsonLdModel['description'] = $product->description;
        }

        if (!empty($product->sku)) {
            $productJsonLdModel['sku'] = $product->sku;
        }

        if ($withReviews) {
            $productJsonLdModel += $this->getReviewsJsonLd($product);
        }

        // Where the product is, what a purchasing system knows it by, and the offer - what a buying
        // agent reads off the page.
        $productJsonLdModel = ConfigboxStorefrontCatalogHelper::extendJsonLd($productJsonLdModel, $product);

        // json-ld output array
        return $productJsonLdModel;

    }

    /**
     * @param ConfigboxProductData $product
     * @return array<string, mixed> aggregateRating and review of the approved reviews; empty where reviews are off or there are none
     */
    protected function getReviewsJsonLd($product)
    {

        if (empty($product->showReviews)) {
            return [];
        }

        $model = KenedoModel::getModel(ConfigboxModelReviews::class);
        $info = $model->getRatingInfoProduct($product->id);
        $jsonLd = [];

        if ($info['average'] !== null) {
            $jsonLd['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => $info['average'],
                'reviewCount' => $info['count'],
            ];
        }

        foreach ($model->getReviews($product->id) as $review) {

            $entry = [
                '@type' => 'Review',
                'author' => ['@type' => 'Person', 'name' => $review->name],
                'datePublished' => substr((string) $review->date_created, 0, 10),
                'reviewBody' => trim((string) $review->comment),
            ];

            // "No rating" is not a rating of zero stars
            if ((float) $review->rating > 0) {
                $entry['reviewRating'] = ['@type' => 'Rating', 'ratingValue' => (float) $review->rating];
            }

            if (!empty($review->language_tag)) {
                $entry['inLanguage'] = $review->language_tag;
            }

            $jsonLd['review'][] = $entry;
        }

        return $jsonLd;

    }

}
