<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\SignIn;

use ConfigboxApiResponse;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;

/**
 * The answer of an endpoint whose action needs a signed-in customer.
 *
 * A store replaces this class with `CbxCustom\Customer\SignIn\LoginRequired`.
 */
class LoginRequired
{
    /** The code of the 403 every endpoint answers when an action needs a signed-in customer */
    public const CODE = 'LOGIN_REQUIRED';

    public function __construct(protected LoginPages $pages, protected CurrentRequest $currentRequest)
    {
    }

    /**
     * The 403. The storefront's script recognises it by its code: it opens the sign-in modal and, after a
     * sign-in, sends the request again. `meta.loginUrl` is the sign-in page for a client without the modal;
     * it brings the visitor back to the page the request came from (its Referer, where that is this site's).
     *
     * @param string|null $detail What the visitor reads, '' for the general sentence
     */
    #[LegacyName('ConfigboxLoginHelper::getLoginRequiredResponse')]
    public function getResponse(?string $detail = ''): ConfigboxApiResponse
    {
        if ($detail === '') {
            $detail = (string) KText::_('LOGIN_REQUIRED_DETAIL', 'Please sign in to continue.');
        }

        return ConfigboxApiResponse::forbidden(self::CODE, $detail)
            ->addMeta('loginUrl', $this->pages->getUrl($this->currentRequest->get()->getServer('HTTP_REFERER')))
            ->addMeta('loginModal', true);
    }
}
