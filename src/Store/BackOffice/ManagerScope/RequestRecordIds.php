<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Http\Request;

/**
 * The record ids a back-office request names, read the way the gate needs them: every id a parameter carries,
 * in whatever shape it came.
 */
class RequestRecordIds
{
    public function __construct(protected CurrentRequest $currentRequest)
    {
    }

    /**
     * @return list<int> The record ids a request parameter names: one id, a list separated by commas, or an
     *                   array (of arrays). Without zeros and doubles
     */
    public function getIds(string $parameter): array
    {
        $value = $this->currentRequest->get()->getVar($parameter);

        if ($value === null || $value === '') {
            return [];
        }

        if (!\is_array($value)) {
            $value = \explode(',', \is_scalar($value) ? (string) $value : '');
        }

        $ids = [];

        \array_walk_recursive($value, static function (mixed $item) use (&$ids): void {
            // As PHP's own conversion read it: what is no plain value (an object put into the request) counts as 1
            $ids[] = (\is_scalar($item) || $item === null) ? (int) $item : 1;
        });

        return \array_values(\array_unique(\array_filter($ids)));
    }

    /**
     * @return list<int> The keys of a posted array (unit_price[<line id>]), as record ids. Without zeros and doubles
     */
    public function getKeys(string $parameter): array
    {
        $value = $this->currentRequest->get()->getVar($parameter);

        if (!\is_array($value)) {
            return [];
        }

        return \array_values(\array_unique(\array_filter(\array_map('\intval', \array_keys($value)))));
    }

    /**
     * @return int A parameter as a whole number; 0 when the request does not carry it
     */
    public function getInt(string $parameter): int
    {
        $value = $this->currentRequest->get()->getVar($parameter, 0, Request::FROM_METHOD, Request::KIND_INT);

        return \is_int($value) ? $value : 0;
    }

    /**
     * @return list<string> The names of everything the request carries in its address and its posted values,
     *                      the address first
     */
    public function getParameterNames(): array
    {
        $request = $this->currentRequest->get();
        $names = [];

        foreach (\array_keys(\array_merge($request->getAll(Request::FROM_QUERY), $request->getAll(Request::FROM_POST))) as $name) {
            $names[] = (string) $name;
        }

        return $names;
    }

    /**
     * Puts a value into the request, for the task to read.
     */
    public function set(string $parameter, int $value): void
    {
        $this->currentRequest->get()->set($parameter, $value);
    }
}
