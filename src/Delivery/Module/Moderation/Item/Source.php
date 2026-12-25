<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Moderation\Item;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Base\App\AppHelper;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\BaseModeration;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Domain\Post\Activity;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Tag;

class Source extends BaseModeration
{
	public function __construct(private readonly IManageConfigValues $config, Page $page, AppHelper $appHelper, SystemMessages $systemMessages, IHandleUserSessions $session, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($page, $appHelper, $systemMessages, $session, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		// @todo check if POST is really used here
		$this->content($request);
	}

	protected function content(array $request = []): string
	{
		parent::content();

		$guid = basename($request['guid'] ?? $this->parameters['guid'] ?? '');

		$item_uri = '';
		$item_id  = '';
		$terms    = [];
		$source   = '';
		if (!empty($guid)) {
			$item = Post::selectFirst(['id', 'uri-id', 'guid', 'uri'], ['guid' => $guid]);

			if ($item) {
				$item_id  = $item['id'];
				$item_uri = $item['uri'];
				$terms    = Tag::getByURIId($item['uri-id'], [Tag::HASHTAG, Tag::MENTION, Tag::IMPLICIT_MENTION]);

				$activity = Activity::getByURIId($item['uri-id']);
				if (!empty($activity)) {
					$source = $activity['activity'];
				}
			}
		}

		$tpl = Renderer::getMarkupTemplate('moderation/item/source.tpl');
		return Renderer::replaceMacros($tpl, [
			'$l10n' => [
				'title'       => $this->t('Moderation'),
				'page'        => $this->t('Item Source'),
				'itemidlbl'   => $this->t('Item Id'),
				'itemurilbl'  => $this->t('Item URI'),
				'submit'      => $this->t('Submit'),
				'termslbl'    => $this->t('Terms'),
				'taglbl'      => $this->t('Tag'),
				'typelbl'     => $this->t('Type'),
				'termlbl'     => $this->t('Term'),
				'urllbl'      => $this->t('URL'),
				'mentionlbl'  => $this->t('Mention'),
				'implicitlbl' => $this->t('Implicit Mention'),
				'error'       => $this->tt('Error', 'Errors', 1),
				'notfound'    => $this->t('Item not found'),
				'nosource'    => $this->t('No source recorded'),
				'noconfig'    => !$this->config->get('debug', 'store_source') ? $this->t('Please make sure the <code>debug.store_source</code> config key is set in <code>config/local.config.php</code> for future items to have sources.') : '',
			],
			'$guid_field' => ['guid', '', $guid, '', '', 'autofocus', '', $this->t('Item Guid')],
			'$guid'       => $guid,
			'$item_uri'   => $item_uri,
			'$item_id'    => $item_id,
			'$terms'      => $terms,
			'$source'     => $source,
		]);
	}
}
