<?php
defined('CB_VALID_ENTRY') or die();

/**
 * THE ONE WAY OUT TO A LANGUAGE MODEL. Every AI feature of ConfigBox - the storefront advisor, the
 * journal analyses, the reconciler, the outreach drafts, the back-office authoring assistant - builds an
 * Anthropic Messages API request and hands it here. This class decides where it goes.
 *
 * THE REQUEST AND THE ANSWER ARE ALWAYS IN THE ANTHROPIC SHAPE, whatever provider the store picked. That
 * is the unification: the callers' tool loops (tool_use / tool_result, stop_reason, usage) were written
 * against that shape and stay exactly as they are. The provider is chosen by the model the payload
 * names - a choice from ConfigboxAiModels ("claude-sonnet-5", "openai:gpt-…") - and this class
 *
 *  - looks up the provider's endpoint, auth header and key (ConfigboxAiModels; the keys are store
 *    settings, the endpoints are code - an admin never types a URL),
 *  - sends the request over the provider's wire:
 *      `anthropic` - the Messages API itself, or a provider's Anthropic-compatible endpoint. Fields the
 *                    provider does not take (cache_control, output_config) are removed first, per the
 *                    provider's declared capabilities, never by trial and error.
 *      `openai`    - an OpenAI-compatible Chat Completions endpoint. The request is translated there
 *                    and the answer back (toChatCompletions() / fromChatCompletions()), so the caller
 *                    cannot tell.
 *  - and fails the same way for every provider: an Exception with a visitor-safe message, the details
 *    in the log.
 *
 * Only models that do EVERYTHING a feature needs are offered for it (ConfigboxAiModels::getChoices()):
 * there is no degraded mode to fall into here.
 *
 * DEVELOPMENT MOCK: on a development host with the system var `ai_provider_mock` = 1, every provider's
 * endpoint is this site's build/ai-mock/server.php instead (one path per provider and wire), so the E2E
 * suite exercises the translation without spending tokens. build/ is removed from every package, and
 * the switch is ignored on any other host.
 *
 * @see ConfigboxAiModels the providers, their models and what each may be used for
 * @see docs/technical/com_configbox_ai_providers.md
 */
class ConfigboxAiGateway {

	const ANTHROPIC_VERSION = '2023-06-01';

	/** System var: '1' routes every provider to the development mock (development hosts only). */
	const VAR_MOCK = 'ai_provider_mock';

	/** Where the mock answers, below the component's URL. */
	const MOCK_PATH = '/build/ai-mock/server.php?p=';

	/**
	 * THE PROVIDER'S OWN STATE OF AN ANSWER. The translated wires return, before the answer's text and
	 * tool_use blocks, one block of this type carrying what the provider must get back verbatim on the
	 * next request of the same turn: OpenAI's and xAI's reasoning items, Gemini's parts with their
	 * thought signatures, Mistral's thinking chunks. The callers echo the answer's content as the
	 * assistant turn - they always have - so the state travels without them knowing; they read only
	 * text and tool_use blocks. First in the content, because a caller that drops a cut-off tool call
	 * drops the LAST block. On replay, calls whose tool_use was dropped are left out of the state too.
	 */
	const STATE_BLOCK = 'provider_state';

	/** How long a key check may take. It is a click in the settings, not a conversation. */
	const CHECK_TIMEOUT = 20;

	/**
	 * Keys handed in for this request only (chatadvisor.json overrides) - provider id => key.
	 *
	 * @var string[]
	 */
	protected static $keyOverrides = array();

	/**
	 * One request to the model the payload names.
	 *
	 * @param array $payload An Anthropic Messages API request; `model` is a ConfigboxAiModels choice
	 * @param int   $timeout Seconds
	 * @param bool  $includeUnverified also a model that has not passed acceptance (the test-automation
	 *                                 probe and the acceptance run only)
	 * @return array The answer, in the Anthropic Messages API shape (content, stop_reason, usage)
	 * @throws Exception visitor-safe, details in the log
	 */
	public static function send(array $payload, $timeout = 90, $includeUnverified = false) {

		$choice = isset($payload['model']) ? (string) $payload['model'] : '';
		$route = ConfigboxAiModels::resolve($choice, $includeUnverified);

		if ($route === null) {
			KLog::log('AI request for a model this version does not know: "'.$choice.'".', 'error');
			throw new ConfigboxAiProviderException(KText::_('The advisor ran into a problem. Please try again in a moment.'), $choice, true, ConfigboxAiProviderException::KIND_OTHER);
		}

		$provider = $route['provider'];
		$model = $route['model'];
		$key = self::getKey($provider['id']);

		if ($key === '') {
			KLog::log('AI request for '.$provider['name'].' without a key for it.', 'error');
			throw new ConfigboxAiProviderException(KText::_('The advisor ran into a problem. Please try again in a moment.'), $provider['name'].', no key', true, ConfigboxAiProviderException::KIND_NO_KEY);
		}

		$payload['model'] = $model['id'];

		// A model whose reasoning cannot be switched off spends part of max_tokens on it: the
		// callers' budgets were sized for the visible answer.
		if (!empty($model['minMaxTokens']) && isset($payload['max_tokens'])) {
			$payload['max_tokens'] = max((int) $payload['max_tokens'], (int) $model['minMaxTokens']);
		}

		switch ($provider['wire']) {

			case ConfigboxAiModels::WIRE_OPENAI:
				$body = self::toChatCompletions($payload, $provider, $model);
				return self::fromChatCompletions(self::post($provider, self::getEndpoint($provider, 'chat'), $key, $body, $timeout));

			case ConfigboxAiModels::WIRE_RESPONSES:
				$body = self::toResponses($payload, $provider, $model);
				return self::fromResponses(self::post($provider, self::getEndpoint($provider, 'responses'), $key, $body, $timeout));

			case ConfigboxAiModels::WIRE_GEMINI:
				$body = self::toGemini($payload, $provider, $model);
				return self::fromGemini(self::post($provider, self::getEndpoint($provider, 'gemini', $model['id']), $key, $body, $timeout));

		}

		$body = self::forAnthropicWire($payload, $provider, $model);

		return self::post($provider, self::getEndpoint($provider, 'messages'), $key, $body, $timeout);

	}

