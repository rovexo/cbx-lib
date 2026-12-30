<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use KLog;
use ReflectionFunction;
use Rovexo\CbxCore\Framework\Http\Legacy\LegacyHtmlFilter;

/**
 * One request: its query, its posted values, the two merged (what PHP calls $_REQUEST), the values of the
 * web server, the cookies and the uploaded files.
 *
 * The request of the page being served is `Cbx::get(Request::class)`; a service takes it in its
 * constructor. Unless a host handed in its own, that one is a GlobalsRequest: PHP's superglobals, read
 * and written in place. `KRequest` asks the same object, so both always see the same values.
 *
 * A request made from arrays (a test, a host with a request object of its own, a task run inside another
 * request) keeps what it was given and touches no superglobal.
 *
 * IT CAN BE WRITTEN TO (`set()`), and stays the same object for the whole request. Services are made
 * once per request and keep the request they were given; a request that could only be replaced by a
 * changed copy would leave each of them with the copy from before. For a task run inside another request
 * there are two ways: take `getSnapshot()`, `set()` what the task shall read and put the snapshot back
 * afterwards (everything that holds the request sees the task's values meanwhile), or hand the task a
 * request of its own (`duplicate()`).
 *
 * WHAT A VALUE IS READ AS (the fourth argument of `getVar()`, and the typed getters):
 *
 * - `string`: the text as it came. Text that is not UTF-8 comes out as ''. (It is passed through
 *   htmlspecialchars() and back, as it always was. That changes nothing else but a written-out `&lt;` or
 *   `&gt;`, which comes out as `<` or `>`.) Nothing is removed: escape it where it is shown.
 * - `int`, `float`: PHP's cast.
 * - `html`: through the HTML filter, which drops scripts and what is not allowed (HtmlFilter).
 * - `array`: the value if it is a list, a list of the one value otherwise.
 * - `raw`: untouched.
 *
 * A value that is not there (or is NULL) gives the default as it was passed, whatever the kind.
 */
class Request
{
    /** The query and the posted values together; with PHP's superglobals, $_REQUEST */
    public const FROM_REQUEST = 'REQUEST';

    /** The same as FROM_REQUEST when reading. When writing: the part the request's method names */
    public const FROM_METHOD = 'METHOD';

    public const FROM_QUERY = 'GET';

    public const FROM_POST = 'POST';

    public const FROM_COOKIE = 'COOKIE';

    public const FROM_FILES = 'FILES';

    public const KIND_STRING = 'string';

    public const KIND_INT = 'int';

    public const KIND_FLOAT = 'float';

    public const KIND_HTML = 'html';

    public const KIND_ARRAY = 'array';

    public const KIND_RAW = 'raw';

    /** The answer goes out alone: data, or a piece of a page for a script */
    public const OUTPUT_ALONE = 'view_only';

    /** The answer goes into an HTML document of its own, without the host's page (a dialog) */
    public const OUTPUT_DOCUMENT = 'in_html_doc';

    /** The answer goes into the host's page */
    public const OUTPUT_PAGE = 'in_platform_output';

    /*
     * The six parts have no declared type on purpose. GlobalsRequest makes them references to PHP's
     * superglobals, and a reference to a typed property passes the type on to the variable: a host that
     * assigns something odd to $_REQUEST would get a TypeError in its own code.
     */

    /** @var array<array-key, mixed> */
    protected $query;

    /** @var array<array-key, mixed> */
    protected $post;

    /** @var array<array-key, mixed> The query and the posted values together */
    protected $input;

    /** @var array<array-key, mixed> */
    protected $server;

    /** @var array<array-key, mixed> */
    protected $cookies;

    /** @var array<array-key, mixed> */
    protected $files;

    /** Whether the host added backslashes to the values; null until asked (isSlashed()) */
    protected ?bool $slashed;

    /**
     * @param array<array-key, mixed> $query
     * @param array<array-key, mixed> $post
     * @param array<array-key, mixed> $server What the web server set: REQUEST_METHOD, REMOTE_ADDR, HTTP_... for the headers
     * @param array<array-key, mixed> $cookies
     * @param array<array-key, mixed> $files In the shape of $_FILES
     * @param array<array-key, mixed>|null $input The query and the posted values together; null for "the posted values over the query"
     * @param bool $slashed Whether the values carry backslashes the host added (WordPress does that to PHP's superglobals):
     *                      reading takes them off, set() adds them. Never the files.
     * @param HtmlFilter|null $htmlFilter What getHtml() cleans with; null for the component's own
     */
    public function __construct(
        array $query = [],
        array $post = [],
        array $server = [],
        array $cookies = [],
        array $files = [],
        ?array $input = null,
        bool $slashed = false,
        protected ?HtmlFilter $htmlFilter = null,
    ) {
        $this->query = $query;
        $this->post = $post;
        $this->input = $input ?? $post + $query;
        $this->server = $server;
        $this->cookies = $cookies;
        $this->files = $files;
        $this->slashed = $slashed;
    }

