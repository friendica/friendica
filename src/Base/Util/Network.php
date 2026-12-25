<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Base\Util;

use Friendica\DI;
use Friendica\Base\Event\AvatarLookupEvent;
use Friendica\Domain\Contact\Contact;
use Friendica\Base\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Base\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Base\Network\HTTPClient\Client\HttpClientRequest;
use Friendica\Base\Network\HTTPException\NotModifiedException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\UriInterface;

class Network
{
	// Query parameters added by tracking and analytics platforms, removed from URLs before they are stored or fetched
	public const TRACKING_QUERY_PARAMS = [
		'utm_source', 'utm_medium', 'utm_term', 'utm_content', 'utm_campaign',
		// As seen from Purism
		'mtm_source', 'mtm_medium', 'mtm_term', 'mtm_content', 'mtm_campaign',
		'wt_mc', 'pk_campaign', 'pk_kwd', 'mc_cid', 'mc_eid',
		'fb_action_ids', 'fb_action_types', 'fb_ref',
		'awesm', 'wtrid',
		'woo_campaign', 'woo_source', 'woo_medium', 'woo_content', 'woo_term',
	];

	/**
	 * Return raw post data from a post request
	 *
	 * @return string post data
	 */
	public static function postdata()
	{
		return file_get_contents('php://input');
	}

	/**
	 * Check URL to see if it's real
	 *
	 * Take a URL from the wild, prepend http:// if necessary
	 * and check DNS to see if it's real (or check if is a valid IP address)
	 *
	 * @param string $url The URL to be validated
	 *
	 * @return string|boolean The actual working URL, false else
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	public static function isUrlValid(string $url)
	{
		if (DI::config()->get('system', 'disable_url_validation')) {
			return $url;
		}

		// no naked subdomains (allow localhost for tests)
		if (!str_contains($url, '.') && !str_contains($url, '/localhost/')) {
			return false;
		}

		if (!str_starts_with($url, 'http')) {
			$url = 'http://' . $url;
		}

		$xrd_timeout = DI::config()->get('system', 'xrd_timeout');
		$host        = parse_url($url, PHP_URL_HOST);

		if (empty($host) || !(filter_var($host, FILTER_VALIDATE_IP) || @dns_get_record($host . '.', DNS_A + DNS_AAAA))) {
			return false;
		}

		if (in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'])) {
			$options = [HttpClientOptions::VERIFY => true, HttpClientOptions::TIMEOUT => $xrd_timeout,
				HttpClientOptions::REQUEST           => HttpClientRequest::URLVERIFIER];
			try {
				$curlResult = DI::httpClient()->head($url, $options);
			} catch (\Exception $e) {
				return false;
			}

			// Workaround for systems that can't handle a HEAD request. Don't retry on timeouts.
			if (!$curlResult->isSuccess() && ($curlResult->getReturnCode() >= 400) && !in_array($curlResult->getReturnCode(), [408, 504])) {
				try {
					$curlResult = DI::httpClient()->get($url, HttpClientAccept::DEFAULT, $options);
				} catch (\Exception $e) {
					DI::logger()->notice('Got exception', ['code' => $e->getCode(), 'message' => $e->getMessage()]);
					return false;
				}
			}

			if (!$curlResult->isSuccess()) {
				DI::logger()->notice('Url not reachable', ['host' => $host, 'url' => $url]);
				return false;
			} elseif ($curlResult->isRedirectUrl()) {
				$url = $curlResult->getRedirectUrl();
			}
		}

		return $url;
	}

	/**
	 * Checks that email is an actual resolvable internet address
	 *
	 * @param string $addr The email address
	 * @return boolean True if it's a valid email address, false if it's not
	 */
	public static function isEmailDomainValid(string $addr): bool
	{
		if (DI::config()->get('system', 'disable_email_validation')) {
			return true;
		}

		if (! strpos($addr, '@')) {
			return false;
		}

		$h = substr($addr, strpos($addr, '@') + 1);

		// Concerning the @ see here: https://stackoverflow.com/questions/36280957/dns-get-record-a-temporary-server-error-occurred
		if ($h && (@dns_get_record($h, DNS_A + DNS_AAAA + DNS_MX) || filter_var($h, FILTER_VALIDATE_IP))) {
			return true;
		}
		if ($h && @dns_get_record($h, DNS_CNAME + DNS_MX)) {
			return true;
		}
		return false;
	}

