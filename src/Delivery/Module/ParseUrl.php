<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Event\ArrayFilterEvent;
use Friendica\Base\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Util;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Domain\Post\Entity\PostMedia;
use Friendica\Domain\Post\Media;

class ParseUrl extends BaseModule
{
	/** @var IHandleUserSessions */
	protected $userSession;

	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, IHandleUserSessions $userSession, private readonly EventDispatcherInterface $eventDispatcher, $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->userSession = $userSession;
	}

	protected function rawContent(array $request = [])
	{
		if (!$this->userSession->isAuthenticated()) {
			throw new \Friendica\Base\Network\HTTPException\ForbiddenException();
		}

		$format      = $request['format'] ?? '';
		$title       = '';
		$description = '';
		$ret         = ['success' => false, 'contentType' => ''];

		if (!empty($request['binurl']) && Util\Strings::isHex($request['binurl'])) {
			$url = trim(hex2bin($request['binurl']));
		} elseif (!empty($request['url'])) {
			$url = trim($request['url']);
			// fallback in case no url is valid
		} else {
			throw new BadRequestException('No url given');
		}

		if (!empty($request['title'])) {
			$title = strip_tags(trim($request['title']));
		}

		if (!empty($request['description'])) {
			$description = strip_tags(trim($request['description']));
		}

		// Add url scheme if it is missing
		$arrurl = parse_url($url);
		if (empty($arrurl['scheme'])) {
			if (!empty($arrurl['host'])) {
				$url = 'http:' . $url;
			} else {
				$url = 'http://' . $url;
			}
		}

		$hook_data = [
			'url'    => $url,
			'format' => $format,
			'text'   => null,
		];

		$hook_data = $this->eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::PARSE_LINK, $hook_data),
		)->getArray();

		if ($hook_data['text']) {
			if ($format == 'json') {
				$this->earlyJsonExit($hook_data['text']);
			} else {
				$this->earlyHttpExit($hook_data['text']);
			}
		}

		if ($format == 'json') {
			$siteinfo = ['url' => $url];
			$embed    = false;

			$contentType = Util\ParseUrl::getContentType($url, HttpClientAccept::DEFAULT, 5);
			$mediatype   = Media::getType(implode('/', $contentType));

			if ($mediatype === PostMedia::TYPE_HTML) {
				$siteinfo = Util\ParseUrl::getSiteinfoCached($url, implode('/', $contentType));
				$title    = $siteinfo['title'] ?? $title;
				$embed    = isset($siteinfo['embed']);
				unset($siteinfo['keywords']);
			}

			$ret['data']    = $siteinfo;
			$ret['success'] = true;

			if ($mediatype === PostMedia::TYPE_AUDIO) {
				$ret['contentType'] = 'audio';
			} elseif (in_array($mediatype, [PostMedia::TYPE_VIDEO, PostMedia::TYPE_HLS])) {
				$ret['contentType'] = 'video';
			} elseif ($mediatype === PostMedia::TYPE_IMAGE) {
				$ret['contentType'] = 'image';
			} elseif ($mediatype === PostMedia::TYPE_HTML && $embed) {
				$ret['contentType'] = 'embed';
			} elseif ($mediatype === PostMedia::TYPE_HTML) {
				$ret['contentType'] = 'attachment';
			} else {
				$ret['contentType'] = 'url';
			}

			$this->earlyJsonExit($ret);
		} else {
			$this->earlyHttpExit(BBCode::embedURL($url, empty($request['noAttachment']), $title, $description, $request['tags'] ?? ''));
		}
	}
}
