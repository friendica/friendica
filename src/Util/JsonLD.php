<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Util;

use Friendica\Core\Cache\Enum\Duration;
use Exception;
use Friendica\Core\System;
use Friendica\DI;
use Friendica\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Network\HTTPClient\Client\HttpClientRequest;
use Friendica\Protocol\ActivityPub;
use GuzzleHttp\Psr7\Uri;
use InvalidArgumentException;
use stdClass;

/**
 * This class contain methods to work with JsonLD data
 */
class JsonLD
{
	/**
	 * Known @context URLs that are shipped as local copies in the static folder.
	 * Only these URLs may ever be resolved to a local file; a local path is never derived from the requested URL.
	 */
	private const CONTEXT_FILES = [
		'https://w3id.org/security/v1'                 => 'security-v1.jsonld',
		'https://w3id.org/security/data-integrity/v1'  => 'security-data-integrity-v1.jsonld',
		'https://w3id.org/security/multikey/v1'        => 'security-multikey-v1.jsonld',
		'https://w3id.org/identity/v1'                 => 'identity-v1.jsonld',
		'https://www.w3.org/ns/activitystreams'        => 'activitystreams.jsonld',
		'https://www.w3.org/ns/did/v1'                 => 'did-v1.jsonld',
		'https://funkwhale.audio/ns'                   => 'funkwhale.audio.jsonld',
		'http://schema.org'                            => 'schema.jsonld',
		'http://joinmastodon.org/ns'                   => 'joinmastodon.jsonld',
		'https://purl.archive.org/socialweb/webfinger' => 'socialweb-webfinger.jsonld',
		'https://purl.archive.org/socialweb/mls'       => 'socialweb-mls.jsonld',
		'https://www.w3.org/ns/cid/v1'                 => 'cid-v1.jsonld',
		'https://w3id.org/security/data-integrity/v2'  => 'data-integrity-v2.jsonld',
		'https://join-lemmy.org/context.json'          => 'join-lemmy.jsonld',
		'https://webmonetization.org/ns.jsonld'        => 'webmonetization.jsonld',
		'https://schema.org/'                          => 'schemaorg.jsonld',
		'https://schema.org/docs/jsonldcontext.json#'  => 'schemaorg.jsonld',
		'https://gotosocial.org/ns'                    => 'gotosocial.jsonld',
		'https://purl.archive.org/miscellany'          => 'miscellany.jsonld',
		'https://w3id.org/fep/2fa1'                    => 'fep-2fa1.jsonld',
		'https://w3id.org/fep/8a8e'                    => 'fep-8a8e.jsonld',
	];

	/** Terms of schema.org for the address of a place */
	private const ADDRESS_TERMS = ['address', 'PostalAddress', 'streetAddress', 'postalCode', 'addressLocality', 'addressRegion', 'addressCountry'];

	/** Accept header for remote @context documents. */
	private const CONTEXT_ACCEPT = 'application/ld+json,application/json;q=0.9';

	/** Timeout in seconds for fetching a remote @context. */
	private const CONTEXT_TIMEOUT = 5;

	/** Maximum size in bytes of a remote @context, the bundled schema.org context has about 210 KB. */
	private const CONTEXT_MAX_SIZE = 1048576;

	/**
	 * Known @context URL paths that are shipped as local copies, matched by their path alone
	 * because the same schema is served under several hosts.
	 */
	private const CONTEXT_PATH_FILES = [
		'/schemas/litepub-0.1.jsonld' => 'litepub-0.1.jsonld',
		'/apschema/v1.2'              => 'apschema.jsonld',
		'/apschema/v1.9'              => 'apschema.jsonld',
		'/apschema/v1.10'             => 'apschema.jsonld',
	];

