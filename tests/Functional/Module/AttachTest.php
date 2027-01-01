<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module;

use Friendica\Core\EarlyExitException;
use Friendica\Core\Storage\Type\Database;
use Friendica\DI;
use Friendica\Model\Attach as AttachModel;
use Friendica\Module\Attach;
use Friendica\Module\Response;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class AttachTest extends FixtureTestCase
{
	private const OWNER   = 1042;
	private const CONTENT = '0123456789';

	protected function setUp(): void
	{
		parent::setUp();

		DI::config()->set('storage', 'name', Database::NAME);
	}

	public function testWholeFile(): void
	{
		$response = $this->request($this->store());

		self::assertSame(200, $response->getStatusCode());
		self::assertSame([
			'Content-Type'        => ['video/mp4'],
			'Content-Length'      => ['10'],
			'Accept-Ranges'       => ['bytes'],
			'Content-Disposition' => ['attachment; filename="clip, 1.mp4"'],
		], $response->getHeaders());
		self::assertSame(self::CONTENT, (string) $response->getBody());
	}

	public static function rangeProvider(): array
	{
		return [
			'first bytes'           => ['bytes=0-1', '01', 'bytes 0-1/10'],
			'middle'                => ['bytes=3-5', '345', 'bytes 3-5/10'],
			'open end'              => ['bytes=7-', '789', 'bytes 7-9/10'],
			'whole file'            => ['bytes=0-', self::CONTENT, 'bytes 0-9/10'],
			'last byte'             => ['bytes=9-9', '9', 'bytes 9-9/10'],
			'end behind the file'   => ['bytes=8-99999999999999999999', '89', 'bytes 8-9/10'],
			'last bytes'            => ['bytes=-3', '789', 'bytes 7-9/10'],
			'more bytes than exist' => ['bytes=-50', self::CONTENT, 'bytes 0-9/10'],
		];
	}

	/** Media players jump to a position that is not loaded yet, see issue 16488. */
	#[DataProvider('rangeProvider')]
	public function testRange(string $range, string $content, string $contentRange): void
	{
		$response = $this->request($this->store(), $range);

		self::assertSame(206, $response->getStatusCode());
		self::assertSame($contentRange, $response->getHeaderLine('Content-Range'));
		self::assertSame((string) strlen($content), $response->getHeaderLine('Content-Length'));
		self::assertSame($content, (string) $response->getBody());
	}

	public static function unsatisfiableRangeProvider(): array
	{
		return [
			'behind the end' => ['bytes=10-'],
			'no bytes'       => ['bytes=-0'],
		];
	}

	#[DataProvider('unsatisfiableRangeProvider')]
	public function testUnsatisfiableRange(string $range): void
	{
		$response = $this->request($this->store(), $range);

		self::assertSame(416, $response->getStatusCode());
		self::assertSame('bytes */10', $response->getHeaderLine('Content-Range'));
		self::assertSame('', (string) $response->getBody());
	}

	public static function ignoredRangeProvider(): array
	{
		return [
			'several ranges' => ['bytes=0-1,3-4'],
			'reversed'       => ['bytes=5-3'],
			'other unit'     => ['items=0-1'],
			'empty'          => ['bytes=-'],
		];
	}

	#[DataProvider('ignoredRangeProvider')]
	public function testIgnoredRange(string $range): void
	{
		$response = $this->request($this->store(), $range);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame(self::CONTENT, (string) $response->getBody());
	}

	public function testControlCharactersInTheFilename(): void
	{
		$response = $this->request($this->store(filename: "a\r\nb.mp4"));

		self::assertSame('attachment; filename="ab.mp4"', $response->getHeaderLine('Content-Disposition'));
	}

	public function testRestrictedFileIsDeniedWithRange(): void
	{
		$this->expectException(ForbiddenException::class);

		$this->request($this->store(allowCid: '<1>'), 'bytes=0-1');
	}

	public function testUnknownFile(): void
	{
		$this->expectException(NotFoundException::class);

		$this->request(0x7FFFFFFF);
	}

	private function store(string $filename = 'clip, 1.mp4', string $allowCid = ''): int
	{
		$id = AttachModel::store(self::CONTENT, self::OWNER, $filename, 'video/mp4', null, $allowCid);
		self::assertIsInt($id);

		return $id;
	}

	private function request(int $id, ?string $range = null): ResponseInterface
	{
		$server = $range === null ? [] : ['HTTP_RANGE' => $range];
		$module = new Attach(DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), new Response(), $server, ['item' => (string) $id], DI::eventDispatcher());

		try {
			$module->handleRequest($this->createStub(ServerRequestInterface::class));
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}

		self::fail('The module returned no file');
	}
}
