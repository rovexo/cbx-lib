<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Security;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Framework\Session\Session;
use Rovexo\CbxCore\Framework\Session\SessionStart;

/**
 * The form token: a secret per visitor session that a page puts into the forms that change something, and
 * that the task receiving the form checks. It is the guard against another site making a signed-in visitor's
 * browser post to the shop (cross-site request forgery).
 *
 * The token is kept in ConfigBox's session, so it works the same on every host. A form carries it as the
 * hidden field FIELD_NAME (getHiddenField()); a script sends it as the header HEADER_NAME on every request
 * (configbox/server does), and puts the field into the page's POST forms.
 *
 * Everything is read from the request that is being answered (CurrentRequest) and from the session of the
 * container: never from PHP's superglobals. So a host that hands in a `Request` of its own and binds its own
 * `Session` gets the same check.
 *
 * It is NOT the host's own token (Framework\Platform\Csrf: Joomla's form token, which the back-office forms
 * also print). That one is never asked here: a request that carries only the host's token is refused.
 *
 * Who asks: RequestGuard, for every task that changes something; and tasks that check a token themselves.
 *
 * @see RequestGuard
 */
class FormTokens
{
    /** The field of a form that carries the token */
    public const FIELD_NAME = 'cb_form_token';

    /** The header a script sends the token in (a page of another site cannot set it on a request here) */
    public const HEADER_NAME = 'X-CB-Form-Token';

    /** HEADER_NAME as a request's server values name it */
    public const HEADER_SERVER_KEY = 'HTTP_X_CB_FORM_TOKEN';

    /** The key of the token in the session (context `default`) */
    public const SESSION_KEY = 'cb_form_token';

    /** How many random bytes a new token is made of; written out it is a third longer */
    public const TOKEN_BYTES = 24;

    public function __construct(
        protected CurrentRequest $currentRequest,
        protected Session $session,
        protected Urls $urls,
        protected SessionStart $sessionStart,
    ) {
    }

    /**
     * @return string This session's token; made the first time it is asked for
     */
    #[LegacyName('ConfigboxFormTokenHelper::getToken')]
    public function getToken(): string
    {
        $token = $this->getSessionToken();

        if ($token === '') {
            $token = $this->makeToken();
            $this->session->set(self::SESSION_KEY, $token);
        }

        return $token;
    }

    /**
     * The hidden input that carries the token, ready to print. Every POST form of ConfigBox prints it itself:
     * the page's script arms forms too, but only once it has loaded, and a form sent before that (a quick
     * click, a slow connection) would go without the token and be refused.
     *
     * Nothing on a page that a cache in front of the host may give to other visitors
     * (Urls::isPageSharedByCache()): one visitor's token must not reach the next. There the scripts arm the
     * form once they have the session's token.
     *
     * Nor on a page drawn on a provisional session (SessionStart, the configurator page of a new visitor): the
     * token would be nobody's. The script configbox/configurationsession arms the forms once the session is
     * started, and holds a form that is sent before.
     */
    #[LegacyName('ConfigboxFormTokenHelper::getHiddenField')]
    public function getHiddenField(): string
    {
        if ($this->urls->isPageSharedByCache() || $this->sessionStart->isProvisional()) {
            return '';
        }

        return '<input type="hidden" name="' . self::FIELD_NAME . '" value="' . \hsc($this->getToken()) . '" />';
    }

    /**
     * Whether the request carries this session's token: in the field FIELD_NAME among the posted values, or in
     * the header HEADER_NAME.
     *
     * Either one will do: a page can carry a field from before the session's token changed while its script
     * already sends the current one in the header. A session that has no token yet has no valid one: nothing
     * is made here. The method of the request is not looked at; RequestGuard asks for a POST first.
     *
     * NOT in the query string: an address ends up in the browser's history, in the web server's log and in the
     * Referer of the next page, and a secret has no place there. A request whose address carries the
     * field has no field at all, also when it posts one as well: some hosts add an address's values to
     * the posted ones (Joomla does for every POST), so a field among the posted values may be the address's. The
     * header counts in any case.
     *
     * A field that came as a list (`cb_form_token[]=...`) is no token.
     */
    #[LegacyName('ConfigboxFormTokenHelper::requestHasValidToken')]
    public function requestHasValidToken(): bool
    {
        $token = $this->getSessionToken();

        if ($token === '') {
            return false;
        }

        foreach ($this->getSentTokens($this->currentRequest->get()) as $sent) {
            if ($sent !== '' && \hash_equals($token, $sent)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string What to tell somebody whose form came without a valid token: in practice a page that
     *                was open while the session ended
     */
    #[LegacyName('ConfigboxFormTokenHelper::getRefusalMessage')]
    public function getRefusalMessage(): string
    {
        return (string) KText::_('FORM_TOKEN_INVALID', 'This page was open for a long time and is no longer valid. Please reload it and try again.');
    }

    /**
     * @return string The token the session holds; '' when it has none (or holds something that is no text)
     */
    protected function getSessionToken(): string
    {
        $token = $this->session->get(self::SESSION_KEY, '');

        return \is_scalar($token) ? (string) $token : '';
    }

    /**
     * @return list<string> What the request sent as its token: the field, then the header
     */
    protected function getSentTokens(Request $request): array
    {
        // Not with the field in the address (see requestHasValidToken()). And asked raw first: a list is no
        // token, and the request's reading as a text would refuse it with a TypeError
        $field = ($request->has(self::FIELD_NAME, Request::FROM_QUERY) || \is_array($request->getVar(self::FIELD_NAME, null, Request::FROM_POST)))
            ? ''
            : $request->getVar(self::FIELD_NAME, '', Request::FROM_POST, Request::KIND_STRING);

        return [
            \is_string($field) ? $field : '',
            $request->getServer(self::HEADER_SERVER_KEY),
        ];
    }

    /**
     * @return string A new random token in base64url: the alphabet that passes a form field, a header and a
     *                query string unchanged
     */
    protected function makeToken(): string
    {
        return \rtrim(\strtr(\base64_encode(\random_bytes(self::TOKEN_BYTES)), '+/', '-_'), '=');
    }
}
