<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Settings\Server;

use Friendica\Delivery\Content\Pager;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\BaseSettings;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Domain\Server\Entity\UserGServer;
use Friendica\Domain\Server\Repository;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;

class Index extends BaseSettings
{
	public function __construct(
		private readonly SystemMessages $systemMessages,
		private readonly Repository\UserGServer $repository,
		IHandleUserSessions $session,
		Page $page,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($session, $page, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		self::checkFormSecurityTokenRedirectOnError($this->args->getQueryString(), 'settings-server');

		if (array_key_exists('delete', $request) && is_array($request['delete'])) {
			foreach ($request['delete'] as $gsid => $delete) {
				if ($delete) {
					unset($request['ignored'][$gsid]);

					try {
						$userGServer = $this->repository->selectOneByUserAndServer($this->session->getLocalUserId(), $gsid, false);
						$this->repository->delete($userGServer);
					} catch (NotFoundException) {
						// Nothing to delete
					}
				}
			}
		}

		foreach ($request['ignored'] ?? [] as $gsid => $ignored) {
			$userGServer = $this->repository->getOneByUserAndServer($this->session->getLocalUserId(), $gsid, false);
			if ($userGServer->ignored != $ignored) {
				$userGServer->toggleIgnored();
				$this->repository->save($userGServer);
			}
		}

		$this->systemMessages->addInfo($this->t('Settings saved'));

		$this->baseUrl->redirect($this->args->getQueryString());
	}

	protected function content(array $request = []): string
	{
		parent::content();

		$pager = new Pager($this->l10n, $this->args->getQueryString(), 30);

		$total = $this->repository->countByUser($this->session->getLocalUserId());

		$servers = $this->repository->selectByUserWithPagination($this->session->getLocalUserId(), $pager);

		$ignoredCheckboxes = array_map(fn (UserGServer $server): array => ['ignored[' . $server->gsid . ']', '', $server->ignored], $servers->getArrayCopy());

		$deleteCheckboxes = array_map(fn (UserGServer $server): array => ['delete[' . $server->gsid . ']'], $servers->getArrayCopy());

		$tpl = Renderer::getMarkupTemplate('settings/server/index.tpl');
		return Renderer::replaceMacros($tpl, [
			'$l10n' => [
				'title'         => $this->t('Remote server settings'),
				'desc1'         => $this->t('Here you can find all the remote servers you have taken individual moderation actions against. For a list of servers your node has blocked, please check out the <a href="friendica">Information</a> page.'),
				'desc2'         => $this->t('This includes ignored servers. You can ignore a server by clicking the "More" options button on a post, and selecting the option to "Ignore" the server the given post is from.'),
				'siteName'      => $this->t('Server Name'),
				'ignored'       => $this->t('Ignored'),
				'ignored_title' => $this->t("You won't see any content from this server including reshares in your Network page, the community pages and individual conversations."),
				'delete'        => $this->t('Delete'),
				'delete_title'  => $this->t('Delete all your settings for the remote server'),
				'submit'        => $this->t('Save changes'),
			],

			'$count'      => $total,
			'$no_servers' => $this->t('You have not taken individual moderation actions against any servers.'),

			'$servers' => $servers,

			'$form_security_token' => self::getFormSecurityToken('settings-server'),

			'$ignoredCheckboxes' => $ignoredCheckboxes,
			'$deleteCheckboxes'  => $deleteCheckboxes,

			'$paginate' => $pager->renderFull($total),
		]);
	}
}
