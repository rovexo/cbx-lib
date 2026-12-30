<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Orders;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The store's approval of an agent's order, as a quote's or an order's projection (the API, MCP) carries it.
 */
class StoreApprovalProjection
{
    /**
     * @param object $document A quote's or an order's row
     * @return array{status: string, requestedAt?: mixed, decidedAt?: mixed, note?: string}|null Null when
     *               the store never had to approve the document
     */
    #[LegacyName('ConfigboxAgentAccess::projectStoreApproval')]
    public function project(object $document): ?array
    {
        $values = new Row(\get_object_vars($document));
        $status = $values->string('store_approval_status');

        // An order only exists once the store approved
        if ($status === '' && !empty($values->raw('store_approval_decided_at'))) {
            $status = StoreApprovals::APPROVED;
        }

        if ($status === '') {
            return null;
        }

        $projection = ['status' => $status];

        if (!empty($values->raw('store_approval_requested_at'))) {
            $projection['requestedAt'] = $values->raw('store_approval_requested_at');
        }

        if (!empty($values->raw('store_approval_decided_at'))) {
            $projection['decidedAt'] = $values->raw('store_approval_decided_at');
        }

        if (\trim($values->string('store_approval_note')) !== '') {
            $projection['note'] = $values->string('store_approval_note');
        }

        return $projection;
    }
}