	/**
	 * Whether a request for this model choice could go out now: the model is known and its provider's
	 * key is set. What the features' "is it configured" gates ask.
	 *
	 * @param string $choice
	 * @return bool
	 */
	public static function isUsable($choice) {
		$route = ConfigboxAiModels::resolve((string) $choice);
		return ($route !== null && self::getKey($route['provider']['id']) !== '');
	}

	/**
	 * Tries a key against its provider: the cheapest authenticated request the provider has (listing
	 * its models), nothing that costs tokens.
	 *
	 * @param string $providerId
	 * @param string $key The key to try (never logged, never returned)
	 * @return array{ok: bool, message: string}
	 */
	public static function checkKey($providerId, $key) {

		$provider = ConfigboxAiModels::getProvider((string) $providerId);
		$key = trim((string) $key);

		if ($provider === null) {
			return array('ok' => false, 'message' => KText::_('AI_KEY_CHECK_UNKNOWN_PROVIDER', 'This provider is not known to this version of ConfigBox.'));
		}

		if ($key === '') {
			return array('ok' => false, 'message' => KText::_('AI_KEY_CHECK_NO_KEY', 'There is no key to check. Enter one first.'));
		}

		$url = self::getEndpoint($provider, 'check');

		$curl = curl_init($url);

		curl_setopt_array($curl, array(
			CURLOPT_HTTPGET        => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => self::CHECK_TIMEOUT,
			CURLOPT_HTTPHEADER     => self::getHeaders($provider, $key),
		));

		$body = curl_exec($curl);
		$curlError = curl_error($curl);
		$status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

		if ($body === false) {
			KLog::log('AI key check: '.$provider['name'].' could not be reached: '.$curlError, 'warning');
			return array('ok' => false, 'message' => sprintf(KText::_('AI_KEY_CHECK_UNREACHABLE', '%s could not be reached. Check that this server may make outgoing connections, then try again.'), $provider['name']));
		}

		if ($status === 401 || $status === 403) {
			return array('ok' => false, 'message' => sprintf(KText::_('AI_KEY_CHECK_REFUSED', '%s does not accept this key. Copy it again from your account there - it may have been revoked or mistyped.'), $provider['name']));
		}

		// Some providers answer an unknown key with another status (registry: refusedKey).
		$refused = isset($provider['refusedKey']) ? $provider['refusedKey'] : null;

		if ($refused && $status === (int) $refused['status'] && stripos((string) $body, (string) $refused['marker']) !== false) {
			return array('ok' => false, 'message' => sprintf(KText::_('AI_KEY_CHECK_REFUSED', '%s does not accept this key. Copy it again from your account there - it may have been revoked or mistyped.'), $provider['name']));
		}

		if ($status < 200 || $status >= 300) {
			KLog::log('AI key check: '.$provider['name'].' answered HTTP '.$status.': '.substr((string) $body, 0, 500), 'warning');
			return array('ok' => false, 'message' => sprintf(KText::_('AI_KEY_CHECK_OTHER', '%s answered with an error (HTTP %s). The key may be fine - try again in a moment, and check your account there if it persists.'), $provider['name'], $status));
		}

		return array('ok' => true, 'message' => sprintf(KText::_('AI_KEY_CHECK_OK', '%s accepts this key.'), $provider['name']));

	}

	/**
	 * Uses this key for the provider for the rest of the request instead of the stored one (the
	 * chatadvisor.json override of a development machine).
	 *
	 * @param string $providerId
	 * @param string $key
	 */
	public static function overrideKey($providerId, $key) {
		self::$keyOverrides[(string) $providerId] = (string) $key;
	}

	/**
	 * The stored key of a provider, decrypted, or ''.
	 *
	 * @param string $providerId
	 * @return string
	 */
	public static function getKey($providerId) {

		$provider = ConfigboxAiModels::getProvider($providerId);

		if ($provider === null) {
			return '';
		}

		// Read first: it loads the settings, and chatadvisor.json registers its overrides on the way.
		// Checking the overrides before it would hand out the stored key on a request that has not
		// loaded the settings yet (the Check key button), and the override on every later call.
		$keys = ConfigboxChatAdvisorHelper::getProviderKeys();

		if (isset(self::$keyOverrides[$providerId]) && self::$keyOverrides[$providerId] !== '') {
			return self::$keyOverrides[$providerId];
		}

		return isset($keys[$provider['keySetting']]) ? (string) $keys[$provider['keySetting']] : '';

	}

	/**
	 * An Anthropic-wire request as this provider takes it. Anthropic itself gets it unchanged.
	 *
	 * @param array $payload
	 * @param array $provider
	 * @param array $model
	 * @return array
	 */
	public static function forAnthropicWire(array $payload, array $provider, array $model) {

		if (empty($model['effort'])) {
			unset($payload['output_config']);
		}

		if (empty($provider['cacheControl'])) {
			$payload = self::withoutCacheControl($payload);
		}

		// Only the translated wires make provider_state blocks; never send one to a Messages endpoint.
		// And a tool call echoed back with no arguments was decoded from {} into an empty PHP array,
		// which encodes as [] - Anthropic and DeepSeek take that, Kimi refuses it ("cannot unmarshal
		// array into ... input"). It goes out as the object it came in as.
		if (isset($payload['messages']) && is_array($payload['messages'])) {
			foreach ($payload['messages'] as $m => $message) {
				if (isset($message['content']) && is_array($message['content'])) {
					$blocks = array();
					foreach ($message['content'] as $block) {
						if (is_array($block) && isset($block['type']) && $block['type'] === self::STATE_BLOCK) {
							continue;
						}
						if (is_array($block) && isset($block['type']) && $block['type'] === 'tool_use' && $provider['id'] !== 'anthropic') {
							$block['input'] = self::asObject(isset($block['input']) ? $block['input'] : array());
						}
						$blocks[] = $block;
					}
					$payload['messages'][$m]['content'] = $blocks;
				}
			}
		}

		return $payload;

	}

