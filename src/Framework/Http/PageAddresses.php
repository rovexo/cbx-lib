<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Sales\Commerce\AddressWords;

/**
 * The readable addresses of the storefront's pages, for a host that has no menu to hang them on: what a page's
 * address is made of in a language (write()), and what a path means (read()).
 *
 *   product list                  view=productlist&list_id=3                     /conveyors
 *   product                       view=product&prod_id=16                        /belt-conveyor
 *   a page of its configurator    view=configuratorpage&prod_id=16&page_id=25    /belt-conveyor/dimensions
 *   cart                          view=cart                                      /cart
 *   on to the checkout            view=commerce2exit&for=checkout                /cart/checkout · /cart/zur-kasse
 *   checkout                      view=commerce2checkout                         /checkout · /kasse
 *   payment                       view=commerce2payment&order_id=9               /checkout/payment/9 · /kasse/zahlung/9
 *   after the payment             view=paymentresult&outcome=thank-you&order_id=9   /thank-you/9
 *   account                       view=user                                      /user
 *   its details                   view=user&layout=editprofile                   /user/edit · /user/bearbeiten
 *   one of its orders             view=userorder&order_id=9                      /user/orders/9
 *   customer area, partner area   view=commerce2customer&tab=quotes&quote_id=12  /customer-area/quotes/12 · /kundenbereich/angebote/12
 *   legal pages                   view=terms                                     /terms
 *
 * The host puts its own parts around the path: /de/shop/<path>?<query>. Nothing here knows the present request,
 * a menu or the host: every call names its language.
 *
 * Where the words come from:
 * - products, configurator pages and product lists have theirs in the database, one per language
 *   (PageAddressRecords);
 * - the checkout's steps, the customer area and the partner area: AddressWords, one row per language, and for the
 *   steps the event onConfigboxGetStepAddressWords;
 * - the pages with one word (cart, account, the legal pages, the pages after a payment): getCoreWords(), the same
 *   in every language unless a store names its own in the event onCbxPageAddressWords.
 *
 * What has no words keeps its parameters: write() answers null and the host writes the plain address
 * (?view=...). So do links that name a task or an output mode: forms, the pages' own requests, a payment
 * provider's return address.
 *
 * Reading, in this order - the asked language's own words always first, or a product called "Cart" could not be
 * reached in a language whose cart has another word:
 *  1. the pages' words of the language asked;
 *  2. the product, list or configurator page that has the word in that language now (not published: gone);
 *  3. a word such a record had before in that language: the address moved to the present one;
 *  4. the English word, or core's word where a store changed it: moved to the language's own;
 *  5. the word of another language of the store: moved to the asked language's.
 * A word no record and no page has: null, which is a 404.
 *
 * One address per page and language: 3 to 5 answer with ReadAddress::$movedTo. The path that was asked is never
 * its own target, however it was written (capitals, percent-encoding, a slash at its end are the same address),
 * and a target that would not read back as the same page is not given at all.
 *
 * Events (KenedoObserver):
 * - onCbxPageAddressWords(array &$words, string $languageTag): the words of the pages that have one word, name
 *   (see getCoreWords()) => word. A word of small letters, digits and hyphens; anything else falls back to core's.
 *   A store that gives a page a new word adds it to the reserved words too (onConfigboxGetReservedAddressWords),
 *   or a product may get the same one and never be reached.
 * - onCbxPageAddressWrite(?WrittenAddress &$address, array $parameters, string $languageTag): before core writes.
 *   Set $address for a page of the store's own (view=customview&viewname=sizes -> "size-guide").
 * - onCbxPageAddressRead(?ReadAddress &$address, string $path, string $languageTag): before core reads; $path is
 *   in small letters, decoded, without slashes at its ends. Set $address for the path the store wrote.
 * A store that needs more replaces the class (CbxCustom\Framework\Http\PageAddresses).
 */
class PageAddresses
{
    public const EVENT_WORDS = 'onCbxPageAddressWords';
    public const EVENT_WRITE = 'onCbxPageAddressWrite';
    public const EVENT_READ = 'onCbxPageAddressRead';

    /** The event the checkout's steps have had for their words since before this class (ConfigboxStepAddresses) */
    public const EVENT_STEP_WORDS = 'onConfigboxGetStepAddressWords';

    /** @var list<string> The names in AddressWords that are the steps' (ConfigboxStepAddresses::WORD_KEYS) */
    protected const STEP_WORDS = ['checkout', 'checkout-or-quote', 'payment', 'quote', 'addresses', 'request-quote', 'quote-requested', 'save'];