	/**
	 * Check if URL is allowed
	 *
	 * Check $url against our list of allowed sites,
	 * wildcards allowed. If allowed_sites is unset return true;
	 *
	 * @param string $url URL which get tested
	 * @return boolean True if url is allowed otherwise return false
	 */
	public static function isUrlAllowed(string $url): bool
	{
		$h = @parse_url($url);

		if (! $h) {
			return false;
		}

		$str_allowed = DI::config()->get('system', 'allowed_sites');
		if (! $str_allowed) {
			return true;
		}

		$found = false;

		$host = strtolower($h['host']);

		// always allow our own site
		if ($host == strtolower((string) $_SERVER['SERVER_NAME'])) {
			return true;
		}

		$fnmatch = function_exists('fnmatch');
		$allowed = explode(',', (string) $str_allowed);

		foreach ($allowed as $a) {
			$pat = strtolower(trim($a));
			if (($fnmatch && fnmatch($pat, $host)) || ($pat == $host)) {
				$found = true;
				break;
			}
		}

		return $found;
	}

	/**
	 * Checks if the provided url domain is on the domain blocklist.
	 * Returns true if it is or malformed URL, false if not.
	 *
	 * @param string $url The url to check the domain from
	 *
	 * @return boolean
	 *
	 * @deprecated 2023.03 Use isUriBlocked instead
	 */
	public static function isUrlBlocked(string $url): bool
	{
		try {
			return self::isUriBlocked(new Uri($url));
		} catch (\Throwable) {
			DI::logger()->warning('Invalid URL', ['url' => $url]);
			return false;
		}
	}

