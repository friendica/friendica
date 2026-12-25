<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\src\Protocol\ATProtocol;

use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Database\Database;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Protocol\ATProtocol\Processor;
use Friendica\Test\FixtureTestCase;
use stdClass;
use Friendica\Feature\Reaction\Collection;

class ProcessorTest extends FixtureTestCase
{
	private const DID = 'did:plc:pinnedowner';

	// Public contact of the fixture that becomes the profile owner
	private const OWNER = 3043;

	// Post of the profile owner
	private const OWN_POST = 20003;

	// Post of another author
	private const OTHER_POST = 20004;

	private const OWN_URI   = 'at://' . self::DID . '/app.bsky.feed.post/own';
	private const OTHER_URI = 'at://' . self::DID . '/app.bsky.feed.post/other';
	private const CID       = 'bafyreipinned';

	/** @var Database */
	private $dba;

	/** @var Processor */
	private $processor;

	protected function setUp(): void
	{
		parent::setUp();

		$this->dba = $this->dice->create(Database::class);
		$this->dba->update('contact', ['network' => Protocol::ATPROTO, 'url' => self::DID, 'nurl' => self::DID], ['id' => self::OWNER]);
		$this->dba->update('item-uri', ['uri' => self::OWN_URI . ':' . self::CID], ['id' => self::OWN_POST]);
		$this->dba->update('item-uri', ['uri' => self::OTHER_URI . ':' . self::CID], ['id' => self::OTHER_POST]);

		$this->processor = $this->dice->create(Processor::class);
	}

	public function testPinOwnPost(): void
	{
		$this->processor->updatePinnedPost(self::DID, $this->pinned(self::OWN_URI));

		self::assertSame([self::OWN_POST], $this->getFeatured());
	}

	public function testUnpin(): void
	{
		Collection::add(self::OWN_POST, Collection::FEATURED, self::OWNER);

		$this->processor->updatePinnedPost(self::DID, null);

		self::assertSame([], $this->getFeatured());
	}

	public function testPinOfForeignRepoIsIgnored(): void
	{
		Collection::add(self::OWN_POST, Collection::FEATURED, self::OWNER);

		$this->processor->updatePinnedPost(self::DID, $this->pinned('at://did:plc:someoneelse/app.bsky.feed.post/own'));

		self::assertSame([], $this->getFeatured());
	}

	public function testPinOfPostByOtherAuthorIsIgnored(): void
	{
		Collection::add(self::OWN_POST, Collection::FEATURED, self::OWNER);

		$this->processor->updatePinnedPost(self::DID, $this->pinned(self::OTHER_URI));

		self::assertSame([], $this->getFeatured());
		self::assertFalse($this->dba->exists('post-collection', ['uri-id' => self::OTHER_POST]));
	}

	public static function dataMalformedPin(): array
	{
		return [
			'empty object' => [new stdClass()],
			'uri is array' => [(object) ['uri' => ['a'], 'cid' => self::CID]],
			'cid is array' => [(object) ['uri' => self::OWN_URI, 'cid' => ['a']]],
			'no cid'       => [(object) ['uri' => self::OWN_URI]],
			'empty uri'    => [(object) ['uri' => '', 'cid' => self::CID]],
			'invalid uri'  => [(object) ['uri' => 'garbage', 'cid' => self::CID]],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataMalformedPin')]
	public function testMalformedPinRemovesFeatured(stdClass $pinned): void
	{
		Collection::add(self::OWN_POST, Collection::FEATURED, self::OWNER);

		$this->processor->updatePinnedPost(self::DID, $pinned);

		self::assertSame([], $this->getFeatured());
	}

	public function testUnknownContactKeepsFeatured(): void
	{
		Collection::add(self::OWN_POST, Collection::FEATURED, self::OWNER);

		$this->processor->updatePinnedPost('did:plc:unknown', null);

		self::assertSame([self::OWN_POST], $this->getFeatured());
	}

	private function pinned(string $uri): stdClass
	{
		return (object) ['uri' => $uri, 'cid' => self::CID];
	}

	private function getFeatured(): array
	{
		return array_map(intval(...), array_column(Collection::selectToArrayForContact(self::OWNER, Collection::FEATURED, ['uri-id']), 'uri-id'));
	}
}
