<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\TimeZones;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Http\Request;

/**
 * The zone a form posted - for the account forms that do not go through the customer model (partner
 * application, company account request, invitation, registration).
 */
class PostedZone
{
    public function __construct(protected CurrentRequest $currentRequest, protected ZoneNames $names, protected CustomerZones $customers)
    {
    }

    /**
     * @return string The posted zone of a form field, '' when missing or not a zone
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getZoneFromRequest')]
    public function get(string $fieldName = 'timezone'): string
    {
        $value = $this->currentRequest->get()->getVar($fieldName, '', Request::FROM_METHOD, Request::KIND_STRING);
        $value = \trim(\is_scalar($value) ? (string) $value : '');

        return $this->names->isValid($value) ? $value : '';
    }

    /**
     * Stores the posted zone on the customer's record. Does nothing when the form had no valid zone: a zone the
     * customer has is not cleared by a form without the field.
     */
    #[LegacyName('ConfigboxTimeZoneHelper::storeFromRequest')]
    public function store(int $customerId, string $fieldName = 'timezone'): void
    {
        $zone = $this->get($fieldName);

        if ($zone !== '' && $customerId !== 0) {
            $this->customers->set($customerId, $zone);
        }
    }
}
