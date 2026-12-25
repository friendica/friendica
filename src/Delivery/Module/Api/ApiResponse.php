<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Arrays;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\XML;
use Psr\Log\LoggerInterface;
use Friendica\Delivery\Api\Factory\Twitter\User as TwitterUser;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

/**
 * This class is used to format and create API responses
 */
class ApiResponse extends Response
{
	/** @var L10n */
	protected $l10n;
	/** @var Arguments */
	protected $args;
	/** @var LoggerInterface */
	protected $logger;
	/** @var BaseURL */
	protected $baseUrl;
	/** @var TwitterUser */
	protected $twitterUser;
	/** @var array */
	protected $server;
	/** @var string */
	protected $jsonpCallback;

	public function __construct(
		L10n $l10n,
		Arguments $args,
		LoggerInterface $logger,
		BaseURL $baseUrl,
		TwitterUser $twitterUser,
		private readonly IManageConfigValues $config,
		array $server = [],
		string $jsonpCallback = '',
	) {
		$this->l10n          = $l10n;
		$this->args          = $args;
		$this->logger        = $logger;
		$this->baseUrl       = $baseUrl;
		$this->twitterUser   = $twitterUser;
		$this->server        = $server;
		$this->jsonpCallback = $jsonpCallback;
	}

	/**
	 * Minimum duration in seconds of an API call to be written to the profiling log (system.api_profiler_limit)
	 */
	public function getProfilerLimit(): float
	{
		return (float) $this->config->get('system', 'api_profiler_limit');
	}

	/**
	 * Creates the XML from a JSON style array
	 *
	 * @param array  $data         JSON style array
	 * @param string $root_element Name of the root element
	 *
	 * @return string The XML data
	 * @throws \Exception
	 */
	public function createXML(array $data, string $root_element): string
	{
		$childname = key($data);
		$data2     = array_pop($data);

		$namespaces = [
			''          => 'http://api.twitter.com',
			'statusnet' => 'http://status.net/schema/api/1/',
			'friendica' => 'http://friendi.ca/schema/api/1/',
			'georss'    => 'http://www.georss.org/georss',
		];

		/// @todo Auto detection of needed namespaces
		if (in_array($root_element, ['ok', 'hash', 'config', 'version', 'ids', 'notes', 'photos'])) {
			$namespaces = [];
		}

		if (is_array($data2)) {
			$key = key($data2);
			Arrays::walkRecursive($data2, [\Friendica\Delivery\Module\Api\ApiResponse::class, 'reformatXML']);

			if ($key == '0') {
				$data4 = [];
				$i     = 1;

				foreach ($data2 as $item) {
					$data4[$i++ . ':' . $childname] = $item;
				}

				$data2 = $data4;
			}
		}

		$data3 = [$root_element => $data2];

		return XML::fromArray($data3, $dummy, false, $namespaces);
	}

	/**
	 * Set values for RSS template
	 *
	 * @param array $arr Array to be passed to template
	 * @param int   $cid Contact ID of template
	 *
	 * @return array
	 * @throws InternalServerErrorException
	 */
	private function addRSSValues(array $arr, int $cid): array
	{
		if (empty($cid)) {
			return $arr;
		}

		$user_info = $this->twitterUser->createFromContactId($cid)->toArray();

		$arr['$user'] = $user_info;
		$arr['$rss']  = [
			'alternate'    => $user_info['url'],
			'self'         => $this->baseUrl . '/' . $this->args->getQueryString(),
			'base'         => $this->baseUrl,
			'updated'      => DateTimeFormat::utcNow(DateTimeFormat::API),
			'atom_updated' => DateTimeFormat::utcNow(DateTimeFormat::ATOM),
			'language'     => $user_info['lang'],
			'logo'         => $this->baseUrl . '/images/friendica-32.png',
		];

		return $arr;
	}

