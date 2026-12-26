<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Settings;

use Friendica\App;
use Friendica\App\Router;
use Friendica\BaseModule;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Module\Settings\ContactImport;
use Friendica\Network\HTTPException\BadRequestException;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Test\FixtureTestCase;

final class ContactImportTest extends FixtureTestCase
{
	private const UID = 1042; // Local user of api.fixture.php

	private string $uploadPath;

	protected function setUp(): void
	{
		parent::setUp();

		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::UID);

		$this->uploadPath                = $this->root->url() . '/blocklist.csv';
		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('contactimport');
	}

	protected function tearDown(): void
	{
		$_FILES = [];
		unset($_REQUEST['form_security_token']);

		parent::tearDown();
	}

	public function testBlocklistOfMastodonIsQueued(): void
	{
		$this->upload("alice@example.com\n@bob@example.com\nalice@example.com\n\nnonsense\nhttps://example.com/users/carol\n");
		$this->post('block');

		self::assertSame([
			[self::UID, 'alice@example.com', 'block'],
			[self::UID, 'bob@example.com', 'block'],
			[self::UID, 'https://example.com/users/carol', 'block'],
		], $this->queued('Contact\ImportBlocklistEntry'));
		self::assertSame([], $this->queued('AddContact'), 'Blocked accounts must never be followed.');
		self::assertFileDoesNotExist($this->uploadPath);
	}

	public function testHeaderOfMastodonMuteListIsSkipped(): void
	{
		$this->upload("Account address,Hide notifications\r\nalice@example.com,true\r\n");
		$this->post('ignore');

		self::assertSame([[self::UID, 'alice@example.com', 'ignore']], $this->queued('Contact\ImportBlocklistEntry'));
	}

	public function testListWithoutAccountsQueuesNothing(): void
	{
		$this->upload("Account address,Hide notifications\n");
		$this->post('block');

		self::assertSame([], $this->queued('Contact\ImportBlocklistEntry'));
	}

	public function testFailedUploadQueuesNothing(): void
	{
		$_FILES['importblocklist-filename'] = ['name' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_FORM_SIZE, 'size' => 0];
		$this->post('block');

		self::assertSame([], $this->queued('Contact\ImportBlocklistEntry'));
	}

	public function testUnknownActionIsRejected(): void
	{
		$this->upload("alice@example.com\n");

		$this->expectException(BadRequestException::class);
		$this->post('follow');
	}

	private function upload(string $csv): void
	{
		file_put_contents($this->uploadPath, $csv);
		$_FILES['importblocklist-filename'] = [
			'name'     => 'blocklist.csv',
			'tmp_name' => $this->uploadPath,
			'error'    => UPLOAD_ERR_OK,
			'size'     => strlen($csv),
		];
	}

	private function post(string $action): void
	{
		$this->useHttpMethod(Router::POST);

		$baseUrl = $this->createStub(App\BaseURL::class);
		$baseUrl->method('redirect')->willThrowException(new FoundException());

		$module = $this->dice->create(ContactImport::class, [$baseUrl, []]);

		try {
			(new \ReflectionMethod($module, 'post'))->invoke($module, [
				'importblocklist-submit' => '1',
				'importblocklist-action' => $action,
			]);
			self::fail('The module has to redirect after an import.');
		} catch (FoundException) {
			// The redirect ends the request
		}
	}

	/**
	 * @return array<int, array<int, mixed>> Parameters of the queued jobs
	 */
	private function queued(string $command): array
	{
		return array_map(
			fn (array $job): array => json_decode((string) $job['parameter'], true),
			DBA::selectToArray('workerqueue', ['parameter'], ['command' => $command], ['order' => ['id']]),
		);
	}
}
