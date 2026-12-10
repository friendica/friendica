<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Search;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Feature\Search\Directory as Search;
use Friendica\Base\Database\Database;
use Friendica\DI;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\Strings;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;

class Saved extends BaseModule
{
	/** @var Database */
	protected $dba;

	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, Database $dba, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->dba = $dba;
	}

	protected function post(array $request = [])
	{
		$action = $this->args->get(2, 'none');
		$search = trim(rawurldecode($request['term'] ?? ''));

		if (!empty($request['return_url']) && Strings::isHex($request['return_url'])) {
			$return_url = hex2bin((string) $request['return_url']);
		} else {
			$return_url = Search::getSearchPath($search);
		}

		self::checkFormSecurityTokenRedirectOnError($return_url, 'action');

		if (DI::userSession()->getLocalUserId() && $search) {
			switch ($action) {
				case 'add':
					$fields = ['uid' => DI::userSession()->getLocalUserId(), 'term' => $search];
					if (!$this->dba->exists('search', $fields)) {
						if (!$this->dba->insert('search', $fields)) {
							DI::sysmsg()->addNotice($this->t('Search term was not saved.'));
						}
					} else {
						DI::sysmsg()->addNotice($this->t('Search term already saved.'));
					}
					break;

				case 'remove':
					if (!$this->dba->delete('search', ['uid' => DI::userSession()->getLocalUserId(), 'term' => $search])) {
						DI::sysmsg()->addNotice($this->t('Search term was not removed.'));
					}
					break;
			}
		}

		$this->baseUrl->redirect($return_url);
	}
}