	/**
	 * Formats the data according to the data type
	 *
	 * @param string $root_element Name of the root element
	 * @param string $type         Return type (atom, rss, xml, json)
	 * @param array  $data         JSON style array
	 * @param int    $cid          ID of the contact for RSS
	 *
	 * @return array|string (string|array) XML data or JSON data
	 * @throws InternalServerErrorException
	 */
	public function formatData(string $root_element, string $type, array $data, int $cid = 0)
	{
		switch ($type) {
			case 'rss':
				$data = $this->addRSSValues($data, $cid);
				// no break
			case 'atom':
			case 'xml':
				return $this->createXML($data, $root_element);

			case 'json':
			default:
				return $data;
		}
	}

	/**
	 * Callback function to transform the array in an array that can be transformed in a XML file
	 *
	 * @param mixed  $item Array item value
	 * @param string $key  Array key
	 *
	 * @return boolean
	 */
	public static function reformatXML(&$item, string &$key): bool
	{
		if (is_bool($item)) {
			$item = ($item ? 'true' : 'false');
		}

		if (str_starts_with($key, 'statusnet_')) {
			$key = 'statusnet:' . substr($key, 10);
		} elseif (str_starts_with($key, 'friendica_')) {
			$key = 'friendica:' . substr($key, 10);
		}
		return true;
	}

	/**
	 * Add formatted error message to response
	 *
	 * @param int         $code
	 * @param string      $description
	 * @param string      $message
	 * @param string|null $format
	 *
	 * @return void
	 * @throws InternalServerErrorException
	 */
	public function error(int $code, string $description, string $message, ?string $format = null)
	{
		$error = [
			'error'   => $message ?: $description,
			'code'    => $code . ' ' . $description,
			'request' => $this->args->getQueryString(),
		];

		$this->setHeader(($this->server['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' ' . $code . ' ' . $description);

		$this->addFormattedContent('status', ['status' => $error], $format);
	}

	/**
	 * Add formatted data according to the data type to the response.
	 *
	 * @param string      $root_element
	 * @param array       $data   An array with a single element containing the returned result
	 * @param string|null $format Output format (xml, json, rss, atom)
	 * @param int         $cid
	 *
	 * @return void
	 * @throws InternalServerErrorException
	 */
	public function addFormattedContent(string $root_element, array $data, ?string $format = null, int $cid = 0)
	{
		$format ??= 'json';

		$return = $this->formatData($root_element, $format, $data, $cid);

		switch ($format) {
			case 'xml':
				$this->setType(static::TYPE_XML);
				break;

			case 'json':
				$this->setType(static::TYPE_JSON);
				if (!empty($return)) {
					$json = json_encode(end($return));
					if ($this->jsonpCallback) {
						$json = $this->jsonpCallback . '(' . $json . ')';
					}
					$return = $json;
				}
				break;

			case 'rss':
				$this->setType(static::TYPE_RSS);
				break;

			case 'atom':
				$this->setType(static::TYPE_ATOM);
				break;
		}

		$this->addContent($return);
	}

	/**
	 * Wrapper around addFormattedContent() for JSON only responses
	 *
	 * @param array $data
	 *
	 * @return void
	 * @throws InternalServerErrorException
	 */
	public function addJsonContent(array $data)
	{
		$this->addFormattedContent('content', ['content' => $data], static::TYPE_JSON);
	}

	/**
	 * Quit execution with the message that the endpoint isn't implemented
	 *
	 * @param string $method
	 * @param array  $request (optional) The request content of the current call for later analysis
	 *
	 * @return void
	 * @throws \Exception
	 */
	public function unsupported(string $method = 'all', array $request = [])
	{
		$path = $this->args->getQueryString();
		$this->logger->info(
			'Unimplemented API call',
			[
				'method'  => $method,
				'path'    => $path,
				'agent'   => $this->server['HTTP_USER_AGENT'] ?? '',
				'request' => $request,
			],
		);
		$error = $this->l10n->t('API endpoint %s %s is not implemented but might be in the future.', strtoupper($method), $path);

		$this->error(501, 'Not Implemented', $error);
	}
}
