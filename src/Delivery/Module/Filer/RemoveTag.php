<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Filer;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Feature\Tag\Category;
use Friendica\Base\Network\HTTPException\ForbiddenException;

/**
 * Remove a tag from a file
 */
class RemoveTag extends BaseModule
{
	public function __construct(
		private readonly SystemMessages $systemMessages,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		private readonly IHandleUserSessions $userSession,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = []): never
	{
		if (!$this->userSession->getLocalUserId()) {
			throw new ForbiddenException();
		}

		self::checkFormSecurityTokenForbiddenOnError('action');

		$type = 0;
		$term = '';
		$code = $this->removeTag($request, $type, $term);

		if (empty($this->server['HTTP_X_REQUESTED_WITH'])) {
			if ($type === Category::FILE) {
				$this->baseUrl->redirect('filed?file=' . rawurlencode((string) $term));
			}

			$this->baseUrl->redirect('network');
		}

		$this->earlyHttpError($code);
	}

	/**
	 * @param array  $request The $_REQUEST array
	 * @param int    $type    Output parameter with the computed type
	 * @param string $term    Output parameter with the computed term
	 *
	 * @return int The relevant HTTP code
	 *
	 * @throws \Exception
	 */
	private function removeTag(array $request, int &$type, string &$term): int
	{
		$item_id = $this->parameters['id'] ?? 0;

		$term = trim($request['term'] ?? '');
		$cat  = trim($request['cat'] ?? '');

		if (!empty($cat)) {
			$type = Category::CATEGORY;
			$term = $cat;
		} else {
			$type = Category::FILE;
		}

		$this->logger->info('Filer - Remove Tag', [
			'term' => $term,
			'item' => $item_id,
			'type' => $type,
		]);

		if (!$item_id || !strlen($term)) {
			$this->systemMessages->addNotice($this->l10n->t('Item was not deleted'));
			return 401;
		}

		$item = Post::selectFirst(['uri-id'], ['id' => $item_id]);
		if (!DBA::isResult($item)) {
			return 404;
		}

		if (!Category::deleteFileByURIId($item['uri-id'], $this->userSession->getLocalUserId(), $type, $term)) {
			$this->systemMessages->addNotice($this->l10n->t('Item was not removed'));
			return 500;
		}

		return 200;
	}
}
