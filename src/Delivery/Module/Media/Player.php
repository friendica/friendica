<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module\Media;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Domain\Post\Entity\PostMedia;
use Friendica\Domain\Post\Repository\PostMedia as PostMediaRepository;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;

/**
 * Renders the player for an audio or video attachment.
 *
 * Only used in Ajax calls
 */
class Player extends BaseModule
{
	public function __construct(private readonly PostMediaRepository $postMediaRepository, private readonly IHandleUserSessions $session, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = [])
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			$this->earlyHttpError(403);
		}

		try {
			$media = $this->postMediaRepository->selectById((int) $this->parameters['id']);
		} catch (NotFoundException) {
			$this->earlyHttpError(404);
		}

		$visible = Post::exists(["`uri-id` = ? AND NOT `deleted` AND (`uid` = ? OR (`uid` = ? AND `private` != ?))", $media->uriId, $uid, 0, Item::PRIVATE]);
		if (!$visible) {
			$this->earlyHttpError(404);
		}

		// Links to pages with an external player (e.g. YouTube) are played in the embedded player of the page
		if (($media->type === PostMedia::TYPE_HTML) && $media->isEmbeddable() && $this->postMediaRepository->mayEmbedMedia($uid, $media)) {
			$player = $media->hasPlayerUrl() && $media->hasPlayerHeight();
			$width  = $player ? $media->playerWidth : $media->embedWidth;
			$height = $player ? $media->playerHeight : $media->embedHeight;

			$this->earlyHttpExit(Renderer::replaceMacros(Renderer::getMarkupTemplate('content/player.tpl'), [
				'$type'   => 'video',
				'$ratio'  => $width && $height ? $width . '/' . $height : '16/9',
				'$player' => $this->postMediaRepository->getEmbedPlayer($media),
			]));
		}

		if (!$media->isPlayable()) {
			$this->earlyHttpError(404);
		}

		$is_audio = $media->type === PostMedia::TYPE_AUDIO || ($media->width === 0 && $media->height === 0);

		$this->earlyHttpExit(Renderer::replaceMacros(Renderer::getMarkupTemplate('content/player.tpl'), [
			'$type'   => $is_audio ? 'audio' : 'video',
			'$ratio'  => $media->width && $media->height ? $media->width . '/' . $media->height : '16/9',
			'$player' => $this->postMediaRepository->getPlayer($media, $uid),
		]));
	}
}
