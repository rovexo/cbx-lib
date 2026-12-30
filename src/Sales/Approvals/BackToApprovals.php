<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * "Back to approvals" on the pages opened from the approvals page.
 *
 * The parameter names a page of this component (approvals, or approvals.<kind> for a kind there is), never an
 * address - nothing a link from outside could set leads anywhere else. It is remembered for the page while the
 * page brings itself up to date (a form sent without a page load, a POST), and forgotten when the page is
 * opened afresh without it.
 */
class BackToApprovals
{
    public function __construct(
        protected ApprovalPageRequest $request,
        protected ApprovalLinks $links,
        protected ApprovalKinds $kinds
    ) {
    }

    /**
     * @param string $pageKey What the page is, e.g. quote_12
     * @return string The routed address of the approvals page; '' when the page was not opened from it
     */
    #[LegacyName('ConfigboxApprovals::getBackUrl')]
    public function getUrl(string $pageKey): string
    {
        $memoryKey = 'cbx_approvals_back_' . \preg_replace('/[^a-z0-9_]/i', '_', $pageKey);
        $asked = $this->request->getParameter(ApprovalLinks::BACK_PARAMETER);

        if ($asked !== '') {
            $url = $this->resolve($asked);
            $this->request->remember($memoryKey, ($url !== '') ? $asked : '');

            return $url;
        }

        if ($this->request->isUpdate()) {
            return $this->resolve($this->request->recall($memoryKey));
        }

        $this->request->forget($memoryKey);

        return '';
    }

    /**
     * @param string $value approvals | approvals.<kind>
     * @return string The routed address; '' for anything else
     */
    protected function resolve(string $value): string
    {
        if ($value === 'approvals') {
            return $this->request->route($this->links->getPageLink());
        }

        if (\str_starts_with($value, 'approvals.')) {
            $kind = \substr($value, \strlen('approvals.'));

            if ($this->kinds->get($kind) !== null) {
                return $this->request->route($this->links->getPageLink() . '&kind=' . $kind);
            }
        }

        return '';
    }
}