	/**
	 * Loader for LD-JSON validation
	 *
	 * Known contexts are served from the bundled local copies, the local path comes only from the fixed map above.
	 * Other http(s) contexts are fetched through the HTTP client, which refuses private targets on every redirect hop.
	 *
	 * @return mixed the loaded data
	 * @throws \JsonLdException
	 */
	public static function documentLoader(string $url)
	{
		$file = self::CONTEXT_FILES[$url] ?? self::CONTEXT_PATH_FILES[parse_url($url, PHP_URL_PATH) ?: ''] ?? null;

		$localPath = $file !== null ? DI::basePath() . '/static/' . $file : null;
		$cacheKey  = 'documentLoader:' . ($localPath ?? $url);

		// Changes to our local copies have to be used immediately
		if ($localPath !== null) {
			$cacheKey .= ':' . filemtime($localPath);
		}

		$recursion = 0;

		$x = debug_backtrace();
		if ($x) {
			foreach ($x as $n) {
				if ($n['function'] === __FUNCTION__) {
					$recursion++;
				}
			}
		}

		if ($recursion > 5) {
			DI::logger()->error('jsonld bomb detected at: ' . $url);
			System::exit();
		}

		$result = DI::cache()->get($cacheKey);
		if (!is_null($result)) {
			return $result;
		}

		if ($localPath !== null) {
			$data = jsonld_default_document_loader($localPath);
			DI::cache()->set($cacheKey, $data, Duration::DAY);
			return $data;
		}

		// Failures are cached shorter, so a context that is temporarily unavailable is retried soon
		$data     = self::fetchDocument($url);
		$duration = $data !== null ? Duration::WEEK : Duration::HOUR;
		$data ??= self::emptyDocument($url);

		DI::cache()->set($cacheKey, $data, $duration);
		return $data;
	}

	/**
	 * Fetches an unknown @context, so its term definitions aren't lost.
	 *
	 * @return stdClass|null The remote document, null when the context can't or mustn't be fetched
	 */
	private static function fetchDocument(string $url): ?stdClass
	{
		try {
			if (!Network::isValidHttpUrl($url) || Network::isUriBlocked(new Uri($url))) {
				DI::logger()->info('Unsupported JSON-LD context URL', ['url' => $url]);
				return null;
			}
		} catch (InvalidArgumentException) {
			DI::logger()->info('Invalid JSON-LD context URL', ['url' => $url]);
			return null;
		}

		$response = DI::httpClient()->get($url, self::CONTEXT_ACCEPT, [
			HttpClientOptions::TIMEOUT        => self::CONTEXT_TIMEOUT,
			HttpClientOptions::CONTENT_LENGTH => self::CONTEXT_MAX_SIZE,
			HttpClientOptions::REQUEST        => HttpClientRequest::ACTIVITYPUB,
		]);
		if (!$response->isSuccess()) {
			DI::logger()->info('JSON-LD context could not be fetched', ['url' => $url, 'code' => $response->getReturnCode()]);
			return null;
		}

		$document = json_decode($response->getBodyString());
		if (!$document instanceof stdClass || !isset($document->{'@context'})) {
			DI::logger()->info('Fetched JSON-LD context is invalid', ['url' => $url]);
			return null;
		}

		return (object) ['contextUrl' => null, 'document' => $document, 'documentUrl' => $url];
	}

	/**
	 * Builds an empty remote document so that an unresolved @context contributes no term definitions.
	 */
	private static function emptyDocument(string $url): stdClass
	{
		return (object) ['contextUrl' => null, 'document' => (object) ['@context' => new stdClass()], 'documentUrl' => $url];
	}

	/**
	 * Checks if the given data contains suspicious commands that could be used in a malicious way, like @graph, @included or @reverse.
	 * If such commands are found, a warning is logged and false is returned.
	 *
	 * @param array $data
	 * @return boolean
	 */
	private static function isValidObject(array $data): bool
	{
		$command = self::getSuspiciousCommand($data);
		if ($command !== '') {
			DI::logger()->warning('Document with suspicious commands.', ['command' => $command, 'document' => $data]);
			return false;
		}

		return true;
	}