	/**
	 * Translates an Anthropic Messages request into an OpenAI Chat Completions one.
	 *
	 * - system blocks -> one system message (their texts, in order)
	 * - an assistant turn -> one assistant message: its text, its tool_use blocks as tool_calls
	 * - a user turn -> its tool_result blocks first, one `tool` message each, in order (they must follow
	 *   the assistant message that asked for them), then its text and images as one user message
	 * - tools -> functions; tool_choice auto -> 'auto'
	 * - max_tokens -> the field the model takes; output_config.effort -> reasoning_effort, where the
	 *   model takes one
	 * - cache_control is Anthropic's and has no counterpart; it is dropped
	 *
	 * @param array $payload
	 * @param array $provider
	 * @param array $model
	 * @return array
	 */
	public static function toChatCompletions(array $payload, array $provider, array $model) {

		$messages = array();

		$system = self::systemText(isset($payload['system']) ? $payload['system'] : '');

		if ($system !== '') {
			$messages[] = array('role' => 'system', 'content' => $system);
		}

		foreach ((isset($payload['messages']) && is_array($payload['messages'])) ? $payload['messages'] : array() as $message) {

			$role = (isset($message['role']) && $message['role'] === 'assistant') ? 'assistant' : 'user';
			$content = isset($message['content']) ? $message['content'] : '';

			if (is_string($content)) {
				$messages[] = array('role' => $role, 'content' => $content);
				continue;
			}

			if (!is_array($content)) {
				continue;
			}

			if ($role === 'assistant') {

				// An answer this wire produced comes back as the provider sent it (Mistral's thinking
				// chunks must be replayed), less any call the caller dropped.
				$state = self::findState($content);

				if ($state !== null && isset($state['message']) && is_array($state['message'])) {
					$kept = self::keptToolUseIds($content);
					$replayed = $state['message'];
					if (isset($replayed['tool_calls']) && is_array($replayed['tool_calls'])) {
						$replayed['tool_calls'] = array_values(array_filter($replayed['tool_calls'], function ($call) use ($kept) {
							return isset($call['id']) && isset($kept[(string) $call['id']]);
						}));
						if (!count($replayed['tool_calls'])) {
							unset($replayed['tool_calls']);
						}
					}
					$messages[] = $replayed;
					continue;
				}

				$text = '';
				$calls = array();

				foreach ($content as $block) {

					$type = isset($block['type']) ? $block['type'] : '';

					if ($type === 'text') {
						$text .= (string) $block['text'];
					}
					elseif ($type === 'tool_use') {

						$call = array(
							'id'       => (string) $block['id'],
							'type'     => 'function',
							'function' => array(
								'name'      => (string) $block['name'],
								'arguments' => json_encode(self::asObject(isset($block['input']) ? $block['input'] : array()), JSON_UNESCAPED_UNICODE),
							),
						);

						$calls[] = $call;

					}

				}

				$out = array('role' => 'assistant', 'content' => ($text !== '') ? $text : null);

				if (count($calls)) {
					$out['tool_calls'] = $calls;
				}

				if ($out['content'] === null && !count($calls)) {
					continue;
				}

				$messages[] = $out;
				continue;

			}

			$parts = array();

			foreach ($content as $block) {

				$type = isset($block['type']) ? $block['type'] : '';

				if ($type === 'tool_result') {

					$resultText = self::blocksText(isset($block['content']) ? $block['content'] : '');

					// The Anthropic API carries the failure as a flag; Chat Completions has none, so the
					// model reads it in the text.
					if (!empty($block['is_error'])) {
						$resultText = 'ERROR: '.$resultText;
					}

					$messages[] = array(
						'role'         => 'tool',
						'tool_call_id' => (string) $block['tool_use_id'],
						'content'      => $resultText,
					);

				}
				elseif ($type === 'text') {
					$parts[] = array('type' => 'text', 'text' => (string) $block['text']);
				}
				elseif ($type === 'image' && isset($block['source']['type']) && $block['source']['type'] === 'base64') {
					$parts[] = array(
						'type'      => 'image_url',
						'image_url' => array('url' => 'data:'.$block['source']['media_type'].';base64,'.$block['source']['data']),
					);
				}

			}

			if (!count($parts)) {
				continue;
			}

			// Text alone goes as a plain string: every compatible endpoint takes that, not all take parts.
			$onlyText = (count(array_filter($parts, function ($part) { return $part['type'] !== 'text'; })) === 0);

			$messages[] = array(
				'role'    => 'user',
				'content' => $onlyText ? implode("\n\n", array_map(function ($part) { return $part['text']; }, $parts)) : $parts,
			);

		}

		$body = array(
			'model'    => (string) $payload['model'],
			'messages' => $messages,
		);

		$maxTokensField = !empty($model['maxTokensField']) ? $model['maxTokensField'] : 'max_tokens';

		if (isset($payload['max_tokens'])) {
			$body[$maxTokensField] = (int) $payload['max_tokens'];
		}

		if (!empty($model['reasoningEffort']) && isset($payload['output_config']['effort'])) {
			$body['reasoning_effort'] = (string) $payload['output_config']['effort'];
		}

		if (!empty($payload['tools']) && is_array($payload['tools'])) {

			$body['tools'] = array();

			foreach ($payload['tools'] as $tool) {

				$schema = isset($tool['input_schema']) ? $tool['input_schema'] : array('type' => 'object');

				$body['tools'][] = array(
					'type'     => 'function',
					'function' => array(
						'name'        => (string) $tool['name'],
						'description' => isset($tool['description']) ? (string) $tool['description'] : '',
						'parameters'  => self::objectSchema($schema),
					),
				);

			}

			$body['tool_choice'] = 'auto';

		}

		return $body;

	}