    /** @var list<string> The views of the steps (ConfigboxStepAddresses::VIEWS) */
    protected const STEP_VIEWS = ['commerce2exit', 'commerce2checkout', 'commerce2addresses', 'commerce2payment', 'rfq', 'rfqthankyou', 'saveorder'];

    /** @var list<string> The ways out of the cart (the parameter `for` of view=commerce2exit) */
    protected const WAYS = ['checkout', 'quote'];

    /** @var list<string> What a payment ended with (the parameter `outcome` of view=paymentresult) */
    protected const OUTCOMES = ['thank-you', 'payment-pending', 'payment-failed'];

    /** @var list<string> The views that are one page with one word and nothing else */
    protected const PLAIN_PAGES = ['terms', 'refundpolicy', 'privacypolicy', 'withdrawalform', 'deliveryinfo', 'accessibilitystatement', 'imprint', 'partnerlocator'];

    /** A word a store may give: small letters, digits and hyphens */
    protected const WORD_FORM = '/^[a-z0-9][a-z0-9-]*$/';

    /** @var array<string, array<string, string>> Language tag => getPageWords() */
    protected array $pageWords = [];

    /** @var array<string, array<string, string>> Language tag => getStepWords() */
    protected array $stepWords = [];

    public function __construct(
        protected PageAddressRecords $records,
        protected AddressWords $words,
        protected Languages $languages,
    ) {
    }

    // ================================================================================================
    // Writing
    // ================================================================================================

    /**
     * The readable address of a page.
     *
     * @param string $link        A link of CBX: index.php?option=com_configbox&view=configuratorpage&prod_id=16,
     *                            with & or &amp; between its parameters. What stands after a # is the host's to keep
     * @param string $languageTag The language whose words to write, never the present request's by itself
     * @return WrittenAddress|null null for a link that has no words (the host writes its plain address) and for
     *                             every link that names a task or an output mode
     */
    public function write(string $link, string $languageTag): ?WrittenAddress
    {
        $parameters = $this->getParameters($link);

        unset($parameters['option'], $parameters['lang'], $parameters['Itemid']);

        if (($parameters['task'] ?? '') !== '' || ($parameters['output_mode'] ?? '') !== '') {
            return null;
        }

        // A step may be named by its controller alone (?controller=commerce2exit&cart_id=12)
        if (($parameters['view'] ?? '') === '' && \in_array($parameters['controller'] ?? '', static::STEP_VIEWS, true)) {
            $parameters = ['view' => $parameters['controller']] + $parameters;
            unset($parameters['controller']);
        }

        if (($parameters['view'] ?? '') === '') {
            return null;
        }

        /** @var WrittenAddress|null $address An observer may set it */
        $address = null;
        KenedoObserver::triggerEvent(static::EVENT_WRITE, [&$address, $parameters, $languageTag]);

        if ($address instanceof WrittenAddress) {
            return $address;
        }

        $query = $parameters;
        $words = $this->getWordsOf(\strtolower($parameters['view']), $query, $languageTag);

        if ($words === null || $words === []) {
            return null;
        }

        unset($query['view']);

        return new WrittenAddress(\implode('/', $words), $query);
    }

    /**
     * @param array<string, string> $query The link's parameters; what became a word is taken out
     * @return list<string>|null The words of the address; null for a link that has none
     */
    protected function getWordsOf(string $view, array &$query, string $languageTag): ?array
    {
        if (\in_array($view, ['productlist', 'product', 'configuratorpage'], true)) {
            return $this->getCatalogWords($view, $query, $languageTag);
        }

        if ($view === 'checkout' || \in_array($view, static::STEP_VIEWS, true)) {
            return $this->getStepWordsOf($view, $query, $languageTag);
        }

        if ($view === 'commerce2customer' || $view === 'commerce2partner') {
            return $this->getAreaWords($view, $query, $languageTag);
        }

        if ($view === 'user' || $view === 'userorder') {
            return $this->getAccountWords($view, $query, $languageTag);
        }

        switch ($view) {
            case 'cart':
                return [$this->getPageWord('cart', $languageTag)];

            case 'commerce2partnerrequest':
                return [$this->words->get('request', $languageTag)];

            case 'commerce2customerrequest':
                return [$this->words->get('company-request', $languageTag)];

            case 'invitation':
                $words = [$this->words->get('invitation', $languageTag)];
                if (\preg_match('/^[a-f0-9]{64}$/', $query['token'] ?? '') === 1) {
                    $words[] = $query['token'];
                    unset($query['token']);
                }

                return $words;

            case 'paymentresult':
                if (!\in_array($query['outcome'] ?? '', static::OUTCOMES, true)) {
                    return null;
                }
                $words = [$this->getPageWord($query['outcome'], $languageTag)];
                if ($this->toId($query['order_id'] ?? '') > 0) {
                    $words[] = (string) $this->toId($query['order_id']);
                }
                unset($query['outcome'], $query['order_id']);

                return $words;
        }

        return \in_array($view, static::PLAIN_PAGES, true) ? [$this->getPageWord($view, $languageTag)] : null;
    }