	/**
	 * Searches the keys and values of the given data for suspicious commands.
	 * The keys have to be checked on every level, since array_walk_recursive only reports keys with scalar values.
	 *
	 * @param array $data
	 * @return string The first suspicious command that had been found, empty if there is none
	 */
	private static function getSuspiciousCommand(array $data): string
	{
		$suspicious = ['@graph', '@included', '@reverse'];

		foreach ($data as $key => $value) {
			if (in_array((string) $key, $suspicious, true)) {
				return (string) $key;
			}

			if (is_array($value)) {
				$command = self::getSuspiciousCommand($value);
				if ($command !== '') {
					return $command;
				}
			} elseif (is_string($value) && in_array($value, $suspicious, true)) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Normalises a given JSON array
	 *
	 * @param array $json
	 *
	 * @return mixed|bool normalized JSON string
	 * @throws Exception
	 */
	public static function normalize($json)
	{
		if (!is_array($json) || !self::isValidObject($json)) {
			return [];
		}

		jsonld_set_document_loader('Friendica\Util\JsonLD::documentLoader');

		$jsonobj = json_decode(json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

		try {
			$normalized = jsonld_normalize($jsonobj, ['algorithm' => 'URDNA2015', 'format' => 'application/nquads']);
		} catch (Exception $e) {
			$normalized       = false;
			$messages         = [];
			$currentException = $e;
			do {
				$messages[] = $currentException->getMessage();
			} while ($currentException = $currentException->getPrevious());

			DI::logger()->notice('JsonLD normalize error', ['messages' => $messages]);
			DI::logger()->info('JsonLD normalize error', ['trace' => $e->getTraceAsString()]);
			DI::logger()->debug('JsonLD normalize error', ['jsonobj' => $jsonobj]);
		}

		return $normalized;
	}

	/**
	 * Compacts a given JSON array
	 *
	 * @param array $json
	 * @param bool  $logfailed
	 *
	 * @return array Compacted JSON array
	 * @throws Exception
	 */
	public static function compact($json, bool $logfailed = true): array
	{
		if (!is_array($json) || !self::isValidObject($json)) {
			return [];
		}

		jsonld_set_document_loader('Friendica\Util\JsonLD::documentLoader');

		$context = (object) [
			'as'        => 'https://www.w3.org/ns/activitystreams#',
			'w3id'      => 'https://w3id.org/security#',
			'ldp'       => 'http://www.w3.org/ns/ldp#',
			'vcard'     => 'http://www.w3.org/2006/vcard/ns#',
			'dfrn'      => 'http://purl.org/macgirvin/dfrn/1.0/',
			'diaspora'  => 'https://diasporafoundation.org/ns/',
			'ostatus'   => 'http://ostatus.org#',
			'dc'        => 'http://purl.org/dc/terms/',
			'toot'      => 'http://joinmastodon.org/ns#',
			'litepub'   => 'http://litepub.social/ns#',
			'sc'        => 'http://schema.org#',
			'pt'        => 'https://joinpeertube.org/ns#',
			'mobilizon' => 'https://joinmobilizon.org/ns#',
			'fedibird'  => 'http://fedibird.com/ns#',
			'misskey'   => 'https://misskey-hub.net/ns#',
			'pixelfed'  => 'http://pixelfed.org/ns#',
			'lemmy'     => 'https://join-lemmy.org/ns#',
			'quote'     => 'https://w3id.org/fep/044f#',
			'gts'       => 'https://gotosocial.org/ns#',
			'fw'        => 'https://funkwhale.audio/ns#',
			'skos'      => 'http://www.w3.org/2004/02/skos/core#',
			'fep8a8e'   => 'https://w3id.org/fep/8a8e/',
		];

		$orig_json = $json;

		$jsonobj = self::fixInvalidJsonLD($json);

		try {
			$compacted = jsonld_compact($jsonobj, $context);
		} catch (Exception $e) {
			$compacted = false;
			DI::logger()->notice('compacting error', ['msg' => $e->getMessage(), 'previous' => $e->getPrevious(), 'line' => $e->getLine()]);
			if ($logfailed && DI::config()->get('debug', 'ap_log_failure')) {
				$tempfile = tempnam(System::getTempPath(), 'failed-jsonld');
				file_put_contents($tempfile, json_encode(['json' => $orig_json, 'msg' => $e->getMessage(), 'previous' => $e->getPrevious()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
				DI::logger()->notice('Failed message stored', ['file' => $tempfile]);
			}
		}

		$json = json_decode(json_encode($compacted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true);
		if (!is_array($json) || !self::isValidObject($json)) {
			return [];
		}

		return $json;
	}

	/**
	 * Checks if the given JSON array can be covered completely by a JSON-LD signature.
	 *
	 * The signature is calculated on the RDF representation. Statements with relative IRIs, blank node predicates
	 * and other invalid data are silently skipped there, so the signature wouldn't cover them while they would
	 * still be processed after compaction. The same applies to data that is changed by fixInvalidJsonLD and
	 * to nodes that are described differently at several places in the document.
	 *
	 * @param array $json
	 * @return boolean
	 */
	public static function isSignable(array $json): bool
	{
		if (!self::isValidObject($json)) {
			return false;
		}

		jsonld_set_document_loader('Friendica\Util\JsonLD::documentLoader');

		try {
			$expanded = jsonld_expand(json_decode(json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
			$fixed    = jsonld_expand(self::fixInvalidJsonLD($json));
		} catch (Exception $e) {
			DI::logger()->notice('JsonLD expand error', ['msg' => $e->getMessage()]);
			return false;
		}

		$expanded = json_decode(json_encode($expanded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true);
		$fixed    = json_decode(json_encode($fixed, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true);

		if ($expanded !== $fixed) {
			DI::logger()->info('The document is changed by the JSON-LD fixes');
			return false;
		}

		if (!is_array($expanded) || count($expanded) !== 1) {
			DI::logger()->info('The document does not consist of a single node');
			return false;
		}

		$described = [];
		$problem   = self::getUnsignableData($expanded, $described);
		if ($problem !== '') {
			DI::logger()->info('The document contains data that is not covered by the signature', ['problem' => $problem]);
			return false;
		}

		return true;
	}

	/**
	 * Searches an element of an expanded JSON-LD document for data that would be skipped in the RDF representation
	 *
	 * @param mixed $element
	 * @param array $described Descriptions of the nodes that had been found so far, indexed by their IRI
	 * @return string Description of the first problem that had been found, empty if there is none
	 */
	private static function getUnsignableData($element, array &$described): string
	{
		if (!is_array($element)) {
			return '';
		}

		if (array_is_list($element)) {
			foreach ($element as $entry) {
				$problem = self::getUnsignableData($entry, $described);
				if ($problem !== '') {
					return $problem;
				}
			}
			return '';
		}

		if (array_key_exists('@value', $element)) {
			if (isset($element['@type']) && !self::isAbsoluteIri($element['@type'])) {
				return 'Invalid value type ' . $element['@type'];
			}
			if (isset($element['@language']) && !preg_match('/^[a-zA-Z]{1,8}(-[a-zA-Z0-9]{1,8})*$/', (string) $element['@language'])) {
				return 'Invalid language ' . $element['@language'];
			}
			if (isset($element['@direction']) || isset($element['@index'])) {
				return 'Unsupported @direction or @index';
			}
			return '';
		}

		if (array_key_exists('@list', $element)) {
			if (isset($element['@index'])) {
				return 'Unsupported @index';
			}
			return self::getUnsignableData($element['@list'], $described);
		}

		if (isset($element['@id'])) {
			if (!self::isAbsoluteIri($element['@id'])) {
				return 'Invalid id ' . $element['@id'];
			}
			if (count($element) > 1) {
				$description = json_encode($element);
				if (isset($described[$element['@id']]) && ($described[$element['@id']] !== $description)) {
					return 'Node is described differently at several places ' . $element['@id'];
				}
				$described[$element['@id']] = $description;
			}
		}

		foreach ($element['@type'] ?? [] as $type) {
			if (!self::isAbsoluteIri($type)) {
				return 'Invalid type ' . $type;
			}
		}

		foreach ($element as $property => $value) {
			if (in_array($property, ['@id', '@type'], true)) {
				continue;
			}
			if (!self::isAbsoluteIri($property)) {
				return 'Invalid property ' . $property;
			}
			$problem = self::getUnsignableData($value, $described);
			if ($problem !== '') {
				return $problem;
			}
		}

		return '';
	}

	/**
	 * Checks if the value is a well-formed absolute IRI. Blank node identifiers aren't accepted.
	 *
	 * @param mixed $value
	 * @return boolean
	 */
	private static function isAbsoluteIri($value): bool
	{
		return is_string($value) && preg_match('~^[A-Za-z][A-Za-z0-9+.\-]*:[^\x00-\x20<>"{}|\\\\^`#]*(#[^\x00-\x20<>"{}|\\\\^`#]*)?$~', $value) === 1;
	}

	private static function fixInvalidJsonLD(array $json): stdClass
	{
		if (empty($json['@context'])) {
			$json['@context'] = ActivityPub::CONTEXT;
		}

		// Preparation for adding possibly missing content to the context
		if (is_string($json['@context'])) {
			$json['@context'] = [$json['@context']];
		}

		if (is_array($json['@context'])) {
			// Remove empty entries from the context (a problem with WriteFreely)
			$json['@context'] = array_values(array_filter($json['@context']));

			// Workaround for servers with missing context
			// See issue https://github.com/nextcloud/social/issues/330
			if (!in_array('https://w3id.org/security/v1', $json['@context'])) {
				DI::logger()->debug('Missing security context');
				$json['@context'][] = 'https://w3id.org/security/v1';
			}
		}

		// Issue 14448: Peertube transmits an unexpected type and schema URL.
		$pixelfed = false;
		array_walk_recursive($json['@context'], function (&$value, $key) use (&$pixelfed): void {
			if (is_string($value) && str_contains($value, 'pixelfed.org/ns')) {
				$pixelfed = true;
			}
			if ($key == '@type' && $value == '@json') {
				DI::logger()->debug('"@json" converted to "@id"');
				$value = '@id';
			}
			if ($key == 'sc' && $value == 'http://schema.org/') {
				DI::logger()->debug('schema.org path fixed');
				$value = 'http://schema.org#';
			}
			// Issue 14630: Wordpress Event Bridge uses a URL that cannot be retrieved
			if (is_int($key) && in_array($value, ['https://schema.org', 'https://schema.org/'], true)) {
				DI::logger()->debug('https schema.org path fixed');
				$value = 'https://schema.org/docs/jsonldcontext.json#';
			}
		});

		// Pixelfed transmits the country of a place without defining the term
		if ($pixelfed && is_array($json['@context'])) {
			$json['@context'][] = ['country' => 'http://schema.org#addressCountry'];
		}

		// Bookwyrm transmits "id" fields with "null", which isn't allowed.
		$address = false;
		array_walk_recursive($json, function (&$value, $key) use (&$address): void {
			$address = $address || in_array($key, self::ADDRESS_TERMS, true);
			if ($key == 'id' && is_null($value)) {
				DI::logger()->debug('Fixed null id');
				$value = '';
			}
		});

		// Gancio transmits addresses without defining the terms, the WordPress Event Bridge uses the "http://schema.org/" namespace
		if ($address && is_array($json['@context'])) {
			$json['@context'][] = array_combine(self::ADDRESS_TERMS, array_map(fn (string $term): string => 'http://schema.org#' . $term, self::ADDRESS_TERMS));
		}

		return json_decode(json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}

	/**
	 * Fetches an element array from a JSON array
	 *
	 * @return array|null fetched element or null
	 */
	public static function fetchElementArray($array, $element, $key = null, $type = null, $type_value = null)
	{
		if (!isset($array[$element])) {
			return null;
		}

		// If it isn't an array yet, make it to one
		if (!is_array($array[$element]) || !is_int(key($array[$element]))) {
			$array[$element] = [$array[$element]];
		}

		$elements = [];

		foreach ($array[$element] as $entry) {
			if (!is_array($entry) || is_null($key)) {
				$item = $entry;
			} elseif (isset($entry[$key])) {
				$item = $entry[$key];
			}

			if (isset($item) && (is_null($type) || is_null($type_value) || isset($item[$type]) && $item[$type] == $type_value)) {
				$elements[] = $item;
			}
		}

		return $elements;
	}

	/**
	 * Fetches an element from a JSON array
	 *
	 * @param $array
	 * @param $element
	 * @param $key
	 * @param $type
	 * @param $type_value
	 *
	 * @return mixed|null fetched element. If the element is not found, null is returned.
	 */
	public static function fetchElement($array, $element, $key = '@id', $type = null, $type_value = null)
	{
		if (empty($array)) {
			return null;
		}

		if (!isset($array[$element])) {
			return null;
		}

		if (!is_array($array[$element])) {
			return $array[$element];
		}

		if (is_null($type) || is_null($type_value)) {
			$element_array = self::fetchElementArray($array, $element, $key);
			if (is_null($element_array)) {
				return null;
			}

			return array_shift($element_array);
		}

		$element_array = self::fetchElementArray($array, $element);
		if (is_null($element_array)) {
			return null;
		}

		foreach ($element_array as $entry) {
			if (isset($entry[$key]) && isset($entry[$type]) && ($entry[$type] == $type_value)) {
				return $entry[$key];
			}
		}

		return null;
	}
}
