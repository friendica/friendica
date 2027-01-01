<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Moderation\Report;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\App\Router;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Moderation\Entity\Report;
use Friendica\Module\Moderation\Report\Create;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;

final class CreateTest extends FixtureTestCase
{
	private const UID           = 1042; // Local user from api.fixture.php
	private const CONTACT_ID    = 3043; // othercontact (public), its server is unknown
	private const OWN_POST      = 20003; // Post by the reported contact
	private const FOREIGN_POST  = 20006; // Post by friendcontact
	private const EMPTY_URI_IDS = '<input type="hidden" name="uri-ids" value="">';
	private const POSTS_PICKED  = '<input type="hidden" name="posts_picked" value="1">';

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
	}

	protected function tearDown(): void
	{
		DI::session()->clear();

		parent::tearDown();
	}

	public function testCategoryPageHasNoPreselection(): void
	{
		$page = $this->show(['cid' => self::CONTACT_ID]);

		self::assertStringContainsString('name="category"', $page);
		self::assertStringNotContainsString('checked', $page);
	}

	public function testPostPickerListsThePostsOfTheContact(): void
	{
		$page = $this->show(['cid' => self::CONTACT_ID, 'category' => Report::CATEGORY_OTHER]);

		self::assertStringContainsString('name="uri-ids[]" value="' . self::OWN_POST . '"', $page);
		self::assertStringNotContainsString('name="uri-ids[]" value="' . self::FOREIGN_POST . '"', $page);
	}

	public function testPickedPostsReachTheSummary(): void
	{
		$query = $this->submit(['cid' => self::CONTACT_ID, 'category' => Report::CATEGORY_OTHER, 'posts_picked' => '1', 'uri-ids' => [self::OWN_POST]]);

		self::assertSame([(string) self::OWN_POST], $query['uri-ids']);
		self::assertStringContainsString('name="uri-ids" value="' . self::OWN_POST . '"', $this->summary($query));
	}

	public function testPostsAreOptional(): void
	{
		$request = ['cid' => self::CONTACT_ID, 'category' => Report::CATEGORY_OTHER];
		self::assertStringContainsString(self::POSTS_PICKED, $this->show($request));

		$query = $this->submit($request + ['posts_picked' => '1']);

		self::assertStringContainsString(self::EMPTY_URI_IDS, $this->summary($query));
	}

	public function testPickedRulesReachTheSummary(): void
	{
		DI::config()->set('system', 'tosdisplay', true);
		DI::config()->set('system', 'tosrules', "First rule\nSecond rule");

		$request = ['cid' => self::CONTACT_ID, 'category' => Report::CATEGORY_VIOLATION];
		self::assertStringContainsString('Second rule', $this->show($request));

		$query = $this->submit($request + ['rules_picked' => '1', 'rule-ids' => ['2']]);

		self::assertSame(['2'], $query['rule-ids']);
		self::assertStringContainsString('name="rule-ids" value="2"', $this->summary($query + ['uri-ids' => '']));
	}

	public function testRulesAreOptional(): void
	{
		DI::config()->set('system', 'tosdisplay', true);
		DI::config()->set('system', 'tosrules', "First rule\nSecond rule");

		$request = ['cid' => self::CONTACT_ID, 'category' => Report::CATEGORY_VIOLATION];
		self::assertStringContainsString('<input type="hidden" name="rules_picked" value="1">', $this->show($request));

		$query = $this->submit($request + ['rules_picked' => '1']);
		self::assertStringContainsString(self::POSTS_PICKED, $this->show($query));

		$summary = $this->summary($query + ['uri-ids' => '']);
		self::assertStringContainsString('<input type="hidden" name="rule-ids" value="">', $summary);
	}

	public function testRulesPageIsSkippedOnNodesWithoutRules(): void
	{
		DI::config()->set('system', 'tosdisplay', false);

		$request = ['cid' => self::CONTACT_ID, 'category' => Report::CATEGORY_VIOLATION];

		self::assertStringContainsString(self::POSTS_PICKED, $this->show($request));
		self::assertStringContainsString('<input type="hidden" name="rule-ids" value="">', $this->summary($request + ['uri-ids' => '']));
	}

	public function testReportOfViolationWithoutRulesIsSaved(): void
	{
		$this->report(['category' => Report::CATEGORY_VIOLATION, 'rule-ids' => '']);

		$report = DI::dba()->selectFirst('report', ['id', 'category-id'], ['cid' => self::CONTACT_ID]);
		self::assertIsArray($report);
		self::assertSame(Report::CATEGORY_VIOLATION, $report['category-id']);
		self::assertFalse(DI::dba()->exists('report-rule', ['rid' => $report['id']]));
	}

	public function testReportOfContactWithUnknownServerIsSaved(): void
	{
		$this->submit([
			'cid'           => self::CONTACT_ID,
			'category'      => Report::CATEGORY_SPAM,
			'uri-ids'       => (string) self::OWN_POST,
			'report_create' => '',
		]);

		$report = DI::dba()->selectFirst('report', ['id', 'uid', 'gsid', 'category-id'], ['cid' => self::CONTACT_ID]);
		self::assertIsArray($report);
		self::assertSame(self::UID, $report['uid']);
		self::assertNull($report['gsid']);
		self::assertSame(Report::CATEGORY_SPAM, $report['category-id']);
		self::assertTrue(DI::dba()->exists('report-post', ['rid' => $report['id'], 'uri-id' => self::OWN_POST]));
	}

	public function testUserReturnsToTheNetworkPageAfterTheReport(): void
	{
		self::assertSame('network', $this->report());
	}

	public function testUserReturnsToTheNetworkPageInsteadOfAForeignPage(): void
	{
		self::assertSame('network', $this->report(['return' => 'https://foreign.example/page']));
	}

	public function testUserReturnsToTheGivenPageAfterTheReport(): void
	{
		self::assertSame('display/1?page=2', $this->report(['return' => 'display/1?page=2']));
	}

	public function testModeratorReturnsToTheListOfReports(): void
	{
		DI::config()->set('system', 'moderator_users', (string) self::UID);

		self::assertSame('moderation/reports', $this->report());
	}

	public function testModeratorWithAManagedAccountReturnsToTheNetworkPage(): void
	{
		DI::config()->set('system', 'moderator_users', (string) self::UID);
		DI::session()->set('submanage', self::UID);

		self::assertSame('network', $this->report());
	}

	private function summary(array $query): string
	{
		$page = $this->show($query);
		self::assertStringContainsString('name="report_create"', $page);

		return $page;
	}

	private function show(array $query): string
	{
		$response = $this->module(Router::GET)->handleRequest((new ServerRequest('GET', 'https://friendica.local/moderation/report/create'))->withQueryParams($query));

		return (string) $response->getBody();
	}

	/**
	 * @return string The page the user returns to after the report
	 */
	private function report(array $body = []): string
	{
		return $this->getRedirect($body + [
			'cid'           => self::CONTACT_ID,
			'category'      => Report::CATEGORY_SPAM,
			'uri-ids'       => '',
			'report_create' => '',
		]);
	}

	/**
	 * @return array<string, mixed> The query parameters of the page the form redirected to
	 */
	private function submit(array $body): array
	{
		parse_str((string) parse_url($this->getRedirect($body), PHP_URL_QUERY), $query);

		return $query;
	}

	private function getRedirect(array $body): string
	{
		try {
			$this->module(Router::POST)->handleRequest((new ServerRequest('POST', 'https://friendica.local/moderation/report/create'))->withParsedBody($body));
		} catch (FoundException $redirect) {
			return $redirect->getMessage();
		}

		self::fail('The form did not redirect');
	}

	/**
	 * Creates the module with a base URL whose redirect() throws a FoundException with the target as message
	 */
	private function module(string $method): Create
	{
		$baseUrl = $this->createStub(BaseURL::class);
		$baseUrl->method('redirect')->willReturnCallback(function (string $to): never {
			throw new FoundException($to);
		});

		$args = $this->createStub(Arguments::class);
		$args->method('getMethod')->willReturn($method);
		$args->method('getCommand')->willReturn('moderation/report/create');
		$args->method('getQueryString')->willReturn('moderation/report/create');
		$args->method('getModuleName')->willReturn('moderation');

		// Without the rule, the second call would return the module of the first request.
		return $this->dice->addRule(Create::class, ['shared' => false])->create(Create::class, [$baseUrl, $args, [], []]);
	}
}
