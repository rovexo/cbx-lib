<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use ConfigboxCompanyFromRequest;

/**
 * The company made while an account request is approved, from the whole company form.
 *
 * It asks the class from before the namespaces (ConfigboxCompanyFromRequest). A store replaces this class with
 * `CbxCustom\Sales\Approvals\CompaniesFromRequests`.
 */
class CompaniesFromRequests
{
    /**
     * @param object $data What the company form sent (ConfigboxCompanyFromRequest::readPosted())
     * @return int The company's id
     */
    public function create(string $type, object $request, object $data): int
    {
        $companyId = ConfigboxCompanyFromRequest::create($type, $request, $data);

        return \is_scalar($companyId) ? (int) $companyId : 0;
    }

    /**
     * Refuses (KenedoValidationException) a person who belongs to a company already.
     */
    public function assertPersonIsFree(string $type, object $request): void
    {
        ConfigboxCompanyFromRequest::assertPersonIsFree($type, $request);
    }
}
