<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Moderation;

use Friendica\Delivery\Http\Router;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Feature\Moderation\Entity\Report;
use Friendica\Feature\Moderation\Entity\Report\Post as ReportPost;
use Friendica\Delivery\Module\Moderation\Reports;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\DateTimeFormat;
use GuzzleHttp\Psr7\ServerRequest;

/**
 * Deleting reported posts from the moderation report detail page.
 */
class ReportsTest extends FixtureTestCase
{
	private const USER_ID   = 1042; // Local user from api.fixture.php.
	private const REPORTER  = 3048; // Public contact of user 1042.
	private const REPORTED  = 3043; // othercontact (public)
	private const THREAD_3  = 20003;
	private const THREAD_6  = 20006;
	private const UNRELATED = 20001;

	private array $originalRequest;

	protected function setUp(): void
	{
		parent::setUp();
		$this->useHttpMethod(Router::POST);
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		$this->originalRequest = $_REQUEST;

		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::USER_ID);
		DI::config()->set('system', 'moderator_users', (string) self::USER_ID);
	}

	protected function tearDown(): void
	{
		$_REQUEST = $this->originalRequest;
		parent::tearDown();
	}

	/**
	 * Creates an open report about the given posts and returns its id.
	 *
	 * @param int[] $uriIds
	 */
	private function addReport(array $uriIds): int
	{
		$gserver = DI::dba()->selectFirst('gserver', ['id']);
		DI::dba()->insert('report', [
			'reporter-id'     => self::REPORTER,
			'cid'             => self::REPORTED,
			'gsid'            => $gserver['id'],
			'comment'         => '',
			'category-id'     => Report::CATEGORY_SPAM,
			'forward'         => false,
			'public-remarks'  => '',
			'private-remarks' => '',
			'status'          => Report::STATUS_OPEN,
			'created'         => DateTimeFormat::utcNow(),
		]);
		$reportId = (int) DI::dba()->lastInsertId();

		foreach ($uriIds as $uriId) {
			DI::dba()->insert('report-post', ['rid' => $reportId, 'uri-id' => $uriId, 'status' => ReportPost::STATUS_NO_ACTION]);
		}

		return $reportId;
	}

	/** @param array<string, int|string> $body */
	private function post(array $body): void
	{
		$body += ['form_security_token' => BaseModule::getFormSecurityToken('moderation_reports')];

		$_REQUEST = $body;

		DI::getDice()->create(Reports::class, [[], []])
			->handleRequest((new ServerRequest(Router::POST, DI::baseUrl() . '/moderation/reports'))->withParsedBody($body));
	}

	private function isDeleted(int $uriId): bool
	{
		return DI::dba()->exists('post-user', ['uri-id' => $uriId, 'deleted' => true]);
	}

	private function getReportPostStatus(int $reportId, int $uriId): int
	{
		return (int) DI::dba()->selectFirst('report-post', ['status'], ['rid' => $reportId, 'uri-id' => $uriId])['status'];
	}

	public function testDeleteReportedPostsDeletesEveryAttachedPost(): void
	{
		$reportId = $this->addReport([self::THREAD_3, self::THREAD_6]);

		$this->post(['report_action' => 'delete_reported_posts', 'report_id' => $reportId]);

		self::assertTrue($this->isDeleted(self::THREAD_3));
		self::assertTrue($this->isDeleted(self::THREAD_6));
		self::assertFalse($this->isDeleted(self::UNRELATED));
		self::assertSame(ReportPost::STATUS_DELETED, $this->getReportPostStatus($reportId, self::THREAD_3));
		self::assertSame(ReportPost::STATUS_DELETED, $this->getReportPostStatus($reportId, self::THREAD_6));
	}

	public function testDeleteReportedPostOnlyDeletesThatPost(): void
	{
		$reportId = $this->addReport([self::THREAD_3, self::THREAD_6]);

		$this->post(['report_action' => 'delete_reported_post', 'report_id' => $reportId, 'uri_id' => self::THREAD_3]);

		self::assertTrue($this->isDeleted(self::THREAD_3));
		self::assertFalse($this->isDeleted(self::THREAD_6));
		self::assertSame(ReportPost::STATUS_DELETED, $this->getReportPostStatus($reportId, self::THREAD_3));
		self::assertSame(ReportPost::STATUS_NO_ACTION, $this->getReportPostStatus($reportId, self::THREAD_6));
	}

	public function testDeleteReportedPostIgnoresPostsOutsideTheReport(): void
	{
		$reportId = $this->addReport([self::THREAD_3]);

		$this->post(['report_action' => 'delete_reported_post', 'report_id' => $reportId, 'uri_id' => self::UNRELATED]);

		self::assertFalse(DI::dba()->exists('post-user', ['deleted' => true]));
	}
}
