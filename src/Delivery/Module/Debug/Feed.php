<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Debug;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Domain\Contact as Model;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Base\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Base\Network\HTTPClient\Client\HttpClientRequest;
use Friendica\Delivery\Protocol;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;

/**
 * Tests a given feed of a contact
 */
class Feed extends BaseModule
{
	/** @var ICanSendHttpRequests */
	protected $httpClient;

	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, ICanSendHttpRequests $httpClient, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->httpClient = $httpClient;

		if (!DI::userSession()->getLocalUserId()) {
			DI::sysmsg()->addNotice($this->t('You must be logged in to use this module'));
			$baseUrl->redirect();
		}
	}

	protected function content(array $request = []): string
	{
		$result = [];
		if (!empty($_REQUEST['url'])) {
			$url = $_REQUEST['url'];

			$contact = Model\Contact::getByURLForUser($url, DI::userSession()->getLocalUserId(), null);

			$xml = $this->httpClient->fetch($contact['poll'], HttpClientAccept::FEED_XML, 0, '', HttpClientRequest::FEEDFETCHER);

			$import_result = Protocol\Feed::import($xml);

			$result = [
				'input'  => $xml,
				'output' => var_export($import_result, true),
			];
		}

		$tpl = Renderer::getMarkupTemplate('feedtest.tpl');
		return Renderer::replaceMacros($tpl, [
			'$url'    => ['url', $this->t('Source URL'), $_REQUEST['url'] ?? '', ''],
			'$result' => $result,
		]);
	}
}