	/**
	 * Translates a Chat Completions answer into the Anthropic Messages shape.
	 *
	 * A tool call whose arguments are not a JSON object is refused outright: running a write tool with
	 * whatever part of its arguments could be read is exactly the silent damage the callers guard
	 * against (see ConfigboxAdminAssistantHelper's truncated-call handling).
	 *
	 * @param array $answer
	 * @return array
	 * @throws Exception
	 */
	public static function fromChatCompletions(array $answer) {

		$choice = (isset($answer['choices'][0]) && is_array($answer['choices'][0])) ? $answer['choices'][0] : null;

		if ($choice === null) {
			KLog::log('AI provider answered without a choice: '.substr(json_encode($answer), 0, 1000), 'error');
			throw new Exception(KText::_('The advisor ran into a problem. Please try again in a moment.'));
		}

		$message = (isset($choice['message']) && is_array($choice['message'])) ? $choice['message'] : array();
		$finish = isset($choice['finish_reason']) ? (string) $choice['finish_reason'] : '';

		// The message as it came, for the next request of the turn (STATE_BLOCK).
		$content = array(array('type' => self::STATE_BLOCK, 'message' => array_intersect_key($message, array('role' => 1, 'content' => 1, 'tool_calls' => 1))));

		$text = isset($message['content']) ? $message['content'] : '';

		// Some providers answer content as parts.
		if (is_array($text)) {
			$text = self::blocksText($text);
		}

		if (trim((string) $text) !== '') {
			$content[] = array('type' => 'text', 'text' => (string) $text);
		}

		$calls = (isset($message['tool_calls']) && is_array($message['tool_calls'])) ? $message['tool_calls'] : array();

		foreach ($calls as $index => $call) {

			$name = isset($call['function']['name']) ? (string) $call['function']['name'] : '';
			$input = self::decodeArguments(isset($call['function']['arguments']) ? $call['function']['arguments'] : '', $name);

			// Ids must match between the call and its result; a provider that sends none gets one,
			// in the replayed state as well.
			$id = (isset($call['id']) && (string) $call['id'] !== '') ? (string) $call['id'] : 'call_'.$index.'_'.bin2hex(random_bytes(6));
			$content[0]['message']['tool_calls'][$index]['id'] = $id;

			$content[] = array(
				'type'  => 'tool_use',
				'id'    => $id,
				'name'  => $name,
				'input' => $input,
			);

		}

		if ($finish === 'length') {
			$stopReason = 'max_tokens';
		}
		elseif (count($calls)) {
			// Not every provider says tool_calls when it made some (Gemini answers "stop").
			$stopReason = 'tool_use';
		}
		elseif ($finish === 'content_filter') {
			$stopReason = 'refusal';
		}
		else {
			$stopReason = 'end_turn';
		}

		return array(
			'type'        => 'message',
			'role'        => 'assistant',
			'content'     => $content,
			'stop_reason' => $stopReason,
			'usage'       => array(
				'input_tokens'  => isset($answer['usage']['prompt_tokens']) ? (int) $answer['usage']['prompt_tokens'] : 0,
				'output_tokens' => isset($answer['usage']['completion_tokens']) ? (int) $answer['usage']['completion_tokens'] : 0,
			),
		);

	}

	/**
	 * Translates an Anthropic Messages request into an OpenAI Responses API one (OpenAI, xAI).
	 *
	 * - system -> instructions
	 * - user text and images -> a user message (input_text, input_image)
	 * - tool_result blocks -> function_call_output items, in order
	 * - an assistant turn this wire produced -> its output items as they came (STATE_BLOCK: the
	 *   reasoning items, encrypted, which the model needs to carry on), less any dropped call;
	 *   an assistant turn of plain text (history) -> an assistant message
	 * - tools -> function tools, not strict (our schemas are not written for strict mode)
	 * - nothing is stored at the provider (store: false); the encrypted reasoning comes back instead
	 *
	 * @param array $payload
	 * @param array $provider
	 * @param array $model
	 * @return array
	 */
	public static function toResponses(array $payload, array $provider, array $model) {

		$input = array();

		foreach ((isset($payload['messages']) && is_array($payload['messages'])) ? $payload['messages'] : array() as $message) {

			$role = (isset($message['role']) && $message['role'] === 'assistant') ? 'assistant' : 'user';
			$content = isset($message['content']) ? $message['content'] : '';

			if (is_string($content)) {
				$input[] = array('role' => $role, 'content' => $content);
				continue;
			}

			if (!is_array($content)) {
				continue;
			}

			if ($role === 'assistant') {

				$state = self::findState($content);

				if ($state !== null && isset($state['items']) && is_array($state['items'])) {
					$kept = self::keptToolUseIds($content);
					foreach ($state['items'] as $item) {
						if (isset($item['type']) && $item['type'] === 'function_call' && !isset($kept[(string) $item['call_id']])) {
							continue;
						}
						$input[] = $item;
					}
					continue;
				}

				foreach ($content as $block) {
					$type = isset($block['type']) ? $block['type'] : '';
					if ($type === 'text' && trim((string) $block['text']) !== '') {
						$input[] = array('role' => 'assistant', 'content' => (string) $block['text']);
					}
					elseif ($type === 'tool_use') {
						$input[] = array(
							'type'      => 'function_call',
							'call_id'   => (string) $block['id'],
							'name'      => (string) $block['name'],
							'arguments' => json_encode(self::asObject(isset($block['input']) ? $block['input'] : array()), JSON_UNESCAPED_UNICODE),
						);
					}
				}

				continue;

			}

			$parts = array();

			foreach ($content as $block) {

				$type = isset($block['type']) ? $block['type'] : '';

				if ($type === 'tool_result') {
					$resultText = self::blocksText(isset($block['content']) ? $block['content'] : '');
					if (!empty($block['is_error'])) {
						$resultText = 'ERROR: '.$resultText;
					}
					$input[] = array(
						'type'    => 'function_call_output',
						'call_id' => (string) $block['tool_use_id'],
						'output'  => $resultText,
					);
				}
				elseif ($type === 'text') {
					$parts[] = array('type' => 'input_text', 'text' => (string) $block['text']);
				}
				elseif ($type === 'image' && isset($block['source']['type']) && $block['source']['type'] === 'base64') {
					$parts[] = array('type' => 'input_image', 'image_url' => 'data:'.$block['source']['media_type'].';base64,'.$block['source']['data']);
				}

			}

			if (count($parts)) {
				$input[] = array('role' => 'user', 'content' => $parts);
			}

		}

		$body = array(
			'model'   => (string) $payload['model'],
			'input'   => $input,
			'store'   => false,
			'include' => array('reasoning.encrypted_content'),
		);

		$system = self::systemText(isset($payload['system']) ? $payload['system'] : '');

		if ($system !== '') {
			$body['instructions'] = $system;
		}

		if (isset($payload['max_tokens'])) {
			$body['max_output_tokens'] = (int) $payload['max_tokens'];
		}

		if (!empty($model['reasoningEffort']) && isset($payload['output_config']['effort'])) {
			$body['reasoning'] = array('effort' => (string) $payload['output_config']['effort']);
		}

		if (!empty($payload['tools']) && is_array($payload['tools'])) {
			$body['tools'] = array();
			foreach ($payload['tools'] as $tool) {
				$body['tools'][] = array(
					'type'        => 'function',
					'name'        => (string) $tool['name'],
					'description' => isset($tool['description']) ? (string) $tool['description'] : '',
					'parameters'  => self::objectSchema(isset($tool['input_schema']) ? $tool['input_schema'] : array()),
					'strict'      => false,
				);
			}
			$body['tool_choice'] = 'auto';
		}

		return $body;

	}