    /**
     * The request PHP received: its superglobals, read and written in place. What other code writes to
     * $_GET, $_POST or $_REQUEST shows here at once, and what is set() here shows there.
     */
    public static function fromGlobals(?HtmlFilter $htmlFilter = null): GlobalsRequest
    {
        return new GlobalsRequest($htmlFilter);
    }

    /**
     * A value of the request, read as a kind (see the class comment).
     *
     * This is the busiest method of the component (a large configurator page asks thousands of times), so
     * it does its work in one place.
     *
     * @param mixed $default What to give when there is no such value; given as it is, not read as the kind
     * @param string $from FROM_REQUEST (also FROM_METHOD), FROM_QUERY, FROM_POST, FROM_COOKIE, FROM_FILES; in any case.
     *                     Anything else reads as FROM_REQUEST.
     * @param string $kind One of the KIND_ constants. Another one is logged as an error and gives ''.
     */
    public function getVar(int|string $key, mixed $default = null, string $from = self::FROM_METHOD, string $kind = self::KIND_RAW): mixed
    {
        // The parts as they are usually named, without a call; getPart() knows the other spellings
        switch ($from) {
            case self::FROM_METHOD:
            case self::FROM_REQUEST:
                $value = $this->input[$key] ?? null;
                break;

            case self::FROM_QUERY:
                $value = $this->query[$key] ?? null;
                break;

            case self::FROM_POST:
                $value = $this->post[$key] ?? null;
                break;

            default:
                $value = $this->getPart($from)[$key] ?? null;
        }

        if ($value === null) {
            return $default;
        }

        if (($this->slashed ?? $this->isSlashed()) && \strtoupper($from) !== self::FROM_FILES) {
            $value = $this->stripSlashes($value);
        }

        switch ($kind) {
            case self::KIND_STRING:
                // Not a text: what htmlspecialchars() made of it before this file had strict types
                $text = \is_string($value) ? \htmlspecialchars($value, ENT_NOQUOTES) : self::loosely('htmlspecialchars', $value, ENT_NOQUOTES);

                return \str_replace(['&amp;', '&lt;', '&gt;'], ['&', '<', '>'], \is_string($text) ? $text : '');

            case self::KIND_INT:
                return \is_string($value) ? (int) $value : self::loosely('intval', $value);

            case self::KIND_FLOAT:
                return \is_string($value) ? (float) $value : self::loosely('floatval', $value);

            case self::KIND_RAW:
                return $value;

            case self::KIND_ARRAY:
                return \is_array($value) ? $value : [$value];

            case self::KIND_HTML:
                return $this->filterHtml($value);
        }

        KLog::log('Unknown sanitationType "' . $kind . '" selected. Returning nothing.', 'error');

        return '';
    }

    /**
     * Whether there is such a value. A value that is NULL counts as not there, as it does for every getter.
     */
    public function has(int|string $key, string $from = self::FROM_METHOD): bool
    {
        return isset($this->getPart($from)[$key]);
    }

    /**
     * @return string|null The text as it came (KIND_STRING); the default when there is none
     */
    public function getString(int|string $key, ?string $default = null, string $from = self::FROM_METHOD): ?string
    {
        $value = $this->getVar($key, null, $from, self::KIND_STRING);

        return \is_string($value) ? $value : $default;
    }

    /**
     * @return int|null The value as a whole number; the default when there is none
     */
    public function getInt(int|string $key, ?int $default = null, string $from = self::FROM_METHOD): ?int
    {
        $value = $this->getVar($key, null, $from, self::KIND_INT);

        return \is_int($value) ? $value : $default;
    }

    /**
     * @return float|null The value as a number; the default when there is none
     */
    public function getFloat(int|string $key, ?float $default = null, string $from = self::FROM_METHOD): ?float
    {
        $value = $this->getVar($key, null, $from, self::KIND_FLOAT);

        return \is_float($value) ? $value : $default;
    }

    /**
     * A name: a controller, a task, a view, a format. The text without its blanks.
     *
     * @return string '' when there is no value and no default
     */
    public function getKeyword(int|string $key, ?string $default = null, string $from = self::FROM_METHOD): string
    {
        return \str_replace(' ', '', $this->getString($key, $default, $from) ?? '');
    }

