<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxRecommendationWorkflow;
use KenedoPlatform;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPeople;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeptElsewhere;
use Rovexo\CbxCore\Framework\Properties\Storing\PlainArrays;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function defined;
use function in_array;
use function is_array;
use function json_encode;
use function sprintf;

defined('CB_VALID_ENTRY') or die();

/**
 * Who gets the recommendations from the conversations with the AI assistant: per audience (catalog
 * & marketing, product owner, developers, the whole team) a list of user accounts - picked like the
 * approvers (3.8.290). The software vendor is no audience of people: it is the Insights Hub relay.
 *
 * No column and no table of its own - kept by ConfigboxRecommendationWorkflow in the Commerce settings
 * (`recommendation_recipients`). Reuses the list of accounts of Settings › Approvals (tmpl/accountlist.php,
 * assets/javascript/properties/accountList.js).
 *
 * On a record the value is the map: audience => {users: [ids]}. An API write takes the same map and
 * replaces it as a whole; the form posts every audience it shows.
 *
 * @see ConfigboxRecommendationWorkflow
 */
#[LegacyName('KenedoPropertyRecommendationrecipients')]
class RecommendationrecipientsProperty extends KenedoProperty
{
    use KeptElsewhere;

    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/accountList::initOnce'];
    }

    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/accountlist.css'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return [
            'type' => 'object',
            'description' => 'Audience => the accounts that get its recommendations. Audiences: catalog, product-owner, developers, team (the software vendor\'s go to the Insights Hub relay, not to people). `users`: platform user ids - any account of the site. Writing replaces the whole map.',
            'additionalProperties' => [
                'type' => 'object',
                'properties' => [
                    'users' => ['type' => 'array', 'items' => ['type' => ['number', 'string']]],
                ],
            ],
        ];
    }

    /**
     * @return string[] audience => label, in the screen's order
     */
    public static function getRows()
    {
        $labels = ConfigboxRecommendationWorkflow::getAudienceLabels();
        $rows = [];
        foreach (ConfigboxRecommendationWorkflow::AUDIENCES as $audience) {
            $rows[$audience] = isset($labels[$audience]) ? $labels[$audience] : $audience;
        }
        return $rows;
    }

    /**
     * The form posts `<name>[<audience>][users][]` per account listed and `<name>[__sent]`. Nothing
     * posted at all means "not part of this request".
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        if (Cbx::get(Request::class)->getVar($this->propertyName) === null) {
            $data->{$this->propertyName} = null;
            return;
        }

        $posted = Cbx::get(Request::class)->getArray($this->propertyName);
        unset($posted['__sent']);

        $config = [];
        foreach (ConfigboxRecommendationWorkflow::AUDIENCES as $audience) {
            $config[$audience] = isset($posted[$audience]) ? $posted[$audience] : ['users' => []];
        }

        $data->{$this->propertyName} = $config;
    }

    /**
     * @param object $data
     * @return true
     * @throws KenedoValidationException for an audience that does not exist or e-mail addresses
     */
    public function check($data)
    {
        $config = $data->{$this->propertyName} ?? null;

        if ($config === null) {
            return true;
        }

        $config = Cbx::get(PlainArrays::class)->of($config);

        if (!is_array($config)) {
            throw KenedoValidationException::forProperty($this, KText::_('RECOMMENDATION_RECIPIENTS_INVALID', 'The recipients could not be read.'));
        }

        foreach ($config as $audience => $entry) {
            if (!in_array((string) $audience, ConfigboxRecommendationWorkflow::AUDIENCES, true)) {
                throw KenedoValidationException::forProperty($this, sprintf(KText::_('RECOMMENDATION_RECIPIENTS_UNKNOWN_AUDIENCE', 'There is no group "%s". The software vendor gets its recommendations through the vendor relay, not through people.'), (string) $audience));
            }
            if (is_array($entry) && !empty($entry['emails'])) {
                throw KenedoValidationException::forProperty($this, KText::_('RECOMMENDATION_RECIPIENTS_ACCOUNTS_ONLY', 'Recommendations go to user accounts. Add the person\'s account instead of an e-mail address.'));
            }
        }

        return true;
    }

    /**
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $config = $data->{$this->propertyName} ?? null;
        unset($data->{$this->propertyName});

        if ($config === null) {
            return true;
        }

        $config = Cbx::get(PlainArrays::class)->of($config);

        $clean = [];
        foreach ((array) $config as $audience => $entry) {
            $clean[(string) $audience] = Cbx::get(RecommendationPeople::class)->cleanEntry($entry);
        }

        if (json_encode($clean) !== json_encode(Cbx::get(RecommendationPeople::class)->getRecipients())) {
            Cbx::get(RecommendationPeople::class)->setRecipients($clean);
        }

        return true;
    }

    /**
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        $data->{$this->propertyName} = Cbx::get(RecommendationPeople::class)->getRecipients();
    }
}