	/**
	 * Translates a Responses API answer into the Anthropic Messages shape.
	 *
	 * @param array $answer
	 * @return array
	 * @throws Exception
	 */
	public static function fromResponses(array $answer) {

		$items = (isset($answer['output']) && is_array($answer['output'])) ? $answer['output'] : array();

		if (isset($answer['status']) && $answer['status'] === 'failed') {
			KLog::log('AI provider answered a failed response: '.substr(json_encode(isset($answer['error']) ? $answer['error'] : $answer), 0, 1000), 'error');
			throw new Exception(KText::_('The advisor ran into a problem. Please try again in a moment.'));
		}

		$content = array(array('type' => self::STATE_BLOCK, 'items' => $items));
		$text = '';
		$calls = 0;

		foreach ($items as $item) {

			$type = isset($item['type']) ? $item['type'] : '';

			if ($type === 'message' && isset($item['content']) && is_array($item['content'])) {
				foreach ($item['content'] as $part) {
					if (isset($part['type']) && $part['type'] === 'output_text') {
						$text .= (string) $part['text'];
					}
				}
			}
			elseif ($type === 'function_call') {

				$input = self::decodeArguments(isset($item['arguments']) ? $item['arguments'] : '', isset($item['name']) ? (string) $item['name'] : '');

				if (!isset($item['call_id']) || (string) $item['call_id'] === '') {
					KLog::log('AI provider sent a function call without a call_id. The turn is stopped.', 'error');
					throw new Exception(KText::_('The advisor ran into a problem. Please try again in a moment.'));
				}

				$content[] = array('type' => 'tool_use', 'id' => (string) $item['call_id'], 'name' => (string) $item['name'], 'input' => $input);
				$calls++;

			}

		}

		if (trim($text) !== '') {
			// The text before the calls, as the Messages API orders it.
			array_splice($content, 1, 0, array(array('type' => 'text', 'text' => $text)));
		}

		$incomplete = (isset($answer['status']) && $answer['status'] === 'incomplete');
		$reason = isset($answer['incomplete_details']['reason']) ? (string) $answer['incomplete_details']['reason'] : '';

		if ($incomplete && $reason === 'max_output_tokens') {
			$stopReason = 'max_tokens';
		}
		elseif ($incomplete && $reason === 'content_filter') {
			$stopReason = 'refusal';
		}
		elseif ($calls) {
			$stopReason = 'tool_use';
		}
		else {
			$stopReason = 'end_turn';
		}

		return array(
			'type'        => 'message',
			'role'        => 'assistant',
			'content'     => $content,
			'stop_reason' => $stopReason,
			'usage'       => array(
				'input_tokens'  => isset($answer['usage']['input_tokens']) ? (int) $answer['usage']['input_tokens'] : 0,
				'output_tokens' => isset($answer['usage']['output_tokens']) ? (int) $answer['usage']['output_tokens'] : 0,
			),
		);

	}

