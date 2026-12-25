<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Contact;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Widget;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Render\Renderer;
use Friendica\Feature\Search\Directory as Search;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\Database;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\User\Profile;
use Friendica\Delivery\Module\Contact as ModuleContact;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Base\Network\HTTPClient\Client\HttpClientRequest;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\Mode;
use Friendica\Delivery\Http\Page;

/**
 * It takes keywords from your profile and queries the directory server for
 * matching keywords from other profiles.
 */
class MatchInterests extends BaseModule
{
	public const FETCH_PER_PAGE = 100;

	/** @var IHandleUserSessions */
	protected $session;
	/** @var Database */
	protected $database;
	/** @var SystemMessages */
	protected $systemMessages;
	/** @var Page */
	protected $page;
	/** @var Mode */
	protected $mode;
	/** @var IManageConfigValues */
	protected $config;
	/** @var IManagePersonalConfigValues */
	protected $pConfig;
	/** @var ICanSendHttpRequests */
	protected $httpClient;

	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, IHandleUserSessions $session, Database $database, SystemMessages $systemMessages, Page $page, Mode $mode, IManageConfigValues $config, IManagePersonalConfigValues $pConfig, ICanSendHttpRequests $httpClient, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->session        = $session;
		$this->database       = $database;
		$this->systemMessages = $systemMessages;
		$this->page           = $page;
		$this->mode           = $mode;
		$this->config         = $config;
		$this->pConfig        = $pConfig;
		$this->httpClient     = $httpClient;
	}

	protected function content(array $request = []): string
	{
		if (!$this->session->getLocalUserId()) {
			$this->systemMessages->addNotice($this->t('Permission denied.'));
			$this->baseUrl->redirect('login&return_path=match');
		}

		$profile = Profile::getByUID($this->session->getLocalUserId());

		if (empty($profile)) {
			$this->logger->warning('Couldn\'t find Profile for user id in session.', ['uid' => $this->session->getLocalUserId()]);
			throw new InternalServerErrorException($this->t('Invalid request.'));
		}

		$this->page['aside'] .= Widget::findPeople();
		$this->page['aside'] .= Widget::follow();

		if (empty($profile['pub_keywords']) && empty($profile['prv_keywords'])) {
			$o = Renderer::replaceMacros(Renderer::getMarkupTemplate('contact/list.tpl'), [
				'$title'           => $this->t('Profile Match'),
				'$additional_text' => $this->t('No keywords to match. Please add keywords to your profile.'),
			]);
			return $o;
		}

		if ($this->mode->isMobile()) {
			$limit = $this->pConfig->get($this->session->getLocalUserId(), 'system', 'itemspage_mobile_network')
					 ?? $this->config->get('system', 'itemspage_network_mobile');
		} else {
			$limit = $this->pConfig->get($this->session->getLocalUserId(), 'system', 'itemspage_network')
					 ?? $this->config->get('system', 'itemspage_network');
		}

		$searchParameters = [
			's' => trim($profile['pub_keywords'] . ' ' . $profile['prv_keywords']),
			'n' => self::FETCH_PER_PAGE,
		];

		$entries = [];

		foreach ([Search::getGlobalDirectory(), $this->baseUrl] as $server) {
			if (empty($server)) {
				continue;
			}

			try {
				$result = $this->httpClient->post($server . '/search/user/tags', $searchParameters, [], 0, HttpClientRequest::CONTACTDISCOVER);
			} catch (\Throwable $th) {
				$this->logger->notice('Got exception', ['code' => $th->getCode(), 'message' => $th->getMessage()]);
				continue;
			}
			if (!$result->isSuccess()) {
				// try legacy endpoint
				try {
					$result = $this->httpClient->post($server . '/msearch', $searchParameters, [], 0, HttpClientRequest::CONTACTDISCOVER);
				} catch (\Throwable $th) {
					$this->logger->notice('Got exception', ['code' => $th->getCode(), 'message' => $th->getMessage()]);
					continue;
				}
				if (!$result->isSuccess()) {
					$this->logger->notice('Search-Endpoint not available for server.', ['server' => $server]);
					continue;
				}
			}

			$entries = $this->parseContacts(json_decode($result->getBodyString()), $entries, $limit);
		}

		$additional_text = '';
		if (empty($entries)) {
			$additional_text = $this->t('No matches');
		}

		$tpl = Renderer::getMarkupTemplate('contact/list.tpl');
		return Renderer::replaceMacros($tpl, [
			'$title'           => $this->t('Profile Match'),
			'$contacts'        => array_slice($entries, 0, $limit),
			'$additional_text' => $additional_text,
		]);
	}

	/**
	 * parses the JSON result and adds the new entries until the limit is reached
	 *
	 * @param       $jsonResult
	 * @param array $entries
	 * @param int   $limit
	 *
	 * @return array the new entries array
	 */
	protected function parseContacts($jsonResult, array $entries, int $limit): array
	{
		if (empty($jsonResult->results)) {
			return $entries;
		}

		foreach ($jsonResult->results as $profile) {
			if (!$profile) {
				continue;
			}

			// Already known contact
			$contact = Contact::getByURL($profile->url, null, ['rel'], $this->session->getLocalUserId());
			if (!empty($contact) && in_array($contact['rel'], [Contact::FRIEND, Contact::SHARING])) {
				continue;
			}

			$contact = Contact::getByURLForUser($profile->url, $this->session->getLocalUserId());
			if (!empty($contact)) {
				$entries[$contact['id']] = ModuleContact::getContactTemplateVars($contact);
			}

			if (count($entries) == $limit) {
				break;
			}
		}
		return $entries;
	}
}
