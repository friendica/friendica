<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Post\Tag;

use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Tag;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;

class Remove extends \Friendica\Delivery\Module\BaseModule
{
	public function __construct(
		private readonly IHandleUserSessions $session,
		private readonly ICanCache $cache,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		if (!$this->session->getLocalUserId()) {
			$this->baseUrl->redirect($request['return'] ?? '');
		}


		if (isset($request['cancel'])) {
			$this->baseUrl->redirect($request['return'] ?? '');
		}

		self::checkFormSecurityTokenRedirectOnError($request['return'] ?? '', 'action');

		if (isset($this->parameters['tag_name'])) {
			$this->removeTagsFromItem($this->parameters['item_id'], [trim(hex2bin($this->parameters['tag_name']))]);
			$this->baseUrl->redirect($request['return'] ?? '');
		}

		$requestTags = array_key_exists('tag', $request) ? (array) $request['tag'] : [];
		$tags        = [];
		foreach ($requestTags as $tag => $checked) {
			if ($checked) {
				$tags[] = hex2bin(trim((string) $tag));
			}
		}

		$this->removeTagsFromItem($this->parameters['item_id'], $tags);
		$this->baseUrl->redirect($request['return'] ?? '');
	}

	protected function content(array $request = []): string
	{
		$returnUrl = $request['return'] ?? '';

		if (!$this->session->getLocalUserId()) {
			$this->baseUrl->redirect($returnUrl);
		}

		$item_id = intval($this->parameters['item_id']);
		if (!$item_id) {
			$this->baseUrl->redirect($returnUrl);
		}

		$item = Post::selectOriginFirst(['uri-id'], [
			'id'        => $item_id,
			'uid'       => $this->session->getLocalUserId(),
			'author-id' => $this->session->getPublicContactId(),
		]);
		if (!$item) {
			$this->baseUrl->redirect($returnUrl);
		}

		$tag_text = Tag::getCSVByURIId($item['uri-id']);

		if ($tag_text === '') {
			$this->baseUrl->redirect($returnUrl);
		}

		$tags = explode(',', $tag_text);

		$tag_checkboxes = array_map(fn ($tag_text): array => ['tag[' . bin2hex($tag_text) . ']', BBCode::toPlaintext($tag_text)], $tags);

		$tpl = Renderer::getMarkupTemplate('post/tag/remove.tpl');
		return Renderer::replaceMacros($tpl, [
			'$l10n' => [
				'header' => $this->t('Remove Item Tag'),
				'desc'   => $this->t('Select a tag to remove: '),
				'remove' => $this->t('Remove'),
				'cancel' => $this->t('Cancel'),
			],

			'$form_security_token' => self::getFormSecurityToken('action'),
			'$item_id'             => $item_id,
			'$return'              => urlencode($returnUrl),
			'$tag_checkboxes'      => $tag_checkboxes,
		]);
	}

	/**
	 * @param int   $item_id
	 * @param array $tags
	 * @throws \Exception
	 */
	private function removeTagsFromItem(int $item_id, array $tags)
	{
		if (empty($item_id) || empty($tags)) {
			return;
		}

		$item = Post::selectOriginFirst(['uri-id', 'wall'], [
			'id'        => $item_id,
			'uid'       => $this->session->getLocalUserId(),
			'author-id' => $this->session->getPublicContactId(),
		]);
		if (empty($item)) {
			return;
		}

		foreach ($tags as $tag) {
			if (preg_match('~([#@!])\[url=([^\[\]]*)]([^\[\]]*)\[/url]~im', (string) $tag, $results)) {
				Tag::removeByHash($item['uri-id'], $results[1], $results[3], $results[2]);
			}
		}

		if ($item['wall']) {
			$this->cache->delete(Tag::TAG_CLOUD_CACHE_KEY . $this->session->getLocalUserId());
		}
	}
}
