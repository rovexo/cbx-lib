<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce;

use Rovexo\CbxCore\Customer\Area\CustomerArea;
use Rovexo\CbxCore\Customer\Partners\PartnerArea;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Framework\Session\Session;

/**
 * Where "Back" on a quote or order page leads for somebody who has an area: the page of the partner area or
 * the customer area they came from (the overview, a filtered list, a customer) - remembered for the visit, so
 * it is still right after the page reloaded itself (saving prices on a quote).
 *
 * The address comes from the Referer header and is used only when it is a page of the person's area on this
 * site - nothing a link from outside could set.
 */
class DocumentBackLinks
{
    /** What the session's keys for the remembered pages begin with */
    public const SESSION_PREFIX = 'commerce2_back_';

    public function __construct(
        protected PartnerArea $partnerArea,
        protected AddressWords $words,
        protected CurrentRequest $request,
        protected Session $session,
        protected Urls $urls,
        protected CustomerArea $customerArea
    ) {
    }

    /**
     * @param string $key What the page is, e.g. quote_12
     * @return string|null The path (and query) of the page to go back to; null for anybody without an area, and
     *                     for anybody who came from elsewhere (the checkout, an e-mail) - the caller's list then
     */
    #[LegacyName('ConfigboxCommerce2Partner::getBackUrl')]
    public function find(string $key): ?string
    {
        $inPartnerArea = $this->partnerArea->isCurrentUserIn();
        $inCustomerArea = (!$inPartnerArea && $this->isCurrentUserInCustomerArea());

        if (!$inPartnerArea && !$inCustomerArea) {
            return null;
        }

        $areaLink = $inCustomerArea ? $this->getCustomerAreaLink() : $this->partnerArea->getLink();
        $areaView = $inCustomerArea ? 'commerce2customer' : 'commerce2partner';

        $sessionKey = self::SESSION_PREFIX . preg_replace('/[^a-z0-9_]/i', '_', $key);
        $request = $this->request->get();
        $referer = $request->getServer('HTTP_REFERER');
        $host = $request->getServer('HTTP_HOST');
        $here = $request->hasServer('REQUEST_URI') ? (string) parse_url($request->getServer('REQUEST_URI'), PHP_URL_PATH) : '';
        $parts = ($referer !== '') ? parse_url($referer) : false;

        if (\is_array($parts) && isset($parts['host'], $parts['path']) && $host !== ''
            && strcasecmp($parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''), $host) === 0) {
            $query = $parts['query'] ?? '';

            // The area's own address, without what the host puts behind it (.html)
            $area = (string) parse_url($this->urls->getRoute($areaLink, false), PHP_URL_PATH);
            $area = (string) preg_replace('/\.[a-z]+$/i', '', $area);

            $inArea = !str_contains($area, 'index.php')
                ? ($area !== '' && ($parts['path'] === $area || str_starts_with($parts['path'], $area . '/') || str_starts_with($parts['path'], $area . '.')))
                : (preg_match('/(^|&)view=' . $areaView . '(&|$)/', $query) === 1);

            // The page itself is no place to go back to, and neither is another quote or order page
            $documentWords = array_unique([$this->words->get('quotes'), $this->words->get('orders'), $this->words->get('quotes', 'en'), $this->words->get('orders', 'en')]);
            $isDocument = (preg_match('#/(' . implode('|', array_map('preg_quote', $documentWords)) . ')/\d+#', $parts['path']) === 1 || preg_match('/(^|&)(quote_id|order_id)=\d/', $query) === 1);

            if ($inArea && !$isDocument && $parts['path'] !== $here) {
                $back = $parts['path'] . (($query !== '') ? '?' . $query : '');
                $this->session->set($sessionKey, $back);

                return $back;
            }
        }

        $remembered = $this->session->get($sessionKey, '');

        return (\is_string($remembered) && $remembered !== '' && $remembered[0] === '/' && !str_starts_with($remembered, '//')) ? $remembered : null;
    }

    /**
     * Whether the signed-in person's quote and order pages live inside the customer area.
     */
    protected function isCurrentUserInCustomerArea(): bool
    {
        return $this->customerArea->isCurrentUserIn();
    }

    /**
     * @return string The customer area's link, before routing
     */
    protected function getCustomerAreaLink(): string
    {
        return $this->customerArea->getLink();
    }
}