    /**
     * Product lists, products and the pages of their configurators: the words they have in the database.
     *
     * @param array<string, string> $query
     * @return list<string>|null
     */
    protected function getCatalogWords(string $view, array &$query, string $languageTag): ?array
    {
        if ($view === 'productlist') {
            $word = $this->records->getWord(PageAddressRecords::PRODUCT_LIST, $this->toId($query['list_id'] ?? ''), $languageTag);

            if ($word === '') {
                // The store's main list, or a list without a word in this language: its id stays a parameter
                return [$this->getPageWord('productlist', $languageTag)];
            }
            unset($query['list_id']);

            return [$word];
        }

        $productId = $this->toId($query['prod_id'] ?? '');
        $productWord = $this->records->getWord(PageAddressRecords::PRODUCT, $productId, $languageTag);

        if ($productWord === '') {
            return null;
        }

        if ($view === 'product') {
            unset($query['prod_id']);

            return [$productWord];
        }

        // A link to the configurator without a page leads to its first
        $pageId = $this->toId($query['page_id'] ?? '');
        $pageWord = $this->records->getWord(PageAddressRecords::PAGE, ($pageId > 0) ? $pageId : $this->records->getFirstPageId($productId), $languageTag);

        if ($pageWord === '') {
            return null;
        }
        unset($query['prod_id'], $query['page_id']);

        return [$productWord, $pageWord];
    }

    /**
     * The way from the cart to the paid order (ConfigboxStepAddresses has the whole story). A cart's id is in the
     * address only for a cart that is not the visitor's own current one.
     *
     * @param array<string, string> $query
     * @return list<string>|null
     */
    protected function getStepWordsOf(string $view, array &$query, string $languageTag): ?array
    {
        $cart = $this->getPageWord('cart', $languageTag);
        $checkout = $this->getStepWord('checkout', $languageTag);
        $cartId = $this->toId($query['cart_id'] ?? '');
        $otherCart = ($cartId > 0 && $cartId !== $this->getCurrentCartId()) ? [(string) $cartId] : [];

        switch ($view) {
            case 'checkout':
                return [$checkout];

            case 'commerce2exit':
                $way = \in_array($query['for'] ?? '', static::WAYS, true) ? $query['for'] : 'checkout-or-quote';
                unset($query['cart_id'], $query['for']);

                return [$cart, ...$otherCart, $this->getStepWord($way, $languageTag)];

            case 'commerce2checkout':
                $quoteId = $this->toId($query['quote_id'] ?? '');
                if ($quoteId > 0) {
                    unset($query['quote_id'], $query['cart_id']);

                    return [$checkout, $this->getStepWord('quote', $languageTag), (string) $quoteId];
                }
                unset($query['cart_id']);

                return [$checkout, ...$otherCart];

            case 'commerce2addresses':
                // Without a cart it is the address book, which is a tab of the customer area
                if ($cartId <= 0) {
                    return null;
                }
                unset($query['cart_id'], $query['checkout']);

                return [$checkout, $this->getStepWord('addresses', $languageTag), ...$otherCart];

            case 'commerce2payment':
                $orderId = $this->toId($query['order_id'] ?? '');
                if ($orderId <= 0) {
                    return null;
                }
                unset($query['order_id']);

                return [$checkout, $this->getStepWord('payment', $languageTag), (string) $orderId];

            case 'rfq':
                unset($query['cart_id']);

                return [$cart, ...$otherCart, $this->getStepWord('request-quote', $languageTag)];

            case 'saveorder':
                unset($query['cart_id']);

                return [$cart, ...$otherCart, $this->getStepWord('save', $languageTag)];

            case 'rfqthankyou':
                $orderId = $this->toId($query['order_id'] ?? '');
                if ($orderId <= 0) {
                    return null;
                }
                unset($query['order_id']);

                return [$cart, $this->getStepWord('quote-requested', $languageTag), (string) $orderId];
        }

        return null;
    }

