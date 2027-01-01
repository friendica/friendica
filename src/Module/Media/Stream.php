<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Media;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\BaseModule;
use Friendica\Content\Post\Repository\PostMedia as PostMediaRepository;
use Friendica\Core\Cache\Enum\Duration;
use Friendica\Core\EarlyExitException;
use Friendica\Core\L10n;
use Friendica\Core\Lock\Capability\ICanLock;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Module\Response;
use Friendica\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Network\HTTPException\BadGatewayException;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Network\HTTPException\TooManyRequestsException;
use Friendica\Util\HTTPSignature;
use Friendica\Util\Profiler;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Streams an audio or video file of a restricted remote post to a recipient of the post.
 *
 * The remote server only delivers the file to requests that are signed by a recipient, which a browser can't do.
 */
final class Stream extends BaseModule
{
	/** A slow remote server keeps a PHP process busy for the whole transfer, the other requests need processes as well */
	private const MAX_TRANSFERS_PER_USER = 3;

	/** Jumping in a video aborts the running transfer, which needs a moment to end */
	private const MAX_WAIT_SECONDS           = 5;
	private const WAIT_INTERVAL_MICROSECONDS = 200000;

	private const STATUS_PARTIAL_CONTENT       = 206;
	private const STATUS_RANGE_NOT_SATISFIABLE = 416;

	public function __construct(
		private readonly IHandleUserSessions $userSession,
		private readonly PostMediaRepository $postMediaRepository,
		private readonly ICanLock $lock,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		EventDispatcherInterface $eventDispatcher,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters, $eventDispatcher);
	}

	protected function rawContent(array $request = []): void
	{
		$uid = (int) $this->userSession->getLocalUserId();
		if ($uid === 0) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		$media = $this->postMediaRepository->selectById((int) ($this->parameters['id'] ?? 0));

		// Same rule as for the player, otherwise the signature of the viewer could be sent to any other server
		$item = Post::selectFirst(['private', 'author-network', 'author-link'], ['uri-id' => $media->uriId, 'uid' => $uid]);
		if (!$item || !$this->postMediaRepository->isStreamed($media, Item::getMediaAuthorUrl($item, $uid))) {
			throw new NotFoundException();
		}

		// The transfer can take minutes, a locked session would block all other requests of the user
		session_write_close();

		$this->reserveTransfer($uid);

		$url    = (string) $media->url;
		$result = HTTPSignature::fetchRaw($url, $uid, [
			HttpClientOptions::ACCEPT_CONTENT => HttpClientAccept::DEFAULT,
			HttpClientOptions::STREAM         => true,
			HttpClientOptions::HEADERS        => $this->getRangeHeader(),
		]);

		$code         = (int) $result->getReturnCode();
		$contentRange = $result->getHeader('Content-Range')[0] ?? '';

		if ($code === self::STATUS_RANGE_NOT_SATISFIABLE) {
			throw new EarlyExitException(new PsrResponse(self::STATUS_RANGE_NOT_SATISFIABLE, $contentRange === '' ? [] : ['Content-Range' => $contentRange]));
		}

		if (!$result->isSuccess()) {
			$this->logger->info('Remote media could not be fetched', ['id' => $media->id, 'uid' => $uid, 'url' => $url, 'code' => $code]);
			throw new BadGatewayException();
		}

		// Any other type, e.g. HTML, would be executed with the origin of this server
		$contentType = $result->getContentType();
		if (!preg_match('#^(audio|video)/#i', $contentType)) {
			$this->logger->notice('Remote media is neither audio nor video', ['id' => $media->id, 'url' => $url, 'type' => $contentType]);
			throw new BadGatewayException();
		}

		$headers = [
			'Content-Type'           => $contentType,
			'X-Content-Type-Options' => 'nosniff',
		];

		$length = $result->getHeader('Content-Length')[0] ?? '';
		if ($length !== '') {
			$headers['Content-Length'] = $length;
		}

		// Servers without support for ranges answer with the whole file
		$status = 200;
		if ($code === self::STATUS_PARTIAL_CONTENT) {
			$status                   = self::STATUS_PARTIAL_CONTENT;
			$headers['Content-Range'] = $contentRange;
		}

		throw new EarlyExitException(new PsrResponse($status, $headers, $result->getBodyStream()));
	}

	/**
	 * Browsers request a part of the file to jump to a position that is not loaded yet.
	 *
	 * Several ranges at once are ignored, because their response is neither audio nor video.
	 *
	 * @return array{Range?: string}
	 */
	private function getRangeHeader(): array
	{
		$range = (string) ($this->server['HTTP_RANGE'] ?? '');

		return preg_match('/^bytes=(\d+-\d*|-\d+)$/D', $range) ? ['Range' => $range] : [];
	}

	/**
	 * @throws TooManyRequestsException When the maximum number of transfers of the user is still running after the wait
	 */
	private function reserveTransfer(int $uid): void
	{
		$attempts = intdiv(self::MAX_WAIT_SECONDS * 1000000, self::WAIT_INTERVAL_MICROSECONDS);

		// The timeout of the lock is no option, the semaphore driver would wait without a limit
		while (!$this->acquireSlot($uid)) {
			if (--$attempts < 0) {
				$this->logger->info('Too many running transfers', ['uid' => $uid]);
				throw new TooManyRequestsException();
			}

			usleep(self::WAIT_INTERVAL_MICROSECONDS);
		}
	}

	private function acquireSlot(int $uid): bool
	{
		for ($slot = 1; $slot <= self::MAX_TRANSFERS_PER_USER; $slot++) {
			$key = 'media-stream-' . $uid . '-' . $slot;

			if ($this->lock->acquire($key, 0, Duration::HOUR)) {
				// PHP ends the script when the browser closes the connection, only shutdown functions still run then
				register_shutdown_function(fn (): bool => $this->lock->release($key));
				return true;
			}
		}

		return false;
	}
}
