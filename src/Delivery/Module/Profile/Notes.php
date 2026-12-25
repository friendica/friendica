<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Profile;

use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Delivery\Content\Conversation\StatusEditor;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Pager;
use Friendica\Domain\PermissionSet\ACL;
use Friendica\Base\L10n\L10n;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\Mode;
use Friendica\Base\App\AppHelper;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Domain\User\Session\UserSession;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Domain\User\Profile as ProfileModel;
use Friendica\Base\Database\DBA;
use Friendica\Delivery\Module\BaseProfile;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Profile page for managing personal personal notes.
 *
 * Provides the UI to create, view and paginate personal notes associated
 * with the currently authenticated local user.
 *
 * @package Friendica\Delivery\Module\Profile
 */
class Notes extends BaseProfile
{
	/**
	 * Notes constructor.
	 *
	 * @param AppHelper $appHelper
	 * @param UserSession $userSession
	 * @param L10n $l10n
	 * @param BaseURL $baseUrl
	 * @param Arguments $args
	 * @param LoggerInterface $logger
	 * @param Profiler $profiler
	 * @param \Friendica\Delivery\Module\Response $response
	 * @param array $server
	 * @param array $parameters
	 * @param Mode $mode
	 * @param IManagePersonalConfigValues $pConfig
	 * @param IManageConfigValues $config
	 */
	public function __construct(protected AppHelper $appHelper, protected UserSession $userSession, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, \Friendica\Delivery\Module\Response $response, array $server, array $parameters, protected Mode $mode, protected IManagePersonalConfigValues $pConfig, protected IManageConfigValues $config, protected ConversationRenderer $conversationRenderer, protected StatusEditor $statusEditor)
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	/**
	 * Render the notes page content.
	 *
	 * @param array $request Optional request parameters
	 * @return string Rendered HTML for the notes page
	 * @throws ForbiddenException If no local user is logged in
	 */
	protected function content(array $request = []): string
	{
		if (!$this->userSession->getLocalUserId()) {
			throw new ForbiddenException();
		}

		if (!ProfileModel::load($this->appHelper, $this->userSession->getLocalUserNickname())) {
			throw new NotFoundException($this->t('Profile not found.'));
		}

		Nav::setSelected('home');

		$contactId = $this->appHelper->getContactId();

		$o = parent::getTabsHTML('notes', true, $this->userSession->getLocalUserNickname(), false);

		$o .= '<h2>' . $this->l10n->t('Personal notes') . '</h2>';

		$x = [
			'lockstate' => 'lock',
			'acl'       => ACL::getSelfOnlyHTML($this->userSession->getLocalUserId(), $this->l10n->t('Personal notes are visible only by yourself.')),
			'button'    => $this->l10n->t('Save'),
			'acl_data'  => '',
		];

		$o .= $this->statusEditor->renderEditor($x, $contactId);

		$condition = [
			'uid'        => $this->userSession->getLocalUserId(),
			'post-type'  => Item::PT_PERSONAL_NOTE,
			'gravity'    => Item::GRAVITY_PARENT,
			'contact-id' => $contactId,
		];

		if ($this->mode->isMobile()) {
			$itemsPerPage = $this->pConfig->get(
				$this->userSession->getLocalUserId(),
				'system',
				'itemspage_mobile_network',
				$this->config->get('system', 'itemspage_network_mobile'),
			);
		} else {
			$itemsPerPage = $this->pConfig->get(
				$this->userSession->getLocalUserId(),
				'system',
				'itemspage_network',
				$this->config->get('system', 'itemspage_network'),
			);
		}

		$pager = new Pager($this->l10n, $this->args->getQueryString(), $itemsPerPage);

		$params = [
			'order' => ['created' => true],
			'limit' => [$pager->getStart(), $pager->getItemsPerPage()],
		];
		$r = Post::selectThreadForUser($this->userSession->getLocalUserId(), ['uri-id'], $condition, $params);

		$count = 0;
		if (DBA::isResult($r)) {
			$notes = Post::toArray($r);
			$count = count($notes);
			$o .= $this->conversationRenderer->renderThreaded($notes, ConversationRenderer::MODE_NOTES, false, ConversationRenderer::ORDER_COMMENTED, $this->userSession->getLocalUserId(), $request);
		}

		$o .= $pager->renderMinimal($count);
		return $o;
	}
}