    /**
     * The customer area and the partner area: the area's word, then the tab, a record's number and what to do
     * with it (/partner-area/quotes/12/pdf).
     *
     * @param array<string, string> $query
     * @return list<string>
     */
    protected function getAreaWords(string $view, array &$query, string $languageTag): array
    {
        $words = [$this->words->get($this->getAreaName($view), $languageTag)];
        $tab = $query['tab'] ?? '';

        if ($tab === '' || $tab === 'overview') {
            unset($query['tab']);

            return $words;
        }

        // A tab that is no plain name stays a parameter, and what is to be done there with it
        if (\preg_match('/^[a-z]+$/', $tab) !== 1) {
            return $words;
        }

        $words[] = $this->words->get($tab, $languageTag);
        unset($query['tab']);

        $idName = $this->getAreaIdNames($view)[$tab] ?? '';

        if ($idName !== '' && $this->toId($query[$idName] ?? '') > 0) {
            $words[] = (string) $this->toId($query[$idName]);
            unset($query[$idName]);
        }

        if (\preg_match('/^[a-z][a-z-]*$/', $query['act'] ?? '') === 1) {
            $words[] = $this->words->get($query['act'], $languageTag);
            unset($query['act']);
        }

        return $words;
    }

    /**
     * The visitor's account: /user, its details at /user/edit, one of its orders at /user/orders/9.
     *
     * @param array<string, string> $query
     * @return list<string>|null
     */
    protected function getAccountWords(string $view, array &$query, string $languageTag): ?array
    {
        $account = $this->getPageWord('user', $languageTag);

        if ($view === 'userorder') {
            $orderId = $this->toId($query['order_id'] ?? '');
            if ($orderId <= 0) {
                return null;
            }
            unset($query['order_id']);

            return [$account, $this->words->get('orders', $languageTag), (string) $orderId];
        }

        if (($query['layout'] ?? '') === 'editprofile') {
            unset($query['layout']);

            return [$account, $this->words->get('edit', $languageTag)];
        }

        return [$account];
    }

    // ================================================================================================
    // Reading
    // ================================================================================================

    /**
     * What a path means.
     *
     * @param string $path        The path below the shop's own, without the language's part: "oak-desk/dimensions".
     *                            '' is the shop's first page. Capitals, percent-encoding and slashes at its ends
     *                            make no other address of it
     * @param string $languageTag The language of the address (the host knows it from its own part of the path)
     * @return ReadAddress|null null for a path that is no page: a 404
     */
    public function read(string $path, string $languageTag): ?ReadAddress
    {
        $raw = $this->getSegments($path);

        if ($raw === null) {
            return null;
        }

        if ($raw === []) {
            return new ReadAddress([]);
        }

        $segments = \array_map(static fn (string $segment): string => \mb_strtolower($segment, 'UTF-8'), $raw);
        $asked = \implode('/', $segments);

        /** @var ReadAddress|null $address An observer may set it */
        $address = null;
        KenedoObserver::triggerEvent(static::EVENT_READ, [&$address, $asked, $languageTag]);

        if ($address instanceof ReadAddress) {
            return $address;
        }

        // 1. The pages' words of this language
        $parameters = $this->readPages($segments, $raw, $languageTag, true);

        if ($parameters !== null) {
            return new ReadAddress($parameters);
        }

        // 2. The record that has the word in this language now
        $record = $this->readRecords($segments, $languageTag);

        if ($record !== null) {
            return $record;
        }

        // 3. A word a record had before, 4. the English word or core's
        $parameters = $this->readFormerRecords($segments, $languageTag) ?? $this->readPages($segments, $raw, $languageTag, false);

        if ($parameters !== null) {
            return $this->getMoved($parameters, $asked, $languageTag);
        }

        // 5. Another language's word
        foreach ($this->getOtherLanguageTags($languageTag) as $otherTag) {
            $parameters = $this->readPages($segments, $raw, $otherTag, true);

            if ($parameters !== null) {
                return $this->getMoved($parameters, $asked, $languageTag);
            }

            $record = $this->readRecords($segments, $otherTag);

            if ($record !== null) {
                return $record->isGone ? $record : $this->getMoved($record->parameters, $asked, $languageTag);
            }
        }

        return null;
    }

    /**
     * A page that was reached by a path that is not its own in this language: where it is. The target is given
     * only when it is another path than the one asked and reads back as the same page - a visitor is never sent
     * in a circle, and never on to somewhere else.
     *
     * @param array<string, string> $parameters
     */
    protected function getMoved(array $parameters, string $asked, string $languageTag): ReadAddress
    {
        $written = $this->write('index.php?' . \http_build_query($parameters), $languageTag);

        if ($written === null || $written->query !== [] || $written->path === '') {
            return new ReadAddress($parameters);
        }

        $target = \explode('/', \mb_strtolower($written->path, 'UTF-8'));

        if (\implode('/', $target) === $asked) {
            return new ReadAddress($parameters);
        }

        $back = $this->readPages($target, $target, $languageTag, true);

        if ($back === null) {
            $record = $this->readRecords($target, $languageTag);
            $back = ($record !== null && !$record->isGone) ? $record->parameters : null;
        }

        return ($back == $parameters) ? new ReadAddress($parameters, $written->path) : new ReadAddress($parameters);
    }

