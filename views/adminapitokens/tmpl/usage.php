<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "How to use the API" - shown on the API keys list and on a key's form (both render this part:
 * renderView('usage') and renderPartOf('adminapitokens', 'usage')).
 * $this->mintedToken: the key just created, if any - then the example uses it, since this is the one moment
 * it is shown anyway; otherwise a placeholder.
 *
 * @var $this ConfigboxViewAdminapitokens|ConfigboxViewAdminapitoken
 *
 * The admin's reference and downloads go through this admin controller. The OpenAPI document and the
 * Swagger UI page under /cbx-api/v1/ are public as well (no key), so the Swagger UI button links there.
 */
$mintedToken = (string) $this->mintedToken;
$apiSite = rtrim(KenedoPlatform::p()->getUrlBase(), '/');
$apiBase = $apiSite.'/cbx-api/v1';
$mcpUrl = ConfigboxAgentAccess::getMcpUrl();
$exampleKey = !empty($mintedToken) ? $mintedToken : KText::_('API_USAGE_KEY_PLACEHOLDER', 'YOUR-API-KEY');
$urlReference = KLink::getRoute('index.php?option=com_configbox&controller=adminapitokens&task=apiReference&output_mode=view_only', false);
$urlOpenApi = KLink::getRoute('index.php?option=com_configbox&controller=adminapitokens&task=downloadApiDescription&description=openapi&output_mode=view_only', false);
$urlSwagger = $apiBase.'/docs';
$urlPostman = KLink::getRoute('index.php?option=com_configbox&controller=adminapitokens&task=downloadApiDescription&description=postman&output_mode=view_only', false);

// A Copy button for an address or an example: copies the text in data-copy (apiUsage.js).
$copyButton = function($text) {
	return '<button type="button" class="btn btn-sm btn-outline-secondary py-0 ms-2 align-baseline cb-api-usage-copy" data-copy="'.hsc($text).'" data-copied="'.hsc(KText::_('API_USAGE_COPIED', 'Copied')).'">'.KText::_('API_USAGE_COPY', 'Copy').'</button>';
};
$exampleCommand = 'curl -H "Authorization: Bearer '.$exampleKey.'" \\'."\n     ".$apiBase.'/product';
?>
<details class="card mb-3 cb-fold cb-api-usage"<?php echo !empty($mintedToken) ? ' open' : '';?>>
	<summary class="card-header fw-semibold cb-fold-summary cb-api-usage-summary" aria-expanded="<?php echo !empty($mintedToken) ? 'true' : 'false';?>"><span class="cb-fold-chevron" aria-hidden="true"></span><?php echo KText::_('API_USAGE_TITLE', 'How to use the API');?></summary>
	<div class="card-body">

		<p><?php echo KText::_('API_USAGE_INTRO', 'Software talks to this store over HTTPS and JSON. Every request carries an API key; what it may read or change is what the key\'s areas allow.');?></p>

		<dl class="row mb-3">
			<dt class="col-sm-3"><?php echo KText::_('API_USAGE_BASE', 'Address of the API');?></dt>
			<dd class="col-sm-9"><code class="cb-api-usage-base"><?php echo hsc($apiBase);?></code><?php echo $copyButton($apiBase);?></dd>

			<dt class="col-sm-3"><?php echo KText::_('API_USAGE_AUTH', 'Sending the key');?></dt>
			<dd class="col-sm-9"><?php echo sprintf(KText::_('API_USAGE_AUTH_TEXT', 'On every request, as the HTTP header %s.'), '<code>Authorization: Bearer &lt;'.hsc(KText::_('API_USAGE_KEY_WORD', 'key')).'&gt;</code>');?></dd>

			<dt class="col-sm-3"><?php echo KText::_('API_USAGE_MCP', 'For AI agents (MCP)');?></dt>
			<dd class="col-sm-9"><code class="cb-api-usage-mcp"><?php echo hsc($mcpUrl);?></code><?php echo $copyButton($mcpUrl);?> - <?php echo KText::_('API_USAGE_MCP_TEXT', 'the same key; the key\'s areas decide which tools the agent may call.');?></dd>

			<dt class="col-sm-3"><?php echo KText::_('API_USAGE_ANSWERS', 'Answers');?></dt>
			<dd class="col-sm-9"><?php echo KText::_('API_USAGE_ANSWERS_TEXT', 'JSON with the data under "data". Errors come as problem details (RFC 9457) with a code and a message: 401 no or a wrong key, 403 the key may not touch that area, 422 a value was refused. An agent that calls too often gets 429 - it waits as long as Retry-After says.');?></dd>
		</dl>

		<p class="mb-1"><?php echo KText::_('API_USAGE_EXAMPLE', 'Try it - list the products:');?><?php echo $copyButton($exampleCommand);?></p>
		<pre class="cb-api-usage-example border rounded p-2 mb-3"><code><?php echo hsc($exampleCommand);?></code></pre>

		<p class="mb-2"><?php echo KText::_('API_USAGE_DESCRIBED', 'The API describes itself - every endpoint, every field, with explanations:');?></p>
		<div class="d-flex flex-wrap gap-2 mb-3">
			<a class="btn btn-sm btn-outline-primary cb-api-usage-reference" href="<?php echo hsc($urlReference);?>" target="_blank" rel="noopener"><?php echo KText::_('API_USAGE_REFERENCE', 'API reference');?></a>
			<a class="btn btn-sm btn-outline-primary cb-api-usage-swagger" href="<?php echo hsc($urlSwagger);?>" target="_blank" rel="noopener"><?php echo KText::_('API_USAGE_SWAGGER', 'Swagger UI (try it out)');?></a>
			<a class="btn btn-sm btn-outline-primary cb-api-usage-openapi" href="<?php echo hsc($urlOpenApi);?>"><?php echo KText::_('API_USAGE_OPENAPI', 'OpenAPI document (for Swagger UI and client generators)');?></a>
			<a class="btn btn-sm btn-outline-primary cb-api-usage-postman" href="<?php echo hsc($urlPostman);?>"><?php echo KText::_('API_USAGE_POSTMAN', 'Postman collection');?></a>
		</div>
		<p class="small text-body-secondary mb-2"><?php echo sprintf(KText::_('API_USAGE_OPENAPI_PUBLIC', 'The description is public: programs read it straight from %1$s and anyone can browse it at %2$s, no key needed. Trying a request there needs a key (Authorize).'), '<code>'.hsc($apiBase.'/openapi.json').'</code>'.$copyButton($apiBase.'/openapi.json'), '<code>'.hsc($urlSwagger).'</code>'.$copyButton($urlSwagger));?></p>

		<p class="mb-0"><?php echo ConfigboxHelpHelper::getArticleLinkHtml('settings/manage-api-tokens.md', KText::_('API_USAGE_GUIDE', 'Full guide: API keys and using the API'), 'use-the-api');?></p>
	</div>
</details>