	/**
	 * Translates an Anthropic Messages request into a Gemini API generateContent one.
	 *
	 * - system -> systemInstruction
	 * - user text and images -> a user turn (text, inlineData)
	 * - tool_result blocks -> functionResponse parts of one user turn, in the order of the calls
	 *   (Gemini refuses results interleaved with calls); the function's name is looked up from the call
	 * - an assistant turn this wire produced -> its parts as they came (STATE_BLOCK: Gemini 3 and 4
	 *   refuse a function call returned without its thought signature), less any dropped call
	 * - tools -> functionDeclarations with parametersJsonSchema (JSON Schema, as we write it)
	 *
	 * @param array $payload
	 * @param array $provider
	 * @param array $model
	 * @return array
	 */
	public static function toGemini(array $payload, array $provider, array $model) {

		$contents = array();
		$callNames = array();

		foreach ((isset($payload['messages']) && is_array($payload['messages'])) ? $payload['messages'] : array() as $message) {

			$role = (isset($message['role']) && $message['role'] === 'assistant') ? 'model' : 'user';
			$content = isset($message['content']) ? $message['content'] : '';

			if (is_string($content)) {
				if ($content !== '') {
					$contents[] = array('role' => $role, 'parts' => array(array('text' => $content)));
				}
				continue;
			}

			if (!is_array($content)) {
				continue;
			}

			if ($role === 'model') {

				foreach ($content as $block) {
					if (isset($block['type']) && $block['type'] === 'tool_use') {
						$callNames[(string) $block['id']] = (string) $block['name'];
					}
				}

				$state = self::findState($content);

				if ($state !== null && isset($state['parts']) && is_array($state['parts'])) {
					$kept = self::keptToolUseIds($content);
					$parts = array();
					foreach ($state['parts'] as $index => $part) {
						if (isset($part['functionCall']) && !isset($kept[self::geminiCallId($state, $index)])) {
							continue;
						}
						// The state went through a PHP array decode, which made a no-argument call's
						// args {} into []; Gemini refuses a list there ("Proto field is not repeating").
						if (isset($part['functionCall']) && is_array($part['functionCall'])) {
							$part['functionCall']['args'] = self::asObject(isset($part['functionCall']['args']) ? $part['functionCall']['args'] : array());
						}
						$parts[] = $part;
					}
					if (count($parts)) {
						$contents[] = array('role' => 'model', 'parts' => $parts);
					}
					continue;
				}

				$parts = array();
				foreach ($content as $block) {
					$type = isset($block['type']) ? $block['type'] : '';
					if ($type === 'text' && trim((string) $block['text']) !== '') {
						$parts[] = array('text' => (string) $block['text']);
					}
					elseif ($type === 'tool_use') {
						$parts[] = array('functionCall' => array('name' => (string) $block['name'], 'args' => self::asObject(isset($block['input']) ? $block['input'] : array())));
					}
				}
				if (count($parts)) {
					$contents[] = array('role' => 'model', 'parts' => $parts);
				}
				continue;

			}

			$parts = array();
			$responses = array();

			foreach ($content as $block) {

				$type = isset($block['type']) ? $block['type'] : '';

				if ($type === 'tool_result') {
					$id = (string) $block['tool_use_id'];
					$resultText = self::blocksText(isset($block['content']) ? $block['content'] : '');
					$response = array('name' => isset($callNames[$id]) ? $callNames[$id] : '', 'response' => !empty($block['is_error']) ? array('error' => $resultText) : array('result' => $resultText));
					// An id Gemini gave the call goes back with its result; one we made up does not.
					if (strpos($id, 'gemini_') !== 0) {
						$response['id'] = $id;
					}
					$responses[] = array('functionResponse' => $response);
				}
				elseif ($type === 'text') {
					$parts[] = array('text' => (string) $block['text']);
				}
				elseif ($type === 'image' && isset($block['source']['type']) && $block['source']['type'] === 'base64') {
					$parts[] = array('inlineData' => array('mimeType' => (string) $block['source']['media_type'], 'data' => (string) $block['source']['data']));
				}

			}

			if (count($responses) || count($parts)) {
				$contents[] = array('role' => 'user', 'parts' => array_merge($responses, $parts));
			}

		}

		$body = array('contents' => $contents);

		$system = self::systemText(isset($payload['system']) ? $payload['system'] : '');

		if ($system !== '') {
			$body['systemInstruction'] = array('parts' => array(array('text' => $system)));
		}

		$generation = array();

		if (isset($payload['max_tokens'])) {
			$generation['maxOutputTokens'] = (int) $payload['max_tokens'];
		}

		if (!empty($model['reasoningEffort']) && isset($payload['output_config']['effort'])) {
			$generation['thinkingConfig'] = array('thinkingLevel' => (string) $payload['output_config']['effort']);
		}

		if (count($generation)) {
			$body['generationConfig'] = $generation;
		}

		if (!empty($payload['tools']) && is_array($payload['tools'])) {
			$declarations = array();
			foreach ($payload['tools'] as $tool) {
				$declarations[] = array(
					'name'                 => (string) $tool['name'],
					'description'          => isset($tool['description']) ? (string) $tool['description'] : '',
					'parametersJsonSchema' => self::objectSchema(isset($tool['input_schema']) ? $tool['input_schema'] : array()),
				);
			}
			$body['tools'] = array(array('functionDeclarations' => $declarations));
			$body['toolConfig'] = array('functionCallingConfig' => array('mode' => 'AUTO'));
		}

		return $body;

	}

