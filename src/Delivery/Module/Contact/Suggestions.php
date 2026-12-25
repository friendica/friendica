<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Contact;

use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Delivery\Content\Widget;
use Friendica\Base\Render\Renderer;
use Friendica\Delivery\Module\Contact as ModuleContact;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Delivery\Http\Page;
use Friendica\Domain\Contact\Relation;

class Suggestions extends \Friendica\Delivery\Module\BaseModule
{
	public function __construct(private Page $page, private readonly IHandleUserSessions $session, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function content(array $request = []): string
	{
		if (!$this->session->getLocalUserId()) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		$this->page['aside'] .= Widget::findPeople();
		$this->page['aside'] .= Widget::follow();

		$contacts = Relation::getCachedSuggestions($this->session->getLocalUserId());
		if (!$contacts) {
			return $this->t('No suggestions available. If this is a new site, please try again in 24 hours.');
		}

		$entries = [];
		foreach ($contacts as $contact) {
			$entries[] = ModuleContact::getContactTemplateVars($contact);
		}

		$tpl = Renderer::getMarkupTemplate('contact/list.tpl');

		return Renderer::replaceMacros($tpl, [
			'$title'    => $this->t('Friend Suggestions'),
			'$contacts' => $entries,
		]);
	}
}
