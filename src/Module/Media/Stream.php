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
use Friendica\Content\Post\Entity\PostMedia as PostMediaEntity;
use Friendica\Content\Post\Repository\PostMedia as PostMediaRepository;
use Friendica\Core\EarlyExitException;
use Friendica\Core\L10n;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Module\Response;
use Friendica\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Network\HTTPException\BadGatewayException;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\HTTPException\NotFoundException;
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
	public function __construct(
		private readonly IHandleUserSessions $userSession,
		private readonly PostMediaRepository $postMediaRepository,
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

		if (!in_array($media->type, [PostMediaEntity::TYPE_AUDIO, PostMediaEntity::TYPE_VIDEO], true)
			|| !Post::exists(['uri-id' => $media->uriId, 'uid' => $uid, 'private' => Item::PRIVATE])) {
			throw new NotFoundException();
		}

		// The transfer can take minutes, a locked session would block all other requests of the user
		session_write_close();

		$url    = (string) $media->url;
		$result = HTTPSignature::fetchRaw($url, $uid, [
			HttpClientOptions::ACCEPT_CONTENT => HttpClientAccept::DEFAULT,
			HttpClientOptions::STREAM         => true,
		]);

		if (!$result->isSuccess()) {
			$this->logger->info('Remote media could not be fetched', ['id' => $media->id, 'uid' => $uid, 'url' => $url, 'code' => $result->getReturnCode()]);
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

		throw new EarlyExitException(new PsrResponse(200, $headers, $result->getBodyStream()));
	}
}
