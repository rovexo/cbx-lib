<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\MailLinks;

/**
 * The back office's addresses of the recommendations, for a mail.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationLinks`.
 */
class RecommendationLinks
{
    public function __construct(protected MailLinks $links)
    {
    }

    /**
     * @return string The back office's address of one recommendation; '' when this platform's back-office address
     *                is not known here
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getItemUrl')]
    public function getItemUrl(int $id): string
    {
        return $this->links->getBackOfficeUrl('index.php?option=com_configbox&controller=adminchatrecommendations&rec=' . $id);
    }

    /**
     * @return string The back office's address of the list; '' when it is not known here
     */
    public function getListUrl(): string
    {
        return $this->links->getBackOfficeUrl('index.php?option=com_configbox&controller=adminchatrecommendations');
    }
}