    /**
     * @return string|null The value with the HTML left that an editor may have made (KIND_HTML); the default when there is none
     */
    public function getHtml(int|string $key, ?string $default = null, string $from = self::FROM_METHOD): ?string
    {
        $value = $this->getVar($key, null, $from, self::KIND_HTML);

        return \is_string($value) ? $value : $default;
    }

    /**
     * @param array<array-key, mixed> $default
     * @return array<array-key, mixed> The value if it is a list, a list of the one value otherwise; the default when there is none
     */
    public function getArray(int|string $key, array $default = [], string $from = self::FROM_METHOD): array
    {
        $value = $this->getVar($key, null, $from, self::KIND_ARRAY);

        return \is_array($value) ? $value : $default;
    }

    /**
     * An uploaded file, as PHP describes it (name, type, tmp_name, error, size).
     *
     * @param array<array-key, mixed> $default
     * @return array<array-key, mixed> The description; the default when no file was uploaded under the key
     */
    public function getFile(int|string $key, array $default = []): array
    {
        $file = $this->files[$key] ?? null;

        return (\is_array($file) && !empty($file['tmp_name'])) ? $file : $default;
    }

    /**
     * @param string $from As for getVar()
     * @return array<array-key, mixed> All values of a part, untouched (without the host's backslashes)
     */
    public function getAll(string $from = self::FROM_METHOD): array
    {
        $values = $this->getPart($from);

        if (($this->slashed ?? $this->isSlashed()) && \strtoupper($from) !== self::FROM_FILES) {
            /** @var array<array-key, mixed> $values */
            $values = $this->stripSlashes($values);
        }

        return $values;
    }

    /**
     * Puts a value into the request, for every getter to read.
     *
     * It always goes into the query and the posted values together (FROM_REQUEST), and besides into one of
     * the two: the one named, or with FROM_METHOD the one the request's method names (POST or GET; neither
     * for any other method or none).
     *
     * @param string $from FROM_METHOD, FROM_QUERY or FROM_POST, in capitals
     */
    public function set(int|string $key, mixed $value, string $from = self::FROM_METHOD): void
    {
        // Like everything else in a request of a host that adds backslashes: reading takes one layer off
        if ($this->slashed ?? $this->isSlashed()) {
            $value = $this->addSlashes($value);
        }

        if ($from === self::FROM_METHOD) {
            $from = $this->getMethod();
        }

        if ($from === self::FROM_POST) {
            $this->post[$key] = $value;
        }

        if ($from === self::FROM_QUERY) {
            $this->query[$key] = $value;
        }

        $this->input[$key] = $value;
    }

    /**
     * Where the answer goes, as the request asks for it: alone, into a document of its own, or into the host's page.
     *
     * @return self::OUTPUT_*
     */
    public function getOutputMode(): string
    {
        $asked = $this->getString('output_mode');

        if (\in_array($asked, [self::OUTPUT_ALONE, self::OUTPUT_DOCUMENT, self::OUTPUT_PAGE], true)) {
            return $asked;
        }

        if ($this->getInt('ajax_sub_view') || \in_array($this->getString('format'), ['raw', 'json'], true)) {
            return self::OUTPUT_ALONE;
        }

        if ($this->getInt('in_modal') === 1 || $this->getVar('tmpl') === 'component') {
            return self::OUTPUT_DOCUMENT;
        }

        return self::OUTPUT_PAGE;
    }

    /**
     * @return string The request's method in capitals (GET, POST ...); '' when there is none (the command line)
     */
    public function getMethod(): string
    {
        $method = $this->server['REQUEST_METHOD'] ?? null;

        return \is_string($method) ? \strtoupper($method) : '';
    }

    /**
     * A value the web server set (in PHP: $_SERVER), without the host's backslashes.
     */
    public function getServer(string $key, string $default = ''): string
    {
        $value = $this->server[$key] ?? null;

        if ($value === null) {
            return $default;
        }

        if ($this->slashed ?? $this->isSlashed()) {
            $value = $this->stripSlashes($value);
        }

        if (\is_string($value)) {
            return $value;
        }

        $text = self::loosely('strval', $value);

        return \is_string($text) ? $text : '';
    }

    public function hasServer(string $key): bool
    {
        return isset($this->server[$key]);
    }

    /**
     * A request header, trimmed; '' when the request has none.
     *
     * @param string $name As written in HTTP, in any case: 'Idempotency-Key'
     */
    public function getHeader(string $name): string
    {
        return \trim($this->getServer('HTTP_' . \strtoupper(\str_replace('-', '_', $name))));
    }