    /**
     * The pages whose words are not a record's: the steps, the areas, the account, the pages with one word.
     *
     * @param list<string> $segments The words of the path in small letters
     * @param list<string> $raw      The same as they were written
     * @param bool         $strict   Only the language's own words; without it the English word and core's count too
     * @return array<string, string>|null The parameters; null when the path is none of these pages
     */
    protected function readPages(array $segments, array $raw, string $languageTag, bool $strict): ?array
    {
        $count = \count($segments);
        $first = $segments[0];

        foreach (static::OUTCOMES as $outcome) {
            if ($this->isPageWord($first, $outcome, $languageTag, $strict)) {
                if ($count === 1) {
                    return ['view' => 'paymentresult', 'outcome' => $outcome];
                }

                return ($count === 2 && \ctype_digit($segments[1])) ? ['view' => 'paymentresult', 'outcome' => $outcome, 'order_id' => $this->toNumber($segments[1])] : null;
            }
        }

        if ($this->isWord($first, 'request', $languageTag, $strict)) {
            return ($count === 1) ? ['view' => 'commerce2partnerrequest'] : null;
        }

        if ($this->isWord($first, 'company-request', $languageTag, $strict)) {
            return ($count === 1) ? ['view' => 'commerce2customerrequest'] : null;
        }

        if ($this->isWord($first, 'invitation', $languageTag, $strict)) {
            if ($count > 2) {
                return null;
            }
            $token = ($count === 2) ? (string) \preg_replace('/[^a-f0-9]/', '', $segments[1]) : '';

            return ['view' => 'invitation'] + (($token !== '') ? ['token' => $token] : []);
        }

        foreach (['commerce2partner', 'commerce2customer'] as $view) {
            if ($this->isWord($first, $this->getAreaName($view), $languageTag, $strict)) {
                return $this->readArea($view, \array_slice($segments, 1), $languageTag, $strict);
            }
        }

        $step = $this->readSteps($segments, $languageTag, $strict);

        if ($step !== null) {
            return $step;
        }

        if ($this->isPageWord($first, 'user', $languageTag, $strict)) {
            return $this->readAccount(\array_slice($segments, 1), $languageTag, $strict);
        }

        if ($count === 1) {
            foreach (['productlist', 'cart', ...static::PLAIN_PAGES] as $view) {
                if ($this->isPageWord($first, $view, $languageTag, $strict)) {
                    return ['view' => $view];
                }
            }
        }

        // What a payment provider calls, where its address was written in words once
        if ($count === 3 && $first === 'ipn' && $segments[1] === 'processipn') {
            return ['controller' => 'ipn', 'task' => 'processipn', 'connector_name' => $raw[2]];
        }

        return null;
    }

