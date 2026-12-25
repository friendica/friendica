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
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\BaseModeration;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Domain\Post\Deletion;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

class Delete extends BaseModeration
{
	public function __construct(private readonly Deletion $deletion, Page $page, AppHelper $appHelper, SystemMessages $systemMessages, IHandleUserSessions $session, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($page, $appHelper, $systemMessages, $session, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		$this->checkModerationAccess();

		if (empty($request['page_deleteitem_submit'])) {
			return;
		}

		self::checkFormSecurityTokenRedirectOnError('/moderation/item/delete', 'moderation_deleteitem');

		$guid = trim($request['deleteitemguid']);
		// The GUID should not include a "/", so if there is one, we got an URL
		// and the last part of it is most likely the GUID.
		if (strpos($guid, '/')) {
			$guid = substr($guid, strrpos($guid, '/') + 1);
		}
		// Now that we have the GUID, drop those items, which will also delete the
		// associated threads.
		$this->deletion->markForDeletion(['guid' => $guid]);

		$this->systemMessages->addInfo($this->t('Item marked for deletion.'));
		$this->baseUrl->redirect('moderation/item/delete');
	}

	protected function content(array $request = []): string
	{
		parent::content();

		$t = Renderer::getMarkupTemplate('moderation/item/delete.tpl');

		return Renderer::replaceMacros($t, [
			'$title'  => $this->t('Moderation'),
			'$page'   => $this->t('Delete Item'),
			'$submit' => $this->t('Delete this Item'),
			'$intro1' => $this->t('On this page you can delete an item from your node. If the item is a top level posting, the entire thread will be deleted.'),
			'$intro2' => $this->t('You need to know the GUID of the item. You can find it e.g. by looking at the display URL. The last part of http://example.com/display/123456 is the GUID, here 123456.'),

			'$deleteitemguid'      => ['deleteitemguid', $this->t("GUID"), '', $this->t("The GUID of the item you want to delete."), $this->t('Required'), 'autofocus'],
			'$form_security_token' => self::getFormSecurityToken("moderation_deleteitem"),
		]);
	}
}
