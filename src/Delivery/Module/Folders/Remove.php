<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module\Folders;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Feature\Tag\Repository\PostCategory;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Removes a whole folder, with every post filed under it
 */
class Remove extends BaseModule
{
	public function __construct(
		private readonly IHandleUserSessions $session,
		private readonly PostCategory $postCategory,
		private readonly SystemMessages $systemMessages,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters,
		EventDispatcherInterface $eventDispatcher,
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters, $eventDispatcher);
	}

	protected function rawContent(array $request = [])
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		self::checkFormSecurityTokenRedirectOnError('folders', 'folder_remove', 't');

		$file = trim($request['file'] ?? '');

		$this->logger->info('Remove folder', ['uid' => $uid, 'file' => $file]);

		if ($file === '' || !$this->postCategory->deleteFolder($uid, $file)) {
			$this->systemMessages->addNotice($this->t('Folder was not removed'));
		}

		$this->baseUrl->redirect('folders');
	}
}