    /**
     * @param list<string> $segments
     * @return array<string, string>|null
     */
    protected function readSteps(array $segments, string $languageTag, bool $strict): ?array
    {
        $first = $segments[0];
        $words = \array_slice($segments, 1);
        $count = \count($words);
        $is = fn (string $word, string $name): bool => $this->isWord($word, $name, $languageTag, $strict);

        if ($count >= 1 && $this->isPageWord($first, 'cart', $languageTag, $strict)) {
            // .../cart/checkout, and the same with another cart's number in front: .../cart/12/checkout
            $cartId = ($count === 2 && \ctype_digit($words[0])) ? ['cart_id' => $this->toNumber($words[0])] : [];
            $word = ($count === 1) ? $words[0] : (($cartId !== []) ? $words[1] : '');

            if ($word !== '') {
                if ($is($word, 'checkout-or-quote')) {
                    return ['view' => 'commerce2exit'] + $cartId;
                }

                foreach (static::WAYS as $way) {
                    if ($is($word, $way)) {
                        return ['view' => 'commerce2exit', 'for' => $way] + $cartId;
                    }
                }

                if ($is($word, 'request-quote')) {
                    return ['view' => 'rfq'] + $cartId;
                }

                if ($is($word, 'save')) {
                    return ['view' => 'saveorder'] + $cartId;
                }
            }

            if ($count === 2 && \ctype_digit($words[1]) && $is($words[0], 'quote-requested')) {
                return ['view' => 'rfqthankyou', 'order_id' => $this->toNumber($words[1])];
            }

            return null;
        }

        if (!$is($first, 'checkout')) {
            return null;
        }

        if ($count === 0) {
            // A product or a list that had this word before it was the checkout's keeps it
            if ($first !== 'checkout' && $this->readRecords($segments, $languageTag) !== null) {
                return null;
            }

            // The word alone: the checkout's controller decides which checkout the store has
            return ['view' => 'checkout'];
        }

        if ($count === 1 && \ctype_digit($words[0])) {
            return ['view' => 'commerce2checkout', 'cart_id' => $this->toNumber($words[0])];
        }

        if ($count === 2 && \ctype_digit($words[1]) && $is($words[0], 'quote')) {
            return ['view' => 'commerce2checkout', 'quote_id' => $this->toNumber($words[1])];
        }

        if ($count === 2 && \ctype_digit($words[1]) && $is($words[0], 'payment')) {
            return ['view' => 'commerce2payment', 'order_id' => $this->toNumber($words[1])];
        }

        if (($count === 1 || ($count === 2 && \ctype_digit($words[1]))) && $is($words[0], 'addresses')) {
            return ['view' => 'commerce2addresses', 'checkout' => '1'] + (($count === 2) ? ['cart_id' => $this->toNumber($words[1])] : []);
        }

        return null;
    }

    /**
     * @param list<string> $rest The words after the area's own
     * @return array<string, string>|null
     */
    protected function readArea(string $view, array $rest, string $languageTag, bool $strict): ?array
    {
        $parameters = ['view' => $view];

        if ($rest === []) {
            return $parameters;
        }

        $tab = $this->getNameOf($rest[0], $languageTag, $strict);

        if ($tab === null) {
            return null;
        }

        $parameters['tab'] = $tab;
        $idName = $this->getAreaIdNames($view)[$tab] ?? '';
        $next = 1;

        // A number is the record; a word is what to do (addresses/new)
        if ($idName !== '' && isset($rest[1]) && \ctype_digit($rest[1])) {
            $parameters[$idName] = $this->toNumber($rest[1]);
            $next = 2;
        }

        if (isset($rest[$next])) {
            $act = $this->getNameOf($rest[$next], $languageTag, $strict);

            if ($act === null) {
                return null;
            }
            $parameters['act'] = $act;
            $next++;
        }

        return isset($rest[$next]) ? null : $parameters;
    }

    /**
     * @param list<string> $rest The words after the account's own
     * @return array<string, string>|null
     */
    protected function readAccount(array $rest, string $languageTag, bool $strict): ?array
    {
        if ($rest === []) {
            return ['view' => 'user'];
        }

        if (\count($rest) === 1 && $this->isWord($rest[0], 'edit', $languageTag, $strict)) {
            return ['view' => 'user', 'layout' => 'editprofile'];
        }

        if (\count($rest) === 2 && \ctype_digit($rest[1]) && $this->isWord($rest[0], 'orders', $languageTag, $strict)) {
            return ['view' => 'userorder', 'order_id' => $this->toNumber($rest[1])];
        }

        return null;
    }

    /**
     * The product, the product list or the configurator page that has these words in a language now. One word is
     * a product or a list (they share their words; a product wins), two are a product and one of its pages.
     *
     * @param list<string> $segments
     * @return ReadAddress|null Gone when the record is not shown any more; null when no record has the words
     */
    protected function readRecords(array $segments, string $languageTag): ?ReadAddress
    {
        if (\count($segments) > 2) {
            return null;
        }

        $productId = $this->records->findId(PageAddressRecords::PRODUCT, $segments[0], $languageTag);

        if (\count($segments) === 1) {
            if ($productId > 0) {
                return new ReadAddress(['view' => 'product', 'prod_id' => (string) $productId], null, !$this->records->isShown(PageAddressRecords::PRODUCT, $productId));
            }

            $listId = $this->records->findId(PageAddressRecords::PRODUCT_LIST, $segments[0], $languageTag);

            return ($listId > 0)
                ? new ReadAddress(['view' => 'productlist', 'list_id' => (string) $listId], null, !$this->records->isShown(PageAddressRecords::PRODUCT_LIST, $listId))
                : null;
        }

        $pageId = ($productId > 0) ? $this->records->findPageId($productId, $segments[1], $languageTag) : 0;

        if ($pageId <= 0) {
            return null;
        }

        return new ReadAddress(
            ['view' => 'configuratorpage', 'prod_id' => (string) $productId, 'page_id' => (string) $pageId],
            null,
            !$this->records->isShown(PageAddressRecords::PRODUCT, $productId) || !$this->records->isShown(PageAddressRecords::PAGE, $pageId)
        );
    }