	/**
	 * Translates a Gemini generateContent answer into the Anthropic Messages shape. Thought parts are
	 * kept in the state (they carry signatures) but are not text the visitor sees.
	 *
	 * @param array $answer
	 * @return array
	 * @throws Exception
	 */
	public static function fromGemini(array $answer) {

		$candidate = (isset($answer['candidates'][0]) && is_array($answer['candidates'][0])) ? $answer['candidates'][0] : null;

		if ($candidate === null) {
			KLog::log('Gemini answered without a candidate: '.substr(json_encode($answer), 0, 1000), 'error');
			throw new Exception(KText::_('The advisor ran into a problem. Please try again in a moment.'));
		}

		$parts = (isset($candidate['content']['parts']) && is_array($candidate['content']['parts'])) ? $candidate['content']['parts'] : array();
		$state = array('type' => self::STATE_BLOCK, 'parts' => $parts, 'callIds' => array());
		$text = '';
		$calls = array();

		foreach ($parts as $index => $part) {

			if (isset($part['functionCall'])) {
				$name = isset($part['functionCall']['name']) ? (string) $part['functionCall']['name'] : '';
				$args = isset($part['functionCall']['args']) ? $part['functionCall']['args'] : array();
				$input = self::decodeArguments(is_array($args) ? $args : (string) $args, $name);
				$id = (isset($part['functionCall']['id']) && (string) $part['functionCall']['id'] !== '') ? (string) $part['functionCall']['id'] : 'gemini_'.$index.'_'.bin2hex(random_bytes(6));
				$state['callIds'][$index] = $id;
				$calls[] = array('type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input);
			}
			elseif (isset($part['text']) && empty($part['thought'])) {
				$text .= (string) $part['text'];
			}

		}

		$content = array($state);

		if (trim($text) !== '') {
			$content[] = array('type' => 'text', 'text' => $text);
		}

		$content = array_merge($content, $calls);

		$finish = isset($candidate['finishReason']) ? (string) $candidate['finishReason'] : '';

		if ($finish === 'MAX_TOKENS') {
			$stopReason = 'max_tokens';
		}
		elseif (count($calls)) {
			$stopReason = 'tool_use';
		}
		elseif (in_array($finish, array('SAFETY', 'RECITATION', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII'), true)) {
			$stopReason = 'refusal';
		}
		elseif ($finish !== '' && $finish !== 'STOP') {
			// MALFORMED_FUNCTION_CALL and the like: nothing usable came back.
			KLog::log('Gemini ended with '.$finish.': '.substr(json_encode($candidate), 0, 1000), 'error');
			throw new Exception(KText::_('The advisor ran into a problem. Please try again in a moment.'));
		}
		else {
			$stopReason = 'end_turn';
		}

		$usage = isset($answer['usageMetadata']) ? $answer['usageMetadata'] : array();

		return array(
			'type'        => 'message',
			'role'        => 'assistant',
			'content'     => $content,
			'stop_reason' => $stopReason,
			'usage'       => array(
				'input_tokens'  => isset($usage['promptTokenCount']) ? (int) $usage['promptTokenCount'] : 0,
				'output_tokens' => (isset($usage['candidatesTokenCount']) ? (int) $usage['candidatesTokenCount'] : 0) + (isset($usage['thoughtsTokenCount']) ? (int) $usage['thoughtsTokenCount'] : 0),
			),
		);

	}

	/**
	 * The id a Gemini state's function call part was given (fromGemini()).
	 *
	 * @param array $state
	 * @param int   $index
	 * @return string
	 */
	protected static function geminiCallId(array $state, $index) {
		return isset($state['callIds'][$index]) ? (string) $state['callIds'][$index] : '';
	}

	/**
	 * The STATE_BLOCK of an answer's content, or null.
	 *
	 * @param array $content
	 * @return array|null
	 */
	protected static function findState(array $content) {
		foreach ($content as $block) {
			if (is_array($block) && isset($block['type']) && $block['type'] === self::STATE_BLOCK) {
				return $block;
			}
		}
		return null;
	}

	/**
	 * The ids of the tool_use blocks a caller kept in an echoed answer (id => true).
	 *
	 * @param array $content
	 * @return bool[]
	 */
	protected static function keptToolUseIds(array $content) {
		$kept = array();
		foreach ($content as $block) {
			if (is_array($block) && isset($block['type']) && $block['type'] === 'tool_use') {
				$kept[(string) $block['id']] = true;
			}
		}
		return $kept;
	}

	/**
	 * A tool call's arguments as an array of named arguments. Anything else stops the turn: running a
	 * write tool with a guess at its arguments is the silent damage the callers guard against.
	 *
	 * @param string|array $arguments JSON text, or already decoded
	 * @param string       $name the tool's name
	 * @return array
	 * @throws Exception
	 */
	protected static function decodeArguments($arguments, $name) {

		if (is_array($arguments)) {
			$input = $arguments;
		}
		elseif (trim((string) $arguments) === '') {
			$input = array();
		}
		else {
			$input = json_decode((string) $arguments, true);
		}

		if ($name === '' || !is_array($input) || ($input !== array() && array_keys($input) === range(0, count($input) - 1))) {
			KLog::log('AI provider sent a tool call that cannot be read (name "'.$name.'", arguments '.substr((string) json_encode($arguments), 0, 500).'). The turn is stopped rather than run with a guess.', 'error');
			throw new Exception(KText::_('The advisor ran into a problem. Please try again in a moment.'));
		}

		return $input;

	}

	/**
	 * @param array  $provider
	 * @param string $what messages | chat | responses | gemini | check
	 * @param string $modelId (gemini: the model is part of the URL)
	 * @return string
	 */
	protected static function getEndpoint(array $provider, $what, $modelId = '') {

		$urls = array(
			'messages'  => isset($provider['messagesUrl']) ? $provider['messagesUrl'] : '',
			'chat'      => isset($provider['chatUrl']) ? $provider['chatUrl'] : '',
			'responses' => isset($provider['responsesUrl']) ? $provider['responsesUrl'] : '',
			'gemini'    => isset($provider['geminiUrl']) ? $provider['geminiUrl'].rawurlencode($modelId).':generateContent' : '',
			'check'     => $provider['checkUrl'],
		);

		if (self::isMockOn()) {
			// A host that does not serve the component's directory says where its mock answers (Magento).
			if (\Rovexo\CbxCore\Cbx::container()->has(\Rovexo\CbxCore\Framework\Platform\TestPaths::class)) {
				return ConfigboxLicense::getSiteUrl().\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Platform\TestPaths::class)->getAiMockPath().$provider['id'].'/'.$what;
			}
			return ConfigboxLicense::getSiteUrl().ConfigboxLicense::getComponentUrlPath().self::MOCK_PATH.$provider['id'].'/'.$what;
		}

		return $urls[$what];

	}

	/**
	 * @return bool
	 */
	protected static function isMockOn() {
		return ((string) ConfigboxSystemVars::getVar(self::VAR_MOCK) === '1' && ConfigboxLicense::isDevelopmentHost(ConfigboxLicense::getSiteHost()));
	}

	/**
	 * @param array  $provider
	 * @param string $key
	 * @return string[]
	 */
	protected static function getHeaders(array $provider, $key) {

		$headers = array('content-type: application/json');

		if ($provider['auth'] === ConfigboxAiModels::AUTH_X_API_KEY) {
			$headers[] = 'x-api-key: '.$key;
		}
		elseif ($provider['auth'] === ConfigboxAiModels::AUTH_GOOGLE) {
			$headers[] = 'x-goog-api-key: '.$key;
		}
		else {
			$headers[] = 'authorization: Bearer '.$key;
		}

		if ($provider['wire'] === ConfigboxAiModels::WIRE_ANTHROPIC) {
			$headers[] = 'anthropic-version: '.self::ANTHROPIC_VERSION;
		}

		return $headers;

	}

	/**
	 * @param array  $provider
	 * @param string $url
	 * @param string $key
	 * @param array  $body
	 * @param int    $timeout
	 * @return array
	 * @throws Exception
	 */
	protected static function post(array $provider, $url, $key, array $body, $timeout) {

		$curl = curl_init($url);

		curl_setopt_array($curl, array(
			CURLOPT_POST           => true,
			CURLOPT_RETURNTRANSFER => true,
			// A visitor's turn must not hang the page, but an ANALYSIS call legitimately runs for
			// minutes: it reads a whole corpus and writes a long structured answer. Hence the
			// caller-set timeout - 90s for chat, several minutes for the journal analyses.
			CURLOPT_TIMEOUT        => (int) $timeout,
			CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
			CURLOPT_HTTPHEADER     => self::getHeaders($provider, $key),
		));

		$response = curl_exec($curl);
		$curlError = curl_error($curl);
		$status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		// Sent, but no answer within the time: the provider may have worked on it - and charge for it
		$timedOut = (curl_errno($curl) === CURLE_OPERATION_TIMEDOUT && curl_getinfo($curl, CURLINFO_PRETRANSFER_TIME) > 0);

		if ($response === false) {
			KLog::log('AI request: '.$provider['name'].' could not be reached at '.self::urlForLog($url).': '.$curlError, 'error');
			throw new ConfigboxAiProviderException(KText::_('The advisor is unreachable right now. Please try again in a moment.'),
				$provider['name'].($timedOut ? ', timeout' : ', unreachable'), !$timedOut,
				$timedOut ? ConfigboxAiProviderException::KIND_TIMEOUT : ConfigboxAiProviderException::KIND_UNREACHABLE);
		}

		$decoded = json_decode($response, true);

		if ($status >= 400 || !is_array($decoded)) {
			KLog::log($provider['name'].' API error (HTTP '.$status.') at '.self::urlForLog($url).': '.substr((string) $response, 0, 1000), 'error');
			throw new ConfigboxAiProviderException(KText::_('The advisor ran into a problem. Please try again in a moment.'),
				$provider['name'].', HTTP '.$status, self::isOutageAnswer($status, (string) $response), self::getFailureKind($provider, $status, (string) $response));
		}

		return $decoded;

	}

	/**
	 * The address a request went to, for the log: whole for the development mock (its query names only the provider and
	 * the route, and which host the site called is what a failing test needs), without the query for a provider - a key
	 * must never stand in a log, and some APIs accept one there.
	 *
	 * @param string $url
	 * @return string
	 */
	protected static function urlForLog($url) {

		if (self::isMockOn()) {
			return (string) $url;
		}

		$query = strpos((string) $url, '?');

		return ($query === false) ? (string) $url : substr((string) $url, 0, $query);

	}

	/**
	 * What an error answer of a provider means (ConfigboxAiProviderException::KIND_).
	 *
	 * @param array  $provider
	 * @param int    $status HTTP status
	 * @param string $body
	 * @return string
	 */
	protected static function getFailureKind(array $provider, $status, $body) {

		if ($status === 401 || $status === 403) {
			return ConfigboxAiProviderException::KIND_AUTH;
		}

		// Google answers a key it does not take with a 400 (API_KEY_INVALID)
		if ($status === 400 && $provider['auth'] === ConfigboxAiModels::AUTH_GOOGLE) {
			return ConfigboxAiProviderException::KIND_AUTH;
		}

		if ($status === 429) {
			return ConfigboxAiProviderException::KIND_RATE_LIMITED;
		}

		if ($status >= 500) {
			return ConfigboxAiProviderException::KIND_BUSY;
		}

		return ConfigboxAiProviderException::KIND_OTHER;

	}

	/**
	 * Whether a refusal is about the store or the provider and not about this one request: no access, not paid, a model
	 * that is gone, too many requests, a fault at the provider. Such a refusal is not charged.
	 *
	 * @param int    $status HTTP status
	 * @param string $body
	 * @return bool
	 */
	protected static function isOutageAnswer($status, $body) {

		if ($status >= 500 || in_array($status, array(401, 402, 403, 404, 408, 409, 425, 429), true)) {
			return true;
		}

		// An account without credit is a plain 400 at some providers
		return ($status >= 400 && preg_match('/credit balance|billing|insufficient.{0,10}(quota|funds|balance)/i', $body) === 1);
	}

	/**
	 * The text of an Anthropic `system` (a string or text blocks).
	 *
	 * @param string|array $system
	 * @return string
	 */
	protected static function systemText($system) {
		return is_string($system) ? $system : self::blocksText($system);
	}

	/**
	 * The texts of content blocks, joined - or the string itself.
	 *
	 * @param string|array $blocks
	 * @return string
	 */
	protected static function blocksText($blocks) {

		if (is_string($blocks)) {
			return $blocks;
		}

		$texts = array();

		foreach ((array) $blocks as $block) {
			if (is_array($block) && isset($block['text']) && (!isset($block['type']) || $block['type'] === 'text')) {
				$texts[] = (string) $block['text'];
			}
		}

		return implode("\n\n", $texts);

	}

	/**
	 * Removes every cache_control marker (system blocks, tools, message blocks).
	 *
	 * @param array $payload
	 * @return array
	 */
	protected static function withoutCacheControl(array $payload) {

		foreach (array('system', 'tools') as $listKey) {
			if (isset($payload[$listKey]) && is_array($payload[$listKey])) {
				foreach ($payload[$listKey] as $i => $item) {
					if (is_array($item)) {
						unset($payload[$listKey][$i]['cache_control']);
					}
				}
			}
		}

		if (isset($payload['messages']) && is_array($payload['messages'])) {
			foreach ($payload['messages'] as $m => $message) {
				if (isset($message['content']) && is_array($message['content'])) {
					foreach ($message['content'] as $b => $block) {
						if (is_array($block)) {
							unset($payload['messages'][$m]['content'][$b]['cache_control']);
						}
					}
				}
			}
		}

		return $payload;

	}

	/**
	 * Tool arguments are named arguments: always a JSON object, `{}` when there are none (json_encode
	 * makes [] of an empty PHP array, which a strict endpoint refuses).
	 *
	 * @param mixed $input
	 * @return object|array
	 */
	protected static function asObject($input) {
		if (is_object($input)) {
			return $input;
		}
		return (is_array($input) && count($input)) ? $input : new stdClass();
	}

	/**
	 * A tool's input schema as a function's parameters: an object schema whose `properties` encodes as
	 * an object even when empty.
	 *
	 * @param array|object $schema
	 * @return array|object
	 */
	protected static function objectSchema($schema) {

		// Only the top level is touched: nested schemas went to the Anthropic API as they are and
		// encode the same way here.
		if (is_object($schema)) {
			$schema = (array) $schema;
		}

		if (!is_array($schema)) {
			$schema = array();
		}

		if (!isset($schema['type'])) {
			$schema['type'] = 'object';
		}

		if (!isset($schema['properties']) || $schema['properties'] === array()) {
			$schema['properties'] = new stdClass();
		}

		return $schema;

	}

}