    /**
     * A copy of what set() can write: the query, the posted values and the two together. For
     * restoreSnapshot().
     *
     * It is for running a task inside another request (the console and the MCP server run several tasks in
     * one process): take a snapshot, set() what the task shall read, run it, put the snapshot back. The
     * task then leaves nothing behind for the next one, whatever it wrote itself. The cookies, the files
     * and the server's values are not in it: nothing writes them through here.
     *
     * @return array{GET: array<array-key, mixed>, POST: array<array-key, mixed>, REQUEST: array<array-key, mixed>} Do not read it: the shape may change
     */
    public function getSnapshot(): array
    {
        return ['GET' => $this->query, 'POST' => $this->post, 'REQUEST' => $this->input];
    }

    /**
     * Puts back what getSnapshot() took, dropping everything written since.
     *
     * @param array<array-key, mixed> $snapshot
     * @return bool False when it is no snapshot: the request is left as it is
     */
    public function restoreSnapshot(array $snapshot): bool
    {
        foreach (['GET', 'POST', 'REQUEST'] as $part) {
            if (!isset($snapshot[$part]) || !\is_array($snapshot[$part])) {
                return false;
            }
        }

        $this->query = $snapshot['GET'];
        $this->post = $snapshot['POST'];
        $this->input = $snapshot['REQUEST'];

        return true;
    }

    /**
     * A request of its own with what this one holds now, or with other parts in the place of some: for a
     * task that gets a request to itself. What is written to it stays in it, also when this one is PHP's.
     *
     * @param array<array-key, mixed>|null $query Plain values; null for this request's
     * @param array<array-key, mixed>|null $post
     * @param array<array-key, mixed>|null $server
     * @param array<array-key, mixed>|null $cookies
     * @param array<array-key, mixed>|null $files
     */
    public function duplicate(?array $query = null, ?array $post = null, ?array $server = null, ?array $cookies = null, ?array $files = null): Request
    {
        $slashed = $this->slashed ?? $this->isSlashed();

        // What is handed in is plain; in a request whose values carry the host's backslashes it gets them too
        $own = fn (?array $given, array $current): array => ($given === null) ? $current : ($slashed ? (array) $this->addSlashes($given) : $given);

        return new self(
            $own($query, $this->query),
            $own($post, $this->post),
            $own($server, $this->server),
            $own($cookies, $this->cookies),
            $files ?? $this->files,
            // Without a new query or new posted values the two together stay: set() may have put values there only
            ($query === null && $post === null) ? $this->input : null,
            $slashed,
            $this->htmlFilter,
        );
    }

    /**
     * @return array<array-key, mixed> The values of a part as they are held
     */
    protected function getPart(string $from): array
    {
        switch (\strtoupper($from)) {
            case self::FROM_POST:
                return $this->post;

            case self::FROM_QUERY:
                return $this->query;

            case self::FROM_COOKIE:
                return $this->cookies;

            case self::FROM_FILES:
                return $this->files;
        }

        return $this->input;
    }

    /**
     * Whether the values carry backslashes the host added. Asked when a value is first read.
     */
    protected function isSlashed(): bool
    {
        return $this->slashed ??= false;
    }

    /**
     * Texts only. A NULL or a number among the values stays what it is: stripslashes() would make '' of a
     * NULL, and a record's empty joins are NULL (the entity API puts a stored record into the request
     * before an update).
     */
    protected function stripSlashes(mixed $value): mixed
    {
        if (\is_array($value)) {
            return \array_map([$this, 'stripSlashes'], $value);
        }

        return \is_string($value) ? \stripslashes($value) : $value;
    }

    protected function addSlashes(mixed $value): mixed
    {
        if (\is_array($value)) {
            return \array_map([$this, 'addSlashes'], $value);
        }

        return \is_string($value) ? \addslashes($value) : $value;
    }

    /**
     * @return mixed The value itself when it is blank, cleaned HTML otherwise
     */
    protected function filterHtml(mixed $value): mixed
    {
        $trimmed = \is_string($value) ? \trim($value) : self::loosely('trim', $value);

        // Nothing to clean, and the filter's library stays unloaded
        if ($trimmed == '') {
            return $value;
        }

        if (!\is_string($value)) {
            $text = self::loosely('strval', $value);
            $value = \is_string($text) ? $text : '';
        }

        return ($this->htmlFilter ??= new LegacyHtmlFilter())->filter($value);
    }

    /**
     * Calls a PHP function the way a file without strict types does: a number or a truth value becomes
     * the text the function wants, and what cannot (a list where a text is expected) fails with the
     * function's own TypeError. Values put in with set() can be of any type, and callers of KRequest got
     * this before the request became an object.
     *
     * @param callable-string $function
     */
    protected static function loosely(string $function, mixed ...$arguments): mixed
    {
        // A function that PHP calls itself (here through reflection) is not held to this file's strict types
        return (new ReflectionFunction($function))->invoke(...$arguments);
    }
}