    /**
     * The record that HAD these words in a language (and is still shown): its old addresses lead to the new one.
     *
     * @param list<string> $segments
     * @return array<string, string>|null
     */
    protected function readFormerRecords(array $segments, string $languageTag): ?array
    {
        if (\count($segments) === 1) {
            $former = $this->records->findFormer([PageAddressRecords::PRODUCT, PageAddressRecords::PRODUCT_LIST], $segments[0], $languageTag);

            if ($former === null) {
                return null;
            }

            return ($former[0] === PageAddressRecords::PRODUCT)
                ? ['view' => 'product', 'prod_id' => (string) $former[1]]
                : ['view' => 'productlist', 'list_id' => (string) $former[1]];
        }

        if (\count($segments) !== 2) {
            return null;
        }

        $productId = $this->records->findId(PageAddressRecords::PRODUCT, $segments[0], $languageTag);

        if ($productId <= 0) {
            $productId = $this->records->findFormer([PageAddressRecords::PRODUCT], $segments[0], $languageTag)[1] ?? 0;
        }

        if ($productId <= 0) {
            return null;
        }

        $pageId = $this->records->findPageId($productId, $segments[1], $languageTag);

        if ($pageId <= 0) {
            $pageId = $this->records->findFormer([PageAddressRecords::PAGE], $segments[1], $languageTag, $productId)[1] ?? 0;
        }

        return ($pageId > 0) ? ['view' => 'configuratorpage', 'prod_id' => (string) $productId, 'page_id' => (string) $pageId] : null;
    }

    // ================================================================================================
    // The words
    // ================================================================================================

    /**
     * @return array<string, string> The pages that have one word in every language, name => word: the views
     *                               productlist, cart, user and PLAIN_PAGES, and the three OUTCOMES of a payment
     */
    protected function getCoreWords(): array
    {
        $words = ['productlist' => 'productlist', 'cart' => 'cart', 'user' => 'user', 'partnerlocator' => 'dealer-locator'];

        foreach ([...static::PLAIN_PAGES, ...static::OUTCOMES] as $name) {
            $words += [$name => $name];
        }

        return $words;
    }

    /**
     * @return array<string, string> getCoreWords() as the store has them in a language (EVENT_WORDS)
     */
    protected function getPageWords(string $languageTag): array
    {
        if (isset($this->pageWords[$languageTag])) {
            return $this->pageWords[$languageTag];
        }

        $core = $this->getCoreWords();
        $words = $core;

        KenedoObserver::triggerEvent(static::EVENT_WORDS, [&$words, $languageTag]);

        return $this->pageWords[$languageTag] = $this->getValidWords($words, $core);
    }

    protected function getPageWord(string $name, string $languageTag): string
    {
        return $this->getPageWords($languageTag)[$name] ?? $name;
    }

    /**
     * @return array<string, string> The steps' words of a language, as a store may have changed them
     *                               (EVENT_STEP_WORDS)
     */
    protected function getStepWords(string $languageTag): array
    {
        if (isset($this->stepWords[$languageTag])) {
            return $this->stepWords[$languageTag];
        }

        $core = [];

        foreach (static::STEP_WORDS as $name) {
            $core[$name] = $this->words->get($name, $languageTag);
        }

        $words = $core;

        KenedoObserver::triggerEvent(static::EVENT_STEP_WORDS, [&$words, $languageTag]);

        return $this->stepWords[$languageTag] = $this->getValidWords($words, $core);
    }

    protected function getStepWord(string $name, string $languageTag): string
    {
        return $this->getStepWords($languageTag)[$name] ?? $this->words->get($name, $languageTag);
    }

    /**
     * @param mixed                 $words What an event left of the words
     * @param array<string, string> $core
     * @return array<string, string> Every name of $core, with the store's word where it is one
     */
    protected function getValidWords(mixed $words, array $core): array
    {
        $valid = [];

        foreach ($core as $name => $coreWord) {
            $word = (\is_array($words) && \is_string($words[$name] ?? null)) ? \strtolower(\trim($words[$name])) : '';
            $valid[$name] = (\preg_match(static::WORD_FORM, $word) === 1) ? $word : $coreWord;
        }

        return $valid;
    }

