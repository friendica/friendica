<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Moderation\Report;

use Dice\Dice;
use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\App\Router;
use Friendica\BaseModule;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Moderation\Entity\Report;
use Friendica\Module\Moderation\Report\Create;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

final class CreateTest extends FixtureTestCase
{
	private const UID           = 1042; // Local user from api.fixture.php
	private const CONTACT_ID    = 3043; // othercontact (public), its server is unknown
	private const OWN_POST      = 20003; // Post by the reported contact
	private const FOREIGN_POST  = 20006; // Post by friendcontact
	private const EMPTY_URI_IDS = '<input type="hidden" name="uri-ids" value="">';
	private const POSTS_PICKED  = '<input type="hidden" name="posts_picked" value="1">';
	private const PATH          = 'moderation/report/create';
	private const FORM_TYPE     = 'moderation_report_create';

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
		$_REQUEST = [];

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

	public static function dataFormPages(): iterable
	{
		yield 'contact' => [[]];
		yield 'category' => [['cid' => self::CONTACT_ID]];
		yield 'rules' => [['cid' => self::CONTACT_ID, 'category' => Report::CATEGORY_VIOLATION]];
		yield 'posts' => [['cid' => self::CONTACT_ID, 'category' => Report::CATEGORY_OTHER]];
		yield 'summary' => [['cid' => self::CONTACT_ID, 'category' => Report::CATEGORY_OTHER, 'uri-ids' => '']];
	}

	#[DataProvider('dataFormPages')]
	public function testEveryFormHasAValidToken(array $query): void
	{
		self::assertSame(1, preg_match('/name="form_security_token" value="([^"]+)"/', $this->show($query), $matches));

		$_REQUEST['form_security_token'] = $matches[1];
		self::assertTrue(BaseModule::checkFormSecurityToken(self::FORM_TYPE));
	}

	public static function dataInvalidTokens(): iterable
	{
		yield 'missing' => [''];
		yield 'wrong' => [time() . '.0123456789abcdef'];
	}

	#[DataProvider('dataInvalidTokens')]
	public function testReportWithoutAValidTokenIsNotSaved(string $token): void
	{
		$query  = '?cid=' . self::CONTACT_ID . '&category=' . Report::CATEGORY_SPAM . '&uri-ids=';
		$target = $this->getRedirect([
			'cid'            => self::CONTACT_ID,
			'category'       => Report::CATEGORY_SPAM,
			'uri-ids'        => '',
			'contact_action' => Create::CONTACT_ACTION_BLOCK,
			'report_create'  => '',
		], $query, $token);

		self::assertSame(self::PATH . $query, $target);
		self::assertFalse(DI::dba()->exists('report', ['cid' => self::CONTACT_ID]));
		self::assertFalse(Contact\User::isBlocked(self::CONTACT_ID, self::UID));
	}

	public function testCommentWithoutAValidTokenIsNotStored(): void
	{
		$this->getRedirect(['category' => Report::CATEGORY_SPAM, 'comment' => 'foreign comment'], '', '');

		self::assertNull(DI::session()->get('report_comment'));
	}

	private function summary(array $query): string
	{
		$page = $this->show($query);
		self::assertStringContainsString('name="report_create"', $page);

		return $page;
	}

	private function show(array $query): string
	{
		$response = $this->module(Router::GET)->handleRequest((new ServerRequest('GET', 'https://friendica.local/' . self::PATH))->withQueryParams($query));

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

	/**
	 * @param string|null $token Form token to send, a valid one by default
	 */
	private function getRedirect(array $body, string $query = '', ?string $token = null): string
	{
		$_REQUEST['form_security_token'] = $token ?? BaseModule::getFormSecurityToken(self::FORM_TYPE);

		// The token check redirects with the base URL of the static registry.
		$baseUrl = $this->getBaseUrl();
		$dice    = $this->createStub(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name, array $args = []): object => $name === BaseURL::class ? $baseUrl : $this->dice->create($name, $args));
		DI::init($dice, true);

		try {
			$this->module(Router::POST, $query)->handleRequest((new ServerRequest('POST', 'https://friendica.local/' . self::PATH))->withParsedBody($body));
		} catch (FoundException $redirect) {
			return $redirect->getMessage();
		} finally {
			DI::init($this->dice);
		}

		self::fail('The form did not redirect');
	}

	/**
	 * @return BaseURL Its redirect() throws a FoundException with the target as message
	 */
	private function getBaseUrl(): BaseURL
	{
		$baseUrl = $this->createStub(BaseURL::class);
		$baseUrl->method('redirect')->willReturnCallback(function (string $to): never {
			throw new FoundException($to);
		});

		return $baseUrl;
	}

	private function module(string $method, string $query = ''): Create
	{
		$baseUrl = $this->getBaseUrl();

		$args = $this->createStub(Arguments::class);
		$args->method('getMethod')->willReturn($method);
		$args->method('getCommand')->willReturn(self::PATH);
		$args->method('getQueryString')->willReturn(self::PATH . $query);
		$args->method('getModuleName')->willReturn('moderation');

		// Without the rule, the second call would return the module of the first request.
		return $this->dice->addRule(Create::class, ['shared' => false])->create(Create::class, [$baseUrl, $args, [], []]);
	}
}
