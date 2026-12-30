<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * The one place calls to carriers leave the store: a list of them at the same time. Tests put a class in its place
 * that sends nothing.
 */
class CarrierTransport
{
    /** Seconds a carrier may take: a buyer waits for it */
    public const TIMEOUT_SECONDS = 8;

    public const CONNECT_TIMEOUT_SECONDS = 3;

    /**
     * @param array<int, HttpCall> $calls
     * @return array<int, HttpAnswer> Under the calls' keys
     */
    public function send(array $calls): array
    {
        $multi = curl_multi_init();
        $handles = [];

        foreach ($calls as $key => $call) {
            $handle = curl_init();
            curl_setopt_array($handle, $this->getOptions($call));
            curl_multi_add_handle($multi, $handle);
            $handles[$key] = $handle;
        }

        do {
            $status = curl_multi_exec($multi, $running);
            if ($running > 0) {
                curl_multi_select($multi, 0.2);
            }
        } while ($running > 0 && $status === CURLM_OK);

        // The outcome of each transfer: curl_error() alone misses some failures of a multi handle
        $failed = [];
        while (($info = curl_multi_info_read($multi)) !== false) {
            if ($info['result'] !== CURLE_OK) {
                $failed[\spl_object_id($info['handle'])] = (string) curl_strerror($info['result']);
            }
        }

        $answers = [];
        foreach ($handles as $key => $handle) {
            $error = $failed[\spl_object_id($handle)] ?? '';
            $code = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $answers[$key] = ($error !== '')
                ? new HttpAnswer(0, '', $error)
                : new HttpAnswer(\is_int($code) ? $code : 0, (string) curl_multi_getcontent($handle));
            curl_multi_remove_handle($multi, $handle);
        }
        curl_multi_close($multi);

        return $answers;
    }

    /**
     * @return array<int, mixed>
     */
    protected function getOptions(HttpCall $call): array
    {
        $headers = [];
        foreach ($call->headers as $name => $value) {
            $headers[] = $name . ': ' . \str_replace(["\r", "\n"], '', $value);
        }

        $options = [
            CURLOPT_URL => $call->url,
            CURLOPT_CUSTOMREQUEST => $call->method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => ($call->timeout > 0) ? $call->timeout : self::TIMEOUT_SECONDS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ];
        if ($call->body !== '') {
            $options[CURLOPT_POSTFIELDS] = $call->body;
        }

        return $options;
    }
}
