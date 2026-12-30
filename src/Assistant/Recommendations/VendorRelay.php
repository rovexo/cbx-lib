<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use ConfigboxChatVendorRelayHelper;
use ConfigboxRecommendationVendorSend;

/**
 * The way to the software vendor, for the recommendations: whether the automatic relay is on, and sending by
 * hand. This is the one place of the recommendations that makes a request to another server.
 *
 * It asks the classes from before the namespaces (ConfigboxChatVendorRelayHelper and
 * ConfigboxRecommendationVendorSend); when they have moved, this one asks their services.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\VendorRelay`.
 */
class VendorRelay
{
    /**
     * @return bool Whether new recommendations for the software vendor are sent without anybody reading them first
     *              (Settings > AI assistant: the relay is on and has an address)
     */
    public function isAutomatic(): bool
    {
        return (bool) ConfigboxChatVendorRelayHelper::isEnabled();
    }

    /**
     * Sends one recommendation now.
     *
     * @return array{ok: bool, hubId: int|null, status: string, message: string} hubId: the vendor's number for it;
     *                                                                           status: sent, rejected or failed
     */
    public function sendOne(int $id): array
    {
        $result = (array) $this->handOne($id);
        $hubId = $result['hubId'] ?? null;

        return [
            'ok' => !empty($result['ok']),
            'hubId' => is_numeric($hubId) ? (int) $hubId : null,
            'status' => \is_scalar($result['status'] ?? null) ? (string) $result['status'] : '',
            'message' => \is_scalar($result['message'] ?? null) ? (string) $result['message'] : '',
        ];
    }

    /**
     * Sends several, in as few requests as they fit in.
     *
     * @param list<int> $ids
     * @return array{sent: array<int, int|null>, failed: array<int, string>} sent: id => the vendor's number;
     *                                                                       failed: id => why
     */
    public function sendMany(array $ids): array
    {
        $result = (array) $this->handMany($ids);
        $sent = [];
        $failed = [];

        foreach ((array) ($result['sent'] ?? []) as $id => $hubId) {
            $sent[(int) $id] = is_numeric($hubId) ? (int) $hubId : null;
        }

        foreach ((array) ($result['failed'] ?? []) as $id => $why) {
            $failed[(int) $id] = \is_scalar($why) ? (string) $why : '';
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * @return mixed What the class that sends by hand answers for one
     */
    protected function handOne(int $id): mixed
    {
        return ConfigboxRecommendationVendorSend::sendOne($id);
    }

    /**
     * @param list<int> $ids
     * @return mixed What the class that sends by hand answers for several
     */
    protected function handMany(array $ids): mixed
    {
        return ConfigboxRecommendationVendorSend::sendMany($ids);
    }
}
