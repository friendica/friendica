<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Api\Mastodon;

use Friendica\App\Router;
use Friendica\Core\EarlyExitException;
use Friendica\DI;
use Friendica\Moderation\Entity\Report;
use Friendica\Module\Api\Mastodon\Reports;
use Friendica\Test\ApiTestCase;
use GuzzleHttp\Psr7\ServerRequest;

final class ReportsTest extends ApiTestCase
{
	public function testReportWithRulesIsSaved(): void
	{
		$this->useHttpMethod(Router::POST);
		DI::config()->set('system', 'tosdisplay', true);
		DI::config()->set('system', 'tosrules', "First rule\nSecond rule");

		$request = (new ServerRequest('POST', 'https://friendica.local/api/v1/reports'))->withParsedBody([
			'account_id' => (string) self::OTHER_USER['id'],
			'category'   => 'violation',
			'rule_ids'   => ['1', '2'],
		]);

		try {
			$this->dice->create(Reports::class, [[], []])->handleRequest($request);
			self::fail('Expected EarlyExitException');
		} catch (EarlyExitException $e) {
			self::assertSame(200, $e->getResponse()->getStatusCode());
		}

		$report = DI::dba()->selectFirst('report', ['id', 'category-id'], ['cid' => self::OTHER_USER['id']]);
		self::assertIsArray($report);
		self::assertSame(Report::CATEGORY_VIOLATION, $report['category-id']);

		$rules = DI::dba()->selectToArray('report-rule', ['line-id', 'text'], ['rid' => $report['id']], ['order' => ['line-id']]);
		self::assertSame([
			['line-id' => 1, 'text' => 'First rule'],
			['line-id' => 2, 'text' => 'Second rule'],
		], $rules);
	}
}
