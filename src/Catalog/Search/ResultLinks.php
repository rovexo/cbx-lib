<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use Rovexo\CbxCore\Catalog\Assignments\PageAssignments;
use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * Where a search result leads and which picture it shows.
 */
class ResultLinks
{
    public function __construct(protected PageAssignments $pages, protected TranslatedTexts $texts, protected Paths $paths)
    {
    }

    /**
     * The place the product's card in a list leads to: the configurator, else the detail page. A product with neither
     * leads to the first list it is in, and one in no list to CBX's product page, which shows every published product.
     *
     * As a plain address on purpose: an index is filled in the back office, on the command line or in an API request,
     * where a readable address comes out for the wrong application. The host makes it when it shows the result.
     *
     * @param string $detailsPageType The product's `product_details_page_type`
     * @param list<int> $listIds The published lists the product is in
     */
    public function getRoute(int $productId, string $detailsPageType, array $listIds, string $languageTag): string
    {
        $language = '&lang=' . \rawurlencode($languageTag);
        $pageIds = $this->pages->getIdsOfProduct($productId);

        if ($pageIds !== []) {
            return 'index.php?option=com_configbox&view=configuratorpage&prod_id=' . $productId . '&page_id=' . \reset($pageIds) . $language;
        }

        if ($detailsPageType === 'cms_page') {
            // Every language may have a page of its own
            $url = \trim($this->texts->get(TranslatedTexts::PRODUCT_DETAILS_URL, $productId, $languageTag));

            if ($url !== '') {
                return $url;
            }
        }

        if ($detailsPageType !== 'configbox_page' && $listIds !== []) {
            return 'index.php?option=com_configbox&view=productlist&list_id=' . $listIds[0] . $language;
        }

        return 'index.php?option=com_configbox&view=product&prod_id=' . $productId . $language;
    }

    /**
     * Made from FOLDERS and not from the address of the data folder: that has whatever the current request has as its
     * base, and the command line has none. An index lives longer than the request that filled it.
     *
     * @param string $fileName The product's `prod_image`
     * @return string The path from the site's root (components/...); '' without a picture, or when the data folder is outside the root
     */
    public function getImagePath(string $fileName): string
    {
        $fileName = \trim($fileName);

        if ($fileName === '') {
            return '';
        }

        $root = \rtrim(\str_replace('\\', '/', $this->paths->getRootDirectory()), '/') . '/';
        $file = \str_replace('\\', '/', $this->paths->getDirDataStore()) . '/public/product_images/' . $fileName;

        return \str_starts_with($file, $root) ? \substr($file, \strlen($root)) : '';
    }
}
