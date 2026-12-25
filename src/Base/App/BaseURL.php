<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Base\App;

use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\System\System;
use Friendica\Base\Util\Strings;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\FoundException;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\MovedPermanentlyException;
use Friendica\Base\Network\HTTPException\TemporaryRedirectException;

/**
 * A class which checks and contains the basic environment for the BaseURL (url)
 */
class BaseURL extends Uri implements UriInterface
{
	public function __construct(IManageConfigValues $config, LoggerInterface $logger, array $server = [])
	{
		$url = $config->get('system', 'url');
		if (empty($url)) {
			$logger->critical('Invalid config - Missing system.url');
			$url = ServerRequest::getUriFromGlobals()
								->withQuery('')
								->withPath($this->determineURLPath($server));
		}

		// MalformedUriException is an InvalidArgumentException, which Dice swallows while resolving constructor parameters.
		try {
			parent::__construct($url);
		} catch (MalformedUriException $exception) {
			throw new \UnexpectedValueException(sprintf('Invalid system.url "%s"', $url), 0, $exception);
		}
	}

	/**
	 * Figure out if we are running at the top of a domain or in a subdirectory
	 */
	private function determineURLPath(array $server): string
	{
		/* Relative script path to the web server root
		 * Not all of those $_SERVER properties can be present, so we do by inverse priority order
		 */
		$relativeScriptPath = ($server['REDIRECT_URL'] ?? '')
				?: ($server['REDIRECT_URI'] ?? '')
					?: ($server['REDIRECT_SCRIPT_URL'] ?? '')
						?: ($server['SCRIPT_URL'] ?? '')
							?: $server['REQUEST_URI'] ?? '';

		/* $relativeScriptPath gives /relative/path/to/friendica/module/parameter
		 * QUERY_STRING gives pagename=module/parameter
		 *
		 * To get /relative/path/to/friendica we perform dirname() for as many levels as there are slashes in the QUERY_STRING
		 */
		if (!empty($relativeScriptPath)) {
			// Module
			if (!empty($server['QUERY_STRING'])) {
				return trim(dirname((string) $relativeScriptPath, substr_count(trim((string) $server['QUERY_STRING'], '/'), '/') + 1), '/');
			} else {
				// Root page
				$scriptPathParts = explode('?', (string) $relativeScriptPath, 2);
				return trim($scriptPathParts[0], '/');
			}
		}

		return '';
	}

	/**
	 * Removes the base url from an url. This avoids some mixed content problems.
	 *
	 * @param string $origURL
	 *
	 * @return string The cleaned url
	 */
	public function remove(string $origURL): string
	{
		// Remove the hostname from the url if it is an internal link
		$nurl = Strings::normaliseLink($origURL);
		$base = Strings::normaliseLink($this->__toString());
		$url  = str_replace($base . '/', '', $nurl);

		// if it is an external link return the original value
		if ($url === $nurl) {
			return $origURL;
		} else {
			return $url;
		}
	}

	/**
	 * Redirects to another module relative to the current Friendica base URL.
	 * If you want to redirect to a external URL, use System::externalRedirectTo()
	 *
	 * @param string $toUrl The destination URL (Default is empty, which is the default page of the Friendica node)
	 * @param bool   $ssl   if true, base URL will try to get called with https:// (works just for relative paths)
	 *
	 * @throws FoundException
	 * @throws MovedPermanentlyException
	 * @throws TemporaryRedirectException
	 *
	 * @throws InternalServerErrorException In Case the given URL is not relative to the Friendica node
	 */
	public function redirect(string $toUrl = '', bool $ssl = false): never
	{
		if (!empty(parse_url($toUrl, PHP_URL_SCHEME))) {
			throw new InternalServerErrorException("$toUrl is not a relative path, please use System::externalRedirectTo");
		}

		$redirectTo = $this->__toString() . '/' . ltrim($toUrl, '/');
		System::externalRedirect($redirectTo);
	}

	public function isLocalUrl(string $url): bool
	{
		try {
			return $this->isLocalUri(new Uri($url));
		} catch (\InvalidArgumentException) {
			// Malformed URLs and AT URIs (at://did:plc:...) can't be parsed, they are never local
			return false;
		}
	}

	public function isLocalUri(UriInterface $uri): bool
	{
		return
			// The leading www. stripping comes from Strings::normaliseLink it used to call
			(str_starts_with($uri->getHost(), 'www.') ? substr($uri->getHost(), 4) : $uri->getHost())
				== (str_starts_with($this->getHost(), 'www.') ? substr($this->getHost(), 4) : $this->getHost())
			&& str_starts_with($uri->getPath() . '/', rtrim($this->getPath(), '/') . '/')
			&& in_array($uri->getScheme(), ['http', 'https'], true) // We do not support serving Friendica on anything other than HTTP
			&& $uri->getPort() == $this->getPort()
			&& $uri->getUserInfo() == $this->getUserInfo();
	}
}