	/**
	 * Checks if the provided URI domain is on the domain blocklist.
	 *
	 * @param UriInterface $uri
	 * @return boolean
	 */
	public static function isUriBlocked(UriInterface $uri): bool
	{
		if (!$uri->getHost()) {
			return false;
		}

		$domain_blocklist = DI::config()->get('system', 'blocklist', []);
		if (!$domain_blocklist) {
			return false;
		}

		foreach ($domain_blocklist as $domain_block) {
			if (!empty($domain_block['domain']) && fnmatch(strtolower((string) $domain_block['domain']), strtolower($uri->getHost()))) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Checks if the provided url is on the list of domains where redirects are blocked.
	 * Returns true if it is or malformed URL, false if not.
	 *
	 * @param string $url The url to check the domain from
	 *
	 * @return boolean
	 */
	public static function isRedirectBlocked(string $url): bool
	{
		$host = @parse_url($url, PHP_URL_HOST);
		if (!$host) {
			return false;
		}

		$no_redirect_list = DI::config()->get('system', 'no_redirect_list', []);
		if (!$no_redirect_list) {
			return false;
		}

		foreach ($no_redirect_list as $no_redirect) {
			if (fnmatch(strtolower((string) $no_redirect), strtolower($host))) {
				return true;
			}
		}

		return false;
	}

	/** Checks whether an outbound request targets a non-public address. */
	public static function isPrivateTarget(UriInterface $uri): bool
	{
		$host = $uri->getHost();
		if (!self::isRestrictedHost($host)) {
			return false;
		}

		return self::findNonPublicAddress($host, self::resolveHost($host)) !== null;
	}

	/**
	 * Resolves the host of an outbound request, so the connection can be pinned to the checked addresses.
	 *
	 * Without pinning, curl resolves the host a second time and DNS can point it elsewhere in between.
	 *
	 * @return string[]|null Addresses to connect to, empty when the target is not allowed, null when the host is not restricted
	 */
	public static function getPinnedAddresses(UriInterface $uri): ?array
	{
		$host = $uri->getHost();
		if (!self::isRestrictedHost($host)) {
			return null;
		}

		$addresses = self::resolveHost($host);
		if (self::findNonPublicAddress($host, $addresses) !== null) {
			return [];
		}

		// curl doesn't resolve an IP literal, there is nothing to pin
		if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
			return null;
		}

		// An empty list means the host couldn't be resolved, curl must not try it on its own
		return $addresses;
	}

	/**
	 * Builds a CURLOPT_RESOLVE entry that makes curl connect to the given addresses.
	 *
	 * @param string[] $addresses
	 */
	public static function getCurlResolveEntry(UriInterface $uri, array $addresses): string
	{
		$port = $uri->getPort() ?? (strtolower($uri->getScheme()) === 'https' ? 443 : 80);

		$addresses = array_map(fn (string $address): string => str_contains($address, ':') ? '[' . $address . ']' : $address, $addresses);

		return $uri->getHost() . ':' . $port . ':' . implode(',', $addresses);
	}

	/** Checks whether outbound requests to the host are limited to public addresses. */
	private static function isRestrictedHost(string $host): bool
	{
		// Coerce here because environment variables always arrive as strings ("false" would otherwise be truthy)
		// @todo Replace this check with a proper sanitation functionality (must work for env variables, config-files and database entries)
		if (!filter_var(DI::config()->get('system', 'block_private_addresses', true), FILTER_VALIDATE_BOOLEAN)) {
			return false;
		}

		if ($host === '') {
			return false;
		}

		if (strcasecmp($host, DI::baseUrl()->getHost()) === 0) {
			return false;
		}

		return !self::isAllowedInternalHost($host, (string) DI::config()->get('system', 'allowed_internal_hosts', ''));
	}

	/** @param string[] $addresses */
	private static function findNonPublicAddress(string $host, array $addresses): ?string
	{
		foreach ($addresses as $address) {
			if (IpAddress::isNonPublic($address)) {
				DI::logger()->info('Target is not on the public internet.', ['host' => $host, 'address' => $address]);
				return $address;
			}
		}

		return null;
	}

	/**
	 * Checks whether $host matches an entry of the comma-separated $allowedList.
	 *
	 * Entries may use fnmatch() wildcards. Matching is case-insensitive.
	 */
	public static function isAllowedInternalHost(string $host, string $allowedList): bool
	{
		foreach (explode(',', $allowedList) as $allowed) {
			$allowed = trim($allowed);
			if ($allowed !== '' && fnmatch(strtolower($allowed), strtolower($host))) {
				return true;
			}
		}

		return false;
	}

	/** @return string[] All resolved addresses for the host. */
	private static function resolveHost(string $host): array
	{
		$host = trim($host, '[]');

		if (filter_var($host, FILTER_VALIDATE_IP)) {
			return [$host];
		}

		$addresses = @gethostbynamel($host) ?: [];

		foreach (@dns_get_record($host . '.', DNS_AAAA) ?: [] as $record) {
			if (!empty($record['ipv6'])) {
				$addresses[] = $record['ipv6'];
			}
		}

		return $addresses;
	}

	/**
	 * Check if email address is allowed to register here.
	 *
	 * Compare against our list (wildcards allowed).
	 *
	 * @param  string $email email address
	 * @return boolean False if not allowed, true if allowed
	 *                       or if allowed list is not configured
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	public static function isEmailDomainAllowed(string $email): bool
	{
		$pos = strrpos($email, '@');
		if ($pos === false) {
			return false;
		}

		$domain = strtolower(trim(substr($email, $pos + 1)));
		if (!$domain) {
			return false;
		}

		$allowed = trim((string) DI::config()->get('system', 'allowed_email'));
		if ($allowed !== '' && !self::isDomainMatch($domain, explode(',', $allowed))) {
			return false;
		}

		$disallowed = trim((string) DI::config()->get('system', 'disallowed_email'));
		if ($disallowed !== '' && self::isDomainMatch($domain, explode(',', $disallowed))) {
			return false;
		}

		return true;
	}

	/**
	 * Checks for the existence of a domain in a domain list
	 *
	 * @param string $domain
	 * @param array  $domain_list
	 *
	 * @return boolean
	 */
	public static function isDomainMatch(string $domain, array $domain_list): bool
	{
		$found = false;

		foreach ($domain_list as $item) {
			$pat = strtolower(trim((string) $item));
			if (fnmatch($pat, $domain) || ($pat == $domain)) {
				$found = true;
				break;
			}
		}

		return $found;
	}

	/**
	 * Check if an email address is not on the list of forbidden email addresses.
	 *
	 * The list contains patterns for the whole address (wildcards allowed), e.g. "user@example.com",
	 * "user+*@example.com" or "*porn*@*". Matching is case-insensitive.
	 *
	 * @param  string $email email address
	 * @return boolean False if the address matches a forbidden pattern, true otherwise
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	public static function isEmailAddressAllowed(string $email): bool
	{
		$forbidden = trim((string) DI::config()->get('system', 'forbidden_email'));
		if ($forbidden === '') {
			return true;
		}

		return !self::isDomainMatch(strtolower(trim($email)), explode(',', $forbidden));
	}

	public static function lookupAvatarByEmail(string $email): string
	{
		$eventDispatcher = DI::eventDispatcher();

		$event = $eventDispatcher->dispatch(
			new AvatarLookupEvent(300, $email),
		);

		if (! $event->isSuccess()) {
			$event->setUrl(DI::baseUrl() . Contact::DEFAULT_AVATAR_PHOTO);
		}

		DI::logger()->info('Avatar: ' . $event->getEmail() . ' ' . $event->getUrl());
		return $event->getUrl();
	}

	/**
	 * Remove Google Analytics and other tracking platforms params from URL
	 *
	 * @param string $url Any user-submitted URL that may contain tracking params
	 *
	 * @return string The same URL stripped of tracking parameters
	 */
	public static function stripTrackingQueryParams(string $url): string
	{
		$urldata = parse_url($url);

		if (empty($urldata['query']) || !filter_var($url, FILTER_VALIDATE_URL)) {
			return $url;
		}

		parse_str($urldata['query'], $querydata);

		$querydata = array_diff_key($querydata, array_flip(self::TRACKING_QUERY_PARAMS));

		$urldata['query'] = http_build_query($querydata);

		try {
			return (string) Uri::fromParts($urldata);
		} catch (\Throwable) {
			DI::logger()->warning('Invalid URL', ['url' => $url]);
			return $url;
		}
	}

	/**
	 * Add the fragment of the original url to the final url when it got lost
	 *
	 * The final url is taken from "og:url" or the canonical link, they don't contain the fragment.
	 *
	 * @param string $url      Original url
	 * @param string $finalUrl Final url after following redirects, "og:url" and canonical links
	 *
	 * @return string final url with the fragment
	 */
	public static function keepFragment(string $url, string $finalUrl): string
	{
		$fragment = parse_url($url, PHP_URL_FRAGMENT);
		if (empty($fragment) || !empty(parse_url($finalUrl, PHP_URL_FRAGMENT))) {
			return $finalUrl;
		}

		return $finalUrl . '#' . $fragment;
	}

	/**
	 * Add a missing base path (scheme and host) to a given url
	 *
	 * @param string $url
	 * @param string $basepath
	 *
	 * @return string url
	 */
	public static function addBasePath(string $url, string $basepath): string
	{
		$url = trim($url);
		if (!empty(parse_url($url, PHP_URL_SCHEME)) || empty(parse_url($basepath, PHP_URL_SCHEME)) || empty($url) || empty(parse_url($url))) {
			return $url;
		}

		$path = parse_url('/' . ltrim($url, '/'));
		if ($path === false) {
			return $url;
		}

		$base = [
			'scheme' => parse_url($basepath, PHP_URL_SCHEME),
			'host'   => parse_url($basepath, PHP_URL_HOST),
		];

		$parts = array_merge($base, $path);
		return (string) Uri::fromParts((array) $parts);
	}

	/**
	 * Find the matching part between two url
	 *
	 * @param string $url1
	 * @param string $url2
	 *
	 * @return string The matching part or empty string on error
	 */
	public static function getUrlMatch(string $url1, string $url2): string
	{
		if (($url1 == '') || ($url2 == '')) {
			return '';
		}

		$url1 = Strings::normaliseLink($url1);
		$url2 = Strings::normaliseLink($url2);

		$parts1 = parse_url($url1);
		$parts2 = parse_url($url2);

		if (!isset($parts1['host']) || !isset($parts2['host'])) {
			return '';
		}

		if (empty($parts1['scheme'])) {
			$parts1['scheme'] = '';
		}
		if (empty($parts2['scheme'])) {
			$parts2['scheme'] = '';
		}

		if ($parts1['scheme'] != $parts2['scheme']) {
			return '';
		}

		if (empty($parts1['host'])) {
			$parts1['host'] = '';
		}
		if (empty($parts2['host'])) {
			$parts2['host'] = '';
		}

		if ($parts1['host'] != $parts2['host']) {
			return '';
		}

		if (empty($parts1['port'])) {
			$parts1['port'] = '';
		}
		if (empty($parts2['port'])) {
			$parts2['port'] = '';
		}

		if ($parts1['port'] != $parts2['port']) {
			return '';
		}

		$match = $parts1['scheme'] . '://' . $parts1['host'];

		if ($parts1['port']) {
			$match .= ':' . $parts1['port'];
		}

		if (empty($parts1['path'])) {
			$parts1['path'] = '';
		}
		if (empty($parts2['path'])) {
			$parts2['path'] = '';
		}

		$pathparts1 = explode('/', $parts1['path']);
		$pathparts2 = explode('/', $parts2['path']);

		$i    = 0;
		$path = '';
		do {
			$path1 = $pathparts1[$i] ?? '';
			$path2 = $pathparts2[$i] ?? '';

			if ($path1 == $path2) {
				$path .= $path1 . '/';
			}
		} while (($path1 == $path2) && ($i++ <= count($pathparts1)));

		$match .= $path;

		return Strings::normaliseLink($match);
	}

	/**
	 * Convert an URI to an IDN compatible URI
	 *
	 * @param string $uri
	 *
	 * @return string
	 */
	public static function convertToIdn(string $uri): string
	{
		$parts = parse_url($uri);
		if (!empty($parts['scheme']) && !empty($parts['host'])) {
			$parts['host'] = self::idnToAscii($parts['host']);
			$uri           = (string) Uri::fromParts($parts);
		} else {
			$parts = explode('@', $uri);
			if (count($parts) == 2) {
				$uri = $parts[0] . '@' . self::idnToAscii($parts[1]);
			} else {
				$uri = self::idnToAscii($uri);
			}
		}

		return $uri;
	}

	private static function idnToAscii(string $uri): string
	{
		if (!function_exists('idn_to_ascii')) {
			DI::logger()->error('IDN functions are missing.');
			return $uri;
		}
		return idn_to_ascii($uri);
	}

	/**
	 * Switch the scheme of an url between http and https
	 *
	 * @param string $url
	 *
	 * @return string Switched URL
	 */
	public static function switchScheme(string $url): string
	{
		$scheme = parse_url($url, PHP_URL_SCHEME);
		if (empty($scheme)) {
			return $url;
		}

		if ($scheme === 'http') {
			$url = str_replace('http://', 'https://', $url);
		} elseif ($scheme === 'https') {
			$url = str_replace('https://', 'http://', $url);
		}

		return $url;
	}

	/**
	 * Adds query string parameters to the provided URI. Replace the value of existing keys.
	 *
	 * @param string $path
	 * @param array  $additionalParams Associative array of parameters
	 *
	 * @return string
	 */
	public static function appendQueryParam(string $path, array $additionalParams): string
	{
		$parsed = parse_url($path);

		$params = [];
		if (!empty($parsed['query'])) {
			parse_str($parsed['query'], $params);
		}

		$params = array_merge($params, $additionalParams);

		$parsed['query'] = http_build_query($params);

		return (string) Uri::fromParts((array) $parsed);
	}

	/**
	 * Generates ETag and Last-Modified response headers and checks them against
	 * If-None-Match and If-Modified-Since request headers if present.
	 *
	 * Blocking function, sends 304 headers and exits if check passes.
	 *
	 * @param string $etag          The page etag
	 * @param string $last_modified The page last modification UTC date
	 *
	 * @return void
	 * @throws \Exception
	 */
	public static function checkEtagModified(string $etag, string $last_modified)
	{
		$last_modified = DateTimeFormat::utc($last_modified, 'D, d M Y H:i:s') . ' GMT';

		/**
		 * @see http://www.w3.org/Protocols/rfc2616/rfc2616-sec14.html#sec14.26
		 */
		$if_none_match     = filter_input(INPUT_SERVER, 'HTTP_IF_NONE_MATCH');
		$if_modified_since = filter_input(INPUT_SERVER, 'HTTP_IF_MODIFIED_SINCE');
		$flag_not_modified = null;
		if ($if_none_match) {
			$result = [];
			preg_match('/^(?:W\/")?([^"]+)"?$/i', $etag, $result);
			$etagTrimmed = $result[1];
			// Lazy exact ETag match, could check weak/strong ETags
			$flag_not_modified = $if_none_match == '*' || str_contains($if_none_match, $etagTrimmed);
		}

		if ($if_modified_since && (!$if_none_match || $flag_not_modified)) {
			// Lazy exact Last-Modified match, could check If-Modified-Since validity
			$flag_not_modified = $if_modified_since == $last_modified;
		}

		header('Etag: ' . $etag);
		header('Last-Modified: ' . $last_modified);

		if ($flag_not_modified) {
			throw new NotModifiedException();
		}
	}

	/**
	 * Check if the given URL is a valid HTTP/HTTPS URL
	 *
	 * @param string $url
	 * @return bool
	 */
	public static function isValidHttpUrl(string $url): bool
	{
		$scheme = parse_url($url, PHP_URL_SCHEME);
		return !empty($scheme) && in_array($scheme, ['http', 'https']) && parse_url($url, PHP_URL_HOST);
	}

	/**
	 * Check if the given URL is a valid AT Protocol URL
	 *
	 * @param string $url
	 * @return bool
	 */
	public static function isValidAtUrl(string $url): bool
	{
		return is_object(DI::atProtocol()->getUriObject($url));
	}

	/**
	 * Remove invalid parts from an URL
	 *
	 * @param string $url
	 * @return string sanitized URL
	 */
	public static function sanitizeUrl(string $url): string
	{
		$sanitized = $url = trim($url);

		foreach (['"', ' '] as $character) {
			$pos = strpos($sanitized, $character);
			if ($pos !== false) {
				$sanitized = trim(substr($sanitized, 0, $pos));
			}
		}

		if ($sanitized != $url) {
			DI::logger()->debug('Link got sanitized', ['url' => $url, 'sanitzed' => $sanitized]);
		}
		return $sanitized;
	}

	/**
	 * Creates an Uri object out of a given Uri string
	 *
	 * @param string|null $uri
	 * @return UriInterface|null
	 */
	public static function createUriFromString(?string $uri): ?UriInterface
	{
		if (empty($uri)) {
			return null;
		}

		try {
			return new Uri($uri);
		} catch (\Exception $e) {
			DI::logger()->debug('Invalid URI', ['code' => $e->getCode(), 'message' => $e->getMessage(), 'uri' => $uri]);
			return null;
		}
	}

	/**
	 * Remove an Url parameter
	 *
	 * @param string $url
	 * @param string $parameter
	 * @return string
	 * @throws MalformedUriException
	 */
	public static function removeUrlParameter(string $url, string $parameter): string
	{
		$parts = parse_url($url);
		if (empty($parts['query'])) {
			return $url;
		}

		parse_str($parts['query'], $data);

		unset($data[$parameter]);

		$parts['query'] = http_build_query($data);

		return (string) Uri::fromParts($parts);
	}

	/**
	 * Get base url without a path, fragment or query
	 *
	 * @param UriInterface $uri
	 * @return string baseurl
	 */
	public static function getBaseUrl(UriInterface $uri): string
	{
		return $uri
			->withUserInfo('')
			->withQuery('')
			->withFragment('')
			->withPath('');
	}
}
