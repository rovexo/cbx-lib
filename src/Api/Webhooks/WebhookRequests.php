<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use ConfigboxAgentCommerceWebhooks;
use ConfigboxCustomerWebhooks;
use ConfigboxSecretStore;
use KenedoValidationException;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The HTTP request of a delivery: the frozen payload, the signature headers, the subscription's own headers. It
 * builds the request and hands it to WebhookTransport, which is the only class that sends.
 *
 * It asks the classes from before the namespaces: ConfigboxSecretStore (the secret and the headers are stored
 * encrypted), ConfigboxCustomerWebhooks (a customer's own webhook, and the check of its address) and
 * ConfigboxAgentCommerceWebhooks (the headers of an agent commerce protocol's webhook).
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookRequests`.
 */
class WebhookRequests
{
    public function __construct(
        protected WebhookSignatures $signatures,
        protected WebhookTransport $transport,
        protected WebhookClock $clock
    ) {
    }

    /**
     * @param object $subscription A #__cbx_webhooks row
     * @param object $delivery     A #__cbx_webhook_deliveries row, before the attempt is counted
     * @return array{status: int, body: string, error: string}
     */
    public function send(object $subscription, object $delivery): array
    {
        $webhook = new Row(get_object_vars($subscription));
        $row = new Row(get_object_vars($delivery));

        $url = $webhook->string('url');
        $body = $row->string('payload');
        $timestamp = $this->clock->getUnixTime();
        $secret = $this->decrypt($webhook->string('secret'));

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: ConfigBox-Webhooks/1',
            'X-CBX-Event: ' . $row->string('event'),
            'X-CBX-Delivery: ' . $row->int('id'),
            'X-CBX-Webhook: ' . $webhook->int('id'),
            'X-CBX-Attempt: ' . ($row->int('attempts') + 1),
            'X-CBX-Signature: ' . $this->signatures->sign($secret, $timestamp, $body),
        ];

        // A customer's own webhook: https to an address on the public internet, checked on every attempt and
        // pinned for the connection (a name that answers differently the second time cannot slip in), the
        // certificate always verified, nothing but the signed body and its headers.
        if ($this->isCustomersOwn($subscription)) {
            try {
                $target = $this->checkCustomerUrl($url);
            } catch (KenedoValidationException $e) {
                return ['status' => 0, 'body' => '', 'error' => $e->getMessage()];
            }

            return $this->transport->post($url, $body, $headers, true, $target['host'] . ':' . $target['port'] . ':' . (str_contains($target['ip'], ':') ? '[' . $target['ip'] . ']' : $target['ip']));
        }

        $format = $webhook->has('payload_format') ? $webhook->string('payload_format') : '';

        if (\in_array($format, ['acp', 'ucp'], true)) {
            $headers = $this->getAgentCommerceHeaders($format, $secret, $timestamp, $body, $url, $row->int('id'));
        }

        foreach ($this->parseHeaders($this->decrypt($webhook->string('headers'))) as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }

        return $this->transport->post($url, $body, $headers, $webhook->string('verify_ssl') !== '0');
    }

    /**
     * The subscription's extra headers, one `Name: value` per line. A line without a colon and a name with
     * anything but letters, digits and hyphens are left out; a name given twice keeps its last value.
     *
     * @return array<string, string> name => value
     */
    #[LegacyName('ConfigboxWebhookHelper::parseHeaders')]
    public function parseHeaders(string $text): array
    {
        $headers = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $line, 2);
            $name = trim($name);

            if ($name !== '' && preg_match('/^[A-Za-z0-9\-]+$/', $name)) {
                $headers[$name] = trim($value);
            }
        }

        return $headers;
    }

    /**
     * @param string $stored A value as the secret store keeps it; a plain text is given back as it is
     * @return string The value in the clear; '' for one that cannot be read
     */
    protected function decrypt(string $stored): string
    {
        return (string) ConfigboxSecretStore::decrypt($stored);
    }

    /**
     * @return bool Whether the webhook is a customer's or a sales partner's own, not the store's
     */
    protected function isCustomersOwn(object $subscription): bool
    {
        return (bool) ConfigboxCustomerWebhooks::isOwned($subscription);
    }

    /**
     * The address of a customer's own webhook, checked: https, and on the public internet.
     *
     * @return array{host: string, port: string, ip: string}
     * @throws KenedoValidationException
     */
    protected function checkCustomerUrl(string $url): array
    {
        $target = new Row((array) ConfigboxCustomerWebhooks::checkUrl($url));

        return ['host' => $target->string('host'), 'port' => $target->string('port'), 'ip' => $target->string('ip')];
    }

    /**
     * @param string $format acp or ucp
     * @return list<string> The header lines of an agent commerce protocol's order webhook
     */
    protected function getAgentCommerceHeaders(string $format, string $secret, int $timestamp, string $body, string $url, int $deliveryId): array
    {
        $headers = [];

        foreach (ConfigboxAgentCommerceWebhooks::headers($format, $secret, $timestamp, $body, $url, $deliveryId) as $line) {
            $headers[] = (string) $line;
        }

        return $headers;
    }
}
