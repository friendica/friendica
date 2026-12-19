<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Profile;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\AppHelper;
use Friendica\BaseModule;
use Friendica\Content\Text\BBCode;
use Friendica\Core\L10n;
use Friendica\Core\Renderer;
use Friendica\Core\Theme;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Post;
use Friendica\Module\BaseProfile;
use Friendica\Module\Response;
use Friendica\Network\HTTPException;
use Friendica\Util\DateTimeFormat;
use Friendica\Model\Item;
use Friendica\Model\Tag;
use Friendica\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

class Schedule extends BaseProfile
{
	public function __construct(private readonly AppHelper $appHelper, EventDispatcherInterface $eventDispatcher, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters, $eventDispatcher);
	}

	protected function post(array $request = [])
	{
		if (!DI::userSession()->getLocalUserId()) {
			throw new HTTPException\ForbiddenException(DI::l10n()->t('Permission denied.'));
		}

		if (empty($_REQUEST['delete'])) {
			throw new HTTPException\BadRequestException();
		}

		if (!DBA::exists('delayed-post', ['id' => $_REQUEST['delete'], 'uid' => DI::userSession()->getLocalUserId()])) {
			throw new HTTPException\NotFoundException();
		}

		Post\Delayed::deleteById($_REQUEST['delete']);
	}

	protected function content(array $request = []): string
	{
		if (!DI::userSession()->getLocalUserId()) {
			throw new HTTPException\ForbiddenException(DI::l10n()->t('Permission denied.'));
		}

		$o = self::getTabsHTML('schedule', true, DI::userSession()->getLocalUserNickname(), false);

		$theme_info = Theme::getInfo($this->appHelper->getCurrentTheme());
		$can_edit   = in_array('compose_page', $theme_info['features']);

		$schedule = [];
		$delayed  = DBA::select('delayed-post', [], ['uid' => DI::userSession()->getLocalUserId()], ['order' => ['delayed']]);
		while ($row = DBA::fetch($delayed)) {
			$parameter = Post\Delayed::getParametersForid($row['id']);
			if (empty($parameter)) {
				continue;
			}
			$edit = $can_edit && Post\Delayed::isEditable($parameter) ? 'compose?delayed=' . $row['id'] : '';

			$parameter['item']['uri-id'] = $parameter['parameters']['wid'];
			// scheduling strips [url] BBcode from hashtags so we need to add them back:
			$parameter['item']['body'] = Item::setHashtags($parameter['item']['body']);
			// now we need to extract them into an array:
			$extracted_tags = Tag::getFromBody($parameter['item']['body']);
			// then we prep the body to get rendered HTML back:
			Item::prepareBody($parameter['item'], true);
			// Item:prepareBody creates the tag arrays but they will be empty...
			$tags = [
				'tags'              => [],
				'hashtags'          => [],
				'mentions'          => [],
				'implicit_mentions' => [],
			];
			// populate our $tags placeholder array:
			if (!empty($extracted_tags)) {
				foreach ($extracted_tags as $tag) {
					$html = '<bdi><a href="' . $tag[2] . '" target="_blank" rel="noopener noreferrer">' . $tag[1] . $tag[3] . '</a></bdi>';
					if ($tag[1] == "#") {
						$tags['hashtags'][] = $html;
					} elseif ($tag[1] == "@") {
						$tags['mentions'][] = $html;
					} elseif ($tag[1] == "1") {
						$tags['implicit_mentions'][] = $html;
					} else { // no idea what it isset
					}
					// tags is catch-all for all of them
					$tags['tags'][] = $html;
				}
			}
			// populate the ['item'] tag arrays...
			$parameter['item']['tags']              = $tags['tags'];
			$parameter['item']['hashtags']          = $tags['hashtags'];
			$parameter['item']['mentions']          = $tags['mentions'];
			$parameter['item']['implicit_mentions'] = $tags['implicit_mentions'];
			// fetch privacy
			if ($parameter['item']['private'] == 1) {
				$parameter['item']['lock'] = DI::l10n()->t('Private Message');
			}
			// we no return to our scheduled program...
			$schedule[] = [
				'id'           => $row['id'],
				'scheduled_at' => DateTimeFormat::local($row['delayed'], "D, d M Y H:i:s e"),
				'content'      => BBCode::toPlaintext($parameter['item']['body'], false),
				'item'         => $parameter['item'],
				'edit'         => $edit,
				'via'          => DI::l10n()->t('via'),
			];
		}
		DBA::close($delayed);

		$tpl = Renderer::getMarkupTemplate('profile/schedule.tpl');
		$o .= Renderer::replaceMacros($tpl, [
			'$form_security_token' => BaseModule::getFormSecurityToken("profile_schedule"),
			'$title'               => DI::l10n()->t('Scheduled Posts'),
			'$nickname'            => $this->parameters['nickname'] ?? '',
			'$scheduled_at'        => DI::l10n()->t('Scheduled'),
			'$content'             => DI::l10n()->t('Content'),
			'$delete'              => DI::l10n()->t('Remove post'),
			'$edit'                => DI::l10n()->t('Edit post'),
			'$schedule'            => $schedule,
		]);

		return $o;
	}
}