    /**
     * Whether a word of a path is the word of a name in AddressWords (a step's, an area's, "edit", "orders").
     *
     * @param bool $strict Only the language's own word; without it the English word and core's count too
     */
    protected function isWord(string $word, string $name, string $languageTag, bool $strict): bool
    {
        if ($word === '') {
            return false;
        }

        $own = \in_array($name, static::STEP_WORDS, true) ? $this->getStepWord($name, $languageTag) : $this->words->get($name, $languageTag);

        return $word === $own || (!$strict && $this->words->isWord($word, $name, $languageTag));
    }

    /**
     * Whether a word of a path is the word of one of the pages of getCoreWords().
     */
    protected function isPageWord(string $word, string $name, string $languageTag, bool $strict): bool
    {
        return $word === $this->getPageWord($name, $languageTag) || (!$strict && $word === ($this->getCoreWords()[$name] ?? null));
    }

    /**
     * The name a word below an area stands for: a tab (quotes) or what to do (pdf). A word AddressWords does not
     * know is its own name (a form's target, a tab of the store's own).
     *
     * @return string|null null when reading strictly and the word is known, but not this language's
     */
    protected function getNameOf(string $word, string $languageTag, bool $strict): ?string
    {
        $name = \array_search($word, $this->words->getAll($languageTag), true);

        if ($name !== false) {
            return (string) $name;
        }

        $name = $this->words->getKey($word, $languageTag);

        return ($strict && $this->words->get($name, $languageTag) !== $word) ? null : $name;
    }

    // ================================================================================================
    // Small things
    // ================================================================================================

    /**
     * @return string The name of an area's own word in AddressWords
     */
    protected function getAreaName(string $view): string
    {
        return ($view === 'commerce2partner') ? 'area' : 'customer-area';
    }

    /**
     * @return array<string, string> Tab => the parameter a number after the tab's word is. The areas' controllers
     *                               have the same list (getIdNames()); a tab of a store's own is added in both
     */
    protected function getAreaIdNames(string $view): array
    {
        return ($view === 'commerce2partner')
            ? ['quotes' => 'quote_id', 'orders' => 'order_id', 'customers' => 'customer_party_id', 'savedcarts' => 'saved_id']
            : ['quotes' => 'quote_id', 'orders' => 'order_id', 'addresses' => 'address_id', 'savedcarts' => 'saved_id'];
    }

    /**
     * @return int The visitor's current cart, 0 for none. Its number is left out of the steps' addresses
     */
    protected function getCurrentCartId(): int
    {
        return (int) \ConfigboxStepAddresses::getCurrentCartId();
    }

    /**
     * @return list<string> The store's other languages, in its own order
     */
    protected function getOtherLanguageTags(string $languageTag): array
    {
        $tags = [];

        foreach (\array_keys($this->languages->getLanguages()) as $tag) {
            if (\strcasecmp((string) $tag, $languageTag) !== 0) {
                $tags[] = (string) $tag;
            }
        }

        return $tags;
    }

    /**
     * @return array<string, string> The link's parameters in their order; one in brackets (filter[state]=open)
     *                               keeps its name as it is written
     */
    protected function getParameters(string $link): array
    {
        $link = \str_replace('&amp;', '&', $link);
        $start = \strpos($link, '?');
        $query = ($start === false) ? '' : \substr($link, $start + 1);
        $end = \strpos($query, '#');

        \parse_str(($end === false) ? $query : \substr($query, 0, $end), $read);

        return $this->getFlat($read, '');
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<string, string>
     */
    protected function getFlat(array $values, string $outer): array
    {
        $flat = [];

        foreach ($values as $name => $value) {
            $name = ($outer === '') ? (string) $name : $outer . '[' . $name . ']';

            if (\is_array($value)) {
                $flat += $this->getFlat($value, $name);
            } elseif (\is_scalar($value)) {
                $flat[$name] = (string) $value;
            }
        }

        return $flat;
    }

    /**
     * @return list<string>|null The words of a path as they were written, decoded; [] for the shop's first page,
     *                           null for a path with an empty word in its middle
     */
    protected function getSegments(string $path): ?array
    {
        $path = \trim(\str_contains($path, '%') ? \rawurldecode($path) : $path);
        $path = \trim($path, '/');

        if ($path === '') {
            return [];
        }

        $segments = \explode('/', $path);

        return \in_array('', $segments, true) ? null : $segments;
    }

    /**
     * @return int A record's number out of a parameter; 0 for anything that is none
     */
    protected function toId(string $value): int
    {
        return \ctype_digit($value) ? (int) $value : 0;
    }

    /**
     * @return string A number of a path as a parameter carries it: without zeros in front
     */
    protected function toNumber(string $digits): string
    {
        return (string) (int) $digits;
    }
}
