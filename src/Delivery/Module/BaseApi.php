<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use DateTime;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Router;
use Friendica\Base\App\AppHelper;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Delivery\Module\Special\HTTPException as ModuleHTTPException;
use Friendica\Delivery\Api\Object\Mastodon\Error;
use Friendica\Delivery\Api\Object\Mastodon\Status;
use Friendica\Delivery\Api\Object\Mastodon\TimelineOrderByTypes;
use Friendica\Feature\Auth\BasicAuth;
use Friendica\Feature\Auth\OAuth;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\Profiler;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\UnauthorizedException;

abstract class BaseApi extends BaseModule
{
	public const LOG_PREFIX = 'API {action} - ';

	public const SCOPE_READ   = 'read';
	public const SCOPE_WRITE  = 'write';
	public const SCOPE_FOLLOW = 'follow';
	public const SCOPE_PUSH   = 'push';
	public const SCOPE_ANY    = 'any';

	/**
	 * @var array
	 */
	protected static $boundaries = [];

	/**
	 * @var array
	 */
	protected static $request = [];

	/** @var AppHelper */
	protected $appHelper;

	/** @var ApiResponse */
	protected $response;

	/** @var \Friendica\Delivery\Api\Factory\Mastodon\Error */
	protected $errorFactory;

	public function __construct(
		\Friendica\Delivery\Api\Factory\Mastodon\Error $errorFactory,
		AppHelper $appHelper,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		ApiResponse $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->appHelper    = $appHelper;
		$this->errorFactory = $errorFactory;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function checkScope(): void
	{
		switch ($this->args->getMethod()) {
			case Router::DELETE:
			case Router::PATCH:
			case Router::POST:
			case Router::PUT:
				$this->checkAllowedScope(self::SCOPE_WRITE);

				if (!self::getCurrentUserID()) {
					throw new ForbiddenException($this->t('Permission denied.'));
				}
				break;
		}
	}

	/**
	 * Additionally checks, if the caller is permitted to do this action
	 *
	 * {@inheritDoc}
	 *
	 * @param bool $scopecheck Deprecated parameter kept for BC promise, scope is now checked via dispatch()
	 *
	 * @throws ForbiddenException
	 *
	 * @deprecated 2026.08 Use {@see IRequestHandler::handleRequest()} instead
	 */
	public function run(ModuleHTTPException $httpException, array $request = [], bool $scopecheck = true): ResponseInterface
	{
		try {
			return parent::run($httpException, $request);
		} finally {
			$this->saveProfilingLog();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function handleRequest(ServerRequestInterface $request): ResponseInterface
	{
		try {
			return parent::handleRequest($request);
		} finally {
			$this->saveProfilingLog();
		}
	}

	/**
	 * Writes the profiling data of this API call to the log, using the called URL as message,
	 * if the call lasted at least as long as configured in system.api_profiler_limit
	 */
	private function saveProfilingLog(): void
	{
		$limit = $this->response->getProfilerLimit();
		if ($limit > 0 && (microtime(true) - $this->profiler->get('start')) < $limit) {
			return;
		}

		$this->profiler->saveLog($this->logger, ($this->server['REQUEST_METHOD'] ?? $this->args->getMethod()) . ' ' . ($this->server['REQUEST_URI'] ?? $this->args->getQueryString()));
	}

	/**
	 * Processes data from GET requests and sets paging conditions
	 *
	 * @param array $request       Custom REQUEST array
	 * @param array $condition     Existing conditions to merge
	 * @return array paging data condition parameters data
	 * @throws \Exception
	 */
	protected function addPagingConditions(array $request, array $condition): array
	{
		$requested_order = $request['friendica_order'];
		if ($requested_order == TimelineOrderByTypes::ID) {
			if (!empty($request['max_id'])) {
				$condition = DBA::mergeConditions($condition, ["`uri-id` < ?", intval($request['max_id'])]);
			}

			if (!empty($request['since_id'])) {
				$condition = DBA::mergeConditions($condition, ["`uri-id` > ?", intval($request['since_id'])]);
			}

			if (!empty($request['min_id'])) {
				$condition = DBA::mergeConditions($condition, ["`uri-id` > ?", intval($request['min_id'])]);
			}
		} else {
			$order_field = match ($requested_order) {
				TimelineOrderByTypes::RECEIVED,
				TimelineOrderByTypes::CHANGED,
				TimelineOrderByTypes::EDITED,
				TimelineOrderByTypes::CREATED,
				TimelineOrderByTypes::COMMENTED => $requested_order,
				default                         => throw new \Exception("Unrecognized request order: $requested_order"),
			};

			if (!empty($request['max_id'])) {
				$condition = DBA::mergeConditions($condition, ["`$order_field` < ?", DateTimeFormat::convert($request['max_id'], DateTimeFormat::MYSQL)]);
			}

			if (!empty($request['since_id'])) {
				$condition = DBA::mergeConditions($condition, ["`$order_field` > ?", DateTimeFormat::convert($request['since_id'], DateTimeFormat::MYSQL)]);
			}

			if (!empty($request['min_id'])) {
				$condition = DBA::mergeConditions($condition, ["`$order_field` > ?", DateTimeFormat::convert($request['min_id'], DateTimeFormat::MYSQL)]);
			}
		}

		return $condition;
	}

	/**
	 * Processes data from GET requests and sets paging conditions
	 *
	 * @param array $request  Custom REQUEST array
	 * @param array $params   Existing $params element to build on
	 * @return array ordering data added to the params blocks that was passed in
	 * @throws \Exception
	 */
	protected function buildOrderAndLimitParams(array $request, array $params = []): array
	{
		$requested_order = $request['friendica_order'];
		$order_field     = match ($requested_order) {
			TimelineOrderByTypes::CHANGED,
			TimelineOrderByTypes::CREATED,
			TimelineOrderByTypes::COMMENTED,
			TimelineOrderByTypes::EDITED,
			TimelineOrderByTypes::RECEIVED => $requested_order,
			default                        => 'uri-id',
		};

		if (!empty($request['min_id'])) {
			$params['order'] = [$order_field];
		} else {
			$params['order'] = [$order_field => true];
		}

		$params['limit'] = $request['limit'];

		return $params;
	}

	/**
	 * Update the ID/time boundaries for this result set. Used for building Link Headers
	 *
	 * @param Status $status
	 * @param array $post_item
	 * @param string $order
	 * @return void
	 * @throws \Exception
	 */
	protected function updateBoundaries(Status $status, array $post_item, string $order)
	{
		try {
			switch ($order) {
				case TimelineOrderByTypes::CHANGED:
					if (!empty($status->friendicaExtension()->changedAt())) {
						self::setBoundaries(new DateTime(DateTimeFormat::utc($status->friendicaExtension()->changedAt(), DateTimeFormat::JSON)));
					}
					break;
				case TimelineOrderByTypes::CREATED:
					if (!empty($status->createdAt())) {
						self::setBoundaries(new DateTime(DateTimeFormat::utc($status->createdAt(), DateTimeFormat::JSON)));
					}
					break;
				case TimelineOrderByTypes::COMMENTED:
					if (!empty($status->friendicaExtension()->commentedAt())) {
						self::setBoundaries(new DateTime(DateTimeFormat::utc($status->friendicaExtension()->commentedAt(), DateTimeFormat::JSON)));
					}
					break;
				case TimelineOrderByTypes::EDITED:
					if (!empty($status->editedAt())) {
						self::setBoundaries(new DateTime(DateTimeFormat::utc($status->editedAt(), DateTimeFormat::JSON)));
					}
					break;
				case TimelineOrderByTypes::RECEIVED:
					if (!empty($status->friendicaExtension()->receivedAt())) {
						self::setBoundaries(new DateTime(DateTimeFormat::utc($status->friendicaExtension()->receivedAt(), DateTimeFormat::JSON)));
					}
					break;
				case TimelineOrderByTypes::ID:
				default:
					self::setBoundaries($post_item['uri-id']);
			}
		} catch (\Exception $e) {
			$this->logger->debug('Error processing page boundary calculation, skipping', ['error' => $e]);
		}
	}

	/**
	 * Processes data from GET requests and sets defaults
	 *
	 * @param array      $defaults Associative array of expected request keys and their default typed value. A null
	 *                             value will remove the request key from the resulting value array.
	 * @param array $request       Custom REQUEST array, superglobal instead
	 * @return array request data
	 * @throws \Exception
	 */
	public function getRequest(array $defaults, array $request): array
	{
		self::$request    = $request;
		self::$boundaries = [];

		unset(self::$request['pagename']);

		return $this->checkDefaults($defaults, $request);
	}

	/**
	 * Set boundaries for the "link" header
	 *
	 * @param int|\DateTime $id
	 */
	protected static function setBoundaries($id)
	{
		self::$boundaries['min'] ??= $id;

		self::$boundaries['max'] ??= $id;

		self::$boundaries['min'] = min(self::$boundaries['min'], $id);
		self::$boundaries['max'] = max(self::$boundaries['max'], $id);
	}

	/**
	 * Get the "link" header with "next" and "prev" links
	 *
	 * @deprecated 2026.08 Use {@see self::getPaginationLinkHeaderValue()} instead
	 * @return string
	 */
	protected static function getLinkHeader(bool $asDate = false): string
	{
		@trigger_error('Method `' . __METHOD__ . '()` is deprecated since 2026.08 and will be removed after 5 months, use `BaseApi::getPaginationLinkHeaderValue()` instead.', E_USER_DEPRECATED);
		if (empty(self::$boundaries)) {
			return '';
		}

		$request = self::$request;

		unset($request['min_id']);
		unset($request['max_id']);
		unset($request['since_id']);

		$prev_request = $next_request = $request;

		if ($asDate) {
			$max_date               = self::$boundaries['max'];
			$min_date               = self::$boundaries['min'];
			$prev_request['min_id'] = $max_date->format(DateTimeFormat::JSON);
			$next_request['max_id'] = $min_date->format(DateTimeFormat::JSON);
		} else {
			$prev_request['min_id'] = self::$boundaries['max'];
			$next_request['max_id'] = self::$boundaries['min'];
		}

		$command = DI::baseUrl() . '/' . DI::args()->getCommand();

		$prev = $command . '?' . http_build_query($prev_request);
		$next = $command . '?' . http_build_query($next_request);

		return 'Link: <' . $next . '>; rel="next", <' . $prev . '>; rel="prev"';
	}

	/**
	 * Get the "link" header with "next" and "prev" links for an offset/limit type call
	 *
	 * @deprecated 2026.08 Use {@see self::getOffsetAndLimitPaginationLinkHeaderValue()} instead
	 * @return string
	 */
	protected static function getOffsetAndLimitLinkHeader(int $offset, int $limit): string
	{
		@trigger_error('Method `' . __METHOD__ . '()` is deprecated since 2026.08 and will be removed after 5 months, use `BaseApi::getOffsetAndLimitPaginationLinkHeaderValue()` instead.', E_USER_DEPRECATED);
		$request = self::$request;

		unset($request['offset']);
		$request['limit'] = $limit;

		$prev_request = $next_request = $request;

		$prev_request['offset'] = $offset - $limit;
		$next_request['offset'] = $offset + $limit;

		$command = DI::baseUrl() . '/' . DI::args()->getCommand();

		$prev = $command . '?' . http_build_query($prev_request);
		$next = $command . '?' . http_build_query($next_request);

		if ($prev_request['offset'] >= 0) {
			return 'Link: <' . $next . '>; rel="next", <' . $prev . '>; rel="prev"';
		} else {
			return 'Link: <' . $next . '>; rel="next"';
		}
	}

	/**
	 * Set the "link" header with "next" and "prev" links
	 *
	 * @deprecated 2026.08 Use {@see self::setPaginationLinkHeader()} instead
	 * @return void
	 */
	protected static function setLinkHeader(bool $asDate = false)
	{
		@trigger_error('Method `' . __METHOD__ . '()` is deprecated since 2026.08 and will be removed after 5 months, use `BaseApi::setPaginationLinkHeader()` instead.', E_USER_DEPRECATED);
		$header = self::getLinkHeader($asDate);
		if (!empty($header)) {
			header($header);
		}
	}

	/**
	 * Set the "link" header with "next" and "prev" links
	 *
	 * @deprecated 2026.08 Use {@see self::setPaginationLinkHeaderByOffsetLimit()} instead
	 * @return void
	 */
	protected static function setLinkHeaderByOffsetLimit(int $offset, int $limit)
	{
		@trigger_error('Method `' . __METHOD__ . '()` is deprecated since 2026.08 and will be removed after 5 months, use `BaseApi::setPaginationLinkHeaderByOffsetLimit()` instead.', E_USER_DEPRECATED);
		$header = self::getOffsetAndLimitLinkHeader($offset, $limit);
		if (!empty($header)) {
			header($header);
		}
	}

	/**
	 * Get the pagination "link" header value with "next" and "prev" links
	 *
	 * @return string
	 */
	protected function getPaginationLinkHeaderValue(bool $asDate = false): string
	{
		if (empty(self::$boundaries)) {
			return '';
		}

		$request = self::$request;

		unset($request['min_id']);
		unset($request['max_id']);
		unset($request['since_id']);

		$prev_request = $next_request = $request;

		if ($asDate) {
			$max_date               = self::$boundaries['max'];
			$min_date               = self::$boundaries['min'];
			$prev_request['min_id'] = $max_date->format(DateTimeFormat::JSON);
			$next_request['max_id'] = $min_date->format(DateTimeFormat::JSON);
		} else {
			$prev_request['min_id'] = self::$boundaries['max'];
			$next_request['max_id'] = self::$boundaries['min'];
		}

		$command = (string) $this->baseUrl . '/' . $this->args->getCommand();

		$prev = $command . '?' . http_build_query($prev_request);
		$next = $command . '?' . http_build_query($next_request);

		return '<' . $next . '>; rel="next", <' . $prev . '>; rel="prev"';
	}

	/**
	 * Get the pagination "link" header value with "next" and "prev" links for an offset/limit type call
	 *
	 * @return string
	 */
	protected function getOffsetAndLimitPaginationLinkHeaderValue(int $offset, int $limit): string
	{
		$request = self::$request;

		unset($request['offset']);
		$request['limit'] = $limit;

		$prev_request = $next_request = $request;

		$prev_request['offset'] = $offset - $limit;
		$next_request['offset'] = $offset + $limit;

		$command = (string) $this->baseUrl . '/' . $this->args->getCommand();

		$prev = $command . '?' . http_build_query($prev_request);
		$next = $command . '?' . http_build_query($next_request);

		if ($prev_request['offset'] >= 0) {
			return '<' . $next . '>; rel="next", <' . $prev . '>; rel="prev"';
		} else {
			return '<' . $next . '>; rel="next"';
		}
	}

	/**
	 * Set the pagination "link" header with "next" and "prev" links
	 *
	 * @return void
	 */
	protected function setPaginationLinkHeader(bool $asDate = false): void
	{
		$header = $this->getPaginationLinkHeaderValue($asDate);
		if (!empty($header)) {
			$this->response->setHeader($header, 'Link');
		}
	}

	/**
	 * Set the pagination "link" header with "next" and "prev" links for an offset/limit type call
	 *
	 * @return void
	 */
	protected function setPaginationLinkHeaderByOffsetLimit(int $offset, int $limit): void
	{
		$header = $this->getOffsetAndLimitPaginationLinkHeaderValue($offset, $limit);
		if (!empty($header)) {
			$this->response->setHeader($header, 'Link');
		}
	}

	/**
	 * Get current application token
	 *
	 * @return array token
	 */
	public static function getCurrentApplication()
	{
		$token = OAuth::getCurrentApplicationToken();

		if (empty($token)) {
			$token = BasicAuth::getCurrentApplicationToken();
		}

		return $token;
	}

	/**
	 * Get current user id, returns 0 if not logged in
	 *
	 * @return int User ID
	 */
	public static function getCurrentUserID()
	{
		$uid = OAuth::getCurrentUserID();

		if (empty($uid)) {
			$uid = BasicAuth::getCurrentUserID(false);
		}

		return (int) $uid;
	}

	/**
	 * Check whether the current API user has moderator privileges.
	 * Halts execution with a 403 JSON error when access is missing.
	 */
	protected function checkModeratorAccess(): void
	{
		$uid = self::getCurrentUserID();
		if (empty($uid) || !User::isModerator($uid)) {
			$this->logger->warning('Denied access to moderation API endpoint', [
				'uid'     => $uid,
				'command' => $this->args->getCommand(),
			]);
			$this->logAndJsonError(403, $this->errorFactory->Forbidden());
		}
	}

	/**
	 * Check if the provided scope does exist.
	 * halts execution on missing scope or when not logged in.
	 *
	 * @param string $scope the requested scope (read, write, follow, push, any)
	 */
	public function checkAllowedScope(string $scope)
	{
		try {
			$token = self::getCurrentApplication();
		} catch (UnauthorizedException $th) {
			$this->logAndJsonError(401, $this->errorFactory->Unauthorized($th->getMessage()));
		} catch (\Throwable $th) {
			$this->logAndJsonError(403, $this->errorFactory->Forbidden($th->getMessage()));
		}

		if (empty($token)) {
			$this->logger->notice('Empty application token');
			$this->logAndJsonError(403, $this->errorFactory->Forbidden());
		}

		if ($scope === self::SCOPE_ANY) {
			return;
		}

		if (!isset($token[$scope])) {
			$this->logger->warning('The requested scope does not exist', ['scope' => $scope, 'application' => $token]);
			$this->logAndJsonError(403, $this->errorFactory->Forbidden());
		}

		if (empty($token[$scope])) {
			$this->logger->warning('The requested scope is not allowed', ['scope' => $scope, 'application' => $token]);
			$this->logAndJsonError(403, $this->errorFactory->Forbidden());
		}
	}

	public function checkThrottleLimit()
	{
		$uid = self::getCurrentUserID();

		// Check for throttling (maximum posts per day, week and month)
		$throttle_day = DI::config()->get('system', 'throttle_limit_day');
		if ($throttle_day > 0) {
			$datefrom = date(DateTimeFormat::MYSQL, time() - 24 * 60 * 60);

			$condition = ["`gravity` = ? AND `uid` = ? AND `wall` AND `received` > ?", Item::GRAVITY_PARENT, $uid, $datefrom];
			$posts_day = Post::countThread($condition);

			if ($posts_day > $throttle_day) {
				$this->logger->notice('Daily posting limit reached', ['uid' => $uid, 'posts' => $posts_day, 'limit' => $throttle_day]);
				$error             = $this->t('Too Many Requests');
				$error_description = $this->tt("Daily posting limit of %d post reached. The post was rejected.", "Daily posting limit of %d posts reached. The post was rejected.", $throttle_day);
				$errorobj          = new \Friendica\Delivery\Api\Object\Mastodon\Error($error, $error_description);
				$this->earlyJsonError(429, $errorobj->toArray());
			}
		}

		$throttle_week = DI::config()->get('system', 'throttle_limit_week');
		if ($throttle_week > 0) {
			$datefrom = date(DateTimeFormat::MYSQL, time() - 24 * 60 * 60 * 7);

			$condition  = ["`gravity` = ? AND `uid` = ? AND `wall` AND `received` > ?", Item::GRAVITY_PARENT, $uid, $datefrom];
			$posts_week = Post::countThread($condition);

			if ($posts_week > $throttle_week) {
				$this->logger->notice('Weekly posting limit reached', ['uid' => $uid, 'posts' => $posts_week, 'limit' => $throttle_week]);
				$error             = $this->t('Too Many Requests');
				$error_description = $this->tt("Weekly posting limit of %d post reached. The post was rejected.", "Weekly posting limit of %d posts reached. The post was rejected.", $throttle_week);
				$errorobj          = new \Friendica\Delivery\Api\Object\Mastodon\Error($error, $error_description);
				$this->earlyJsonError(429, $errorobj->toArray());
			}
		}

		$throttle_month = DI::config()->get('system', 'throttle_limit_month');
		if ($throttle_month > 0) {
			$datefrom = date(DateTimeFormat::MYSQL, time() - 24 * 60 * 60 * 30);

			$condition   = ["`gravity` = ? AND `uid` = ? AND `wall` AND `received` > ?", Item::GRAVITY_PARENT, $uid, $datefrom];
			$posts_month = Post::countThread($condition);

			if ($posts_month > $throttle_month) {
				$this->logger->notice('Monthly posting limit reached', ['uid' => $uid, 'posts' => $posts_month, 'limit' => $throttle_month]);
				$error             = $this->t('Too Many Requests');
				$error_description = $this->tt('Monthly posting limit of %d post reached. The post was rejected.', 'Monthly posting limit of %d posts reached. The post was rejected.', $throttle_month);
				$errorobj          = new \Friendica\Delivery\Api\Object\Mastodon\Error($error, $error_description);
				$this->earlyJsonError(429, $errorobj->toArray());
			}
		}
	}

	public static function getContactIDForSearchterm(?string $screen_name, ?string $profileurl, ?int $cid, int $uid)
	{
		if (!empty($cid)) {
			return $cid;
		}

		if (!empty($profileurl)) {
			return Contact::getIdForURL($profileurl);
		}

		if (empty($cid) && !empty($screen_name)) {
			if (str_contains($screen_name, '@')) {
				return Contact::getIdForURL($screen_name, 0, false);
			}

			$user = User::getByNickname($screen_name, ['uid']);
			if (!empty($user['uid'])) {
				return Contact::getPublicIdByUserId($user['uid']);
			}
		}

		if ($uid != 0) {
			return Contact::getPublicIdByUserId($uid);
		}

		return null;
	}

	/**
	 * @param int   $errorno
	 * @param Error $error
	 * @return never
	 * @throws InternalServerErrorException
	 */
	protected function logAndJsonError(int $errorno, Error $error): never
	{
		$this->logger->info('API Error', ['no' => $errorno, 'error' => $error->toArray(), 'method' => $this->args->getMethod(), 'command' => $this->args->getQueryString(), 'user-agent' => $this->server['HTTP_USER_AGENT'] ?? '']);
		$this->earlyJsonError($errorno, $error->toArray());
	}
}
