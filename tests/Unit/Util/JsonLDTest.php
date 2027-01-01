<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit\Util;

use Dice\Dice;
use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Cache\Enum\Duration;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\DI;
use Friendica\Network\HTTPClient\Capability\ICanHandleHttpResponses;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Protocol\ActivityPub;
use Friendica\Util\BasePath;
use Friendica\Util\JsonLD;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * JsonLD utility test class
 */
class JsonLDTest extends TestCase
{
	public function testFetchElementArrayNotFound(): void
	{
		$object = [];

		$data = JsonLD::fetchElementArray($object, 'field');
		self::assertNull($data);
	}

	public function testFetchElementArrayFoundEmptyArray(): void
	{
		$object = ['field' => []];

		$data = JsonLD::fetchElementArray($object, 'field');
		self::assertSame([[]], $data);
	}

	public function testFetchElementArrayFoundID(): void
	{
		$object = ['field' => ['value1', ['@id' => 'value2'], ['@id' => 'value3']]];

		$data = JsonLD::fetchElementArray($object, 'field', '@id');
		self::assertSame(['value1', 'value2', 'value3'], $data);
	}

	public function testFetchElementArrayFoundID2(): void
	{
		$object = ['field' => [['subfield11' => 'value11', 'subfield12' => 'value12'],
			['subfield21' => 'value21', 'subfield22' => 'value22'],
			'value3', ['@id' => 'value4', 'subfield42' => 'value42']]];

		$data = JsonLD::fetchElementArray($object, 'field', '@id');
		self::assertSame(['value3', 'value4'], $data);
	}

	public function testFetchElementArrayFoundArrays(): void
	{
		$object = ['field' => [['subfield11' => 'value11', 'subfield12' => 'value12'],
			['subfield21' => 'value21', 'subfield22' => 'value22']]];

		$expect = [['subfield11' => 'value11', 'subfield12' => 'value12'],
			['subfield21' => 'value21', 'subfield22' => 'value22']];

		$data = JsonLD::fetchElementArray($object, 'field');
		self::assertSame($expect, $data);
	}

	public function testFetchElementArrayTypeValue(): void
	{
		$object = ['field' => [['subfield11' => 'value11', 'subfield12' => 'value12'],
			['subfield21' => 'value21', 'subfield22' => 'value22']]];

		$expect = [['subfield11' => 'value11', 'subfield12' => 'value12']];

		$data = JsonLD::fetchElementArray($object, 'field', null, 'subfield11', 'value11');
		self::assertSame($expect, $data);
	}

	public function testFetchElementNotFound(): void
	{
		$object = [];

		$data = JsonLD::fetchElement($object, 'field');
		self::assertNull($data);
	}

	public function testFetchElementFound(): void
	{
		$object = ['field' => 'value'];

		$data = JsonLD::fetchElement($object, 'field');
		self::assertSame('value', $data);
	}

	public function testFetchElementFoundEmptyString(): void
	{
		$object = ['field' => ''];

		$data = JsonLD::fetchElement($object, 'field');
		self::assertSame('', $data);
	}

	public function testFetchElementKeyFoundEmptyArray(): void
	{
		$object = ['field' => ['content' => []]];

		$data = JsonLD::fetchElement($object, 'field', 'content');
		self::assertSame([], $data);
	}

	public function testFetchElementFoundID(): void
	{
		$object = ['field' => ['field2' => 'value2', '@id' => 'value', 'field3' => 'value3']];

		$data = JsonLD::fetchElement($object, 'field');
		self::assertSame('value', $data);
	}

	public function testFetchElementType(): void
	{
		$object = ['source' => ['content' => 'body', 'mediaType' => 'text/bbcode']];

		$data = JsonLD::fetchElement($object, 'source', 'content', 'mediaType', 'text/bbcode');
		self::assertSame('body', $data);
	}

	public function testFetchElementTypeValueNotFound(): void
	{
		$object = ['source' => ['content' => 'body', 'mediaType' => 'text/html']];

		$data = JsonLD::fetchElement($object, 'source', 'content', 'mediaType', 'text/bbcode');
		self::assertNull($data);
	}

	public function testFetchElementTypeNotFound(): void
	{
		$object = ['source' => ['content' => 'body', 'mediaType' => 'text/html']];

		$data = JsonLD::fetchElement($object, 'source', 'content', 'mediaType2', 'text/html');
		self::assertNull($data);
	}

	public function testFetchElementKeyWithoutType(): void
	{
		$object = ['source' => ['content' => 'body', 'mediaType' => 'text/bbcode']];

		$data = JsonLD::fetchElement($object, 'source', 'content');
		self::assertSame('body', $data);
	}

	public function testFetchElementTypeArray(): void
	{
		$object = ['source' => [['content' => 'body2', 'mediaType' => 'text/html'],
			['content' => 'body', 'mediaType' => 'text/bbcode']]];

		$data = JsonLD::fetchElement($object, 'source', 'content', 'mediaType', 'text/bbcode');
		self::assertSame('body', $data);
	}

	public function testFetchElementTypeValueArrayNotFound(): void
	{
		$object = ['source' => [['content' => 'body2', 'mediaType' => 'text/html'],
			['content' => 'body', 'mediaType' => 'text/bbcode']]];

		$data = JsonLD::fetchElement($object, 'source', 'content', 'mediaType', 'text/markdown');
		self::assertNull($data);
	}

	public function testFetchElementTypeArrayNotFound(): void
	{
		$object = ['source' => [['content' => 'body2', 'mediaType' => 'text/html'],
			['content' => 'body', 'mediaType' => 'text/bbcode']]];

		$data = JsonLD::fetchElement($object, 'source', 'content', 'mediaType2', 'text/bbcode');
		self::assertNull($data);
	}

	/**
	 * Remote contexts that are used in the fixtures, but that aren't part of the static folder
	 */
	private const REMOTE_CONTEXTS = [
		'https://join-lemmy.org/context.json'         => 'join-lemmy.jsonld',
		'https://webmonetization.org/ns.jsonld'       => 'webmonetization.jsonld',
		'https://schema.org/'                         => 'schemaorg-jsonldcontext.jsonld',
		'https://schema.org/docs/jsonldcontext.json#' => 'schemaorg-jsonldcontext.jsonld',
	];

	private const FIXTURES = __DIR__ . '/../../Fixtures/jsonld';

	private function initEnvironment(): void
	{
		$cache = \Mockery::mock(ICanCache::class);
		$cache->shouldReceive('get')->andReturnUsing(function (string $key) {
			$url = substr($key, strlen('documentLoader:'));
			if (isset(self::REMOTE_CONTEXTS[$url])) {
				return jsonld_default_document_loader(self::FIXTURES . '/contexts/' . self::REMOTE_CONTEXTS[$url]);
			}
			return null;
		});
		$cache->shouldReceive('set')->andReturnUsing(function (string $key) {
			if (preg_match('~^documentLoader:https?://~', $key)) {
				self::fail('A remote document had been fetched: ' . $key);
			}
			return true;
		});

		$basePath = \Mockery::mock(BasePath::class);
		$basePath->shouldReceive('getPath')->andReturn(dirname(__DIR__, 3));

		$dice = \Mockery::mock(Dice::class);
		$dice->shouldReceive('create')->with(LoggerInterface::class)->andReturn(new NullLogger());
		$dice->shouldReceive('create')->with(ICanCache::class)->andReturn($cache);
		$dice->shouldReceive('create')->with(BasePath::class)->andReturn($basePath);

		DI::init($dice, true);
	}

	private function getSignedActivity(): array
	{
		return [
			'@context' => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1', ['sensitive' => 'as:sensitive']],
			'id'       => 'https://social.example/users/alice/statuses/1/activity',
			'type'     => 'Create',
			'actor'    => 'https://social.example/users/alice',
			'to'       => ['https://www.w3.org/ns/activitystreams#Public'],
			'object'   => [
				'id'           => 'https://social.example/users/alice/statuses/1',
				'type'         => 'Note',
				'attributedTo' => 'https://social.example/users/alice',
				'summary'      => 'Content warning',
				'sensitive'    => true,
				'content'      => '<p>Honest post</p>',
				'contentMap'   => ['en' => '<p>Honest post</p>'],
				'replies'      => ['type' => 'Collection', 'first' => ['type' => 'CollectionPage', 'items' => []]],
			],
		];
	}

	public static function dataSignable(): array
	{
		return [
			'honest' => [
				'changes'  => [],
				'signable' => true,
			],
			'scheme-less-ids' => [
				'changes' => ['id' => 'social.example/users/alice/statuses/2/activity', 'object' => [
					'id'      => 'social.example/users/alice/statuses/2',
					'type'    => 'Note',
					'content' => '<p>Forged post</p>',
				]],
				'signable' => false,
			],
			'scheme-less-object' => [
				'changes'  => ['type' => 'Delete', 'object' => 'social.example/users/alice/statuses/1'],
				'signable' => false,
			],
			'blank-node-id' => [
				'changes'  => ['id' => '_:b0'],
				'signable' => false,
			],
			'undefined-term' => [
				'changes'  => ['identifier' => 'en'],
				'signable' => false,
			],
			'undefined-type' => [
				'changes'  => ['type' => 'Review'],
				'signable' => false,
			],
			'invalid-language' => [
				'changes'  => ['contentMap' => ['not a language' => 'Forged post']],
				'signable' => false,
			],
			'differently-described-node' => [
				'changes'  => ['instrument' => ['id' => 'https://social.example/users/alice/statuses/1', 'content' => 'Additional content']],
				'signable' => false,
			],
			'identically-described-node' => [
				'changes'  => ['target' => ['id' => 'https://social.example/users/alice', 'type' => 'Person'], 'actor' => ['id' => 'https://social.example/users/alice', 'type' => 'Person']],
				'signable' => true,
			],
			'changed-by-fixes' => [
				'changes'  => ['@context' => ['https://www.w3.org/ns/activitystreams', ['sensitive' => 'as:sensitive']], 'owner' => 'https://social.example/users/alice'],
				'signable' => false,
			],
			'suspicious-command' => [
				'changes'  => ['@graph' => []],
				'signable' => false,
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataSignable')]
	public function testIsSignable(array $changes, bool $signable): void
	{
		$this->initEnvironment();

		self::assertSame($signable, JsonLD::isSignable(array_merge($this->getSignedActivity(), $changes)));
	}

	public static function dataSignableDocuments(): array
	{
		return [
			'mastodon-create' => [
				'document' => [
					'@context' => [
						'https://www.w3.org/ns/activitystreams',
						[
							'ostatus'          => 'http://ostatus.org#',
							'atomUri'          => 'ostatus:atomUri',
							'inReplyToAtomUri' => 'ostatus:inReplyToAtomUri',
							'conversation'     => 'ostatus:conversation',
							'sensitive'        => 'as:sensitive',
							'toot'             => 'http://joinmastodon.org/ns#',
							'votersCount'      => 'toot:votersCount',
							'blurhash'         => 'toot:blurhash',
							'focalPoint'       => ['@container' => '@list', '@id' => 'toot:focalPoint'],
							'Hashtag'          => 'as:Hashtag',
							'Emoji'            => 'toot:Emoji',
						],
						'https://w3id.org/security/v1',
					],
					'id'        => 'https://social.example/users/alice/statuses/1/activity',
					'type'      => 'Create',
					'actor'     => 'https://social.example/users/alice',
					'published' => '2026-11-21T05:59:13Z',
					'to'        => ['https://www.w3.org/ns/activitystreams#Public'],
					'cc'        => ['https://social.example/users/alice/followers'],
					'object'    => [
						'id'               => 'https://social.example/users/alice/statuses/1',
						'type'             => 'Note',
						'summary'          => null,
						'inReplyTo'        => null,
						'published'        => '2026-11-21T05:59:13Z',
						'url'              => 'https://social.example/@alice/1',
						'attributedTo'     => 'https://social.example/users/alice',
						'to'               => ['https://www.w3.org/ns/activitystreams#Public'],
						'cc'               => ['https://social.example/users/alice/followers'],
						'sensitive'        => false,
						'atomUri'          => 'https://social.example/users/alice/statuses/1',
						'inReplyToAtomUri' => null,
						'conversation'     => 'tag:social.example,2026-11-21:objectId=1:objectType=Conversation',
						'content'          => '<p>Post with <a href="https://social.example/tags/test" class="mention hashtag" rel="tag">#<span>test</span></a> :blobcat:</p>',
						'contentMap'       => ['en' => '<p>Post with <a href="https://social.example/tags/test" class="mention hashtag" rel="tag">#<span>test</span></a> :blobcat:</p>'],
						'attachment'       => [
							[
								'type'       => 'Document',
								'mediaType'  => 'image/png',
								'url'        => 'https://social.example/media/1.png',
								'name'       => null,
								'blurhash'   => 'UFRfh2~qD%of',
								'focalPoint' => [0.0, 0.0],
								'width'      => 640,
								'height'     => 480,
							],
						],
						'tag' => [
							['type' => 'Hashtag', 'href' => 'https://social.example/tags/test', 'name' => '#test'],
							[
								'id'      => 'https://social.example/emojis/1',
								'type'    => 'Emoji',
								'name'    => ':blobcat:',
								'updated' => '2026-11-01T00:00:00Z',
								'icon'    => ['type' => 'Image', 'mediaType' => 'image/png', 'url' => 'https://social.example/emoji/blobcat.png'],
							],
						],
						'replies' => [
							'id'    => 'https://social.example/users/alice/statuses/1/replies',
							'type'  => 'Collection',
							'first' => [
								'type'   => 'CollectionPage',
								'next'   => 'https://social.example/users/alice/statuses/1/replies?only_other_accounts=true&page=true',
								'partOf' => 'https://social.example/users/alice/statuses/1/replies',
								'items'  => [],
							],
						],
					],
				],
			],
			'friendica-create' => [
				'document' => [
					'@context' => ActivityPub::CONTEXT,
					'id'       => 'https://friendica.example/objects/ec054ce7-636a-c21f-e6b2-926313628263/Create',
					'type'     => 'Create',
					'actor'    => [
						'id'                        => 'https://friendica.example/profile/alice',
						'type'                      => 'Person',
						'url'                       => 'https://friendica.example/~alice',
						'preferredUsername'         => 'alice',
						'name'                      => 'Alice',
						'icon'                      => ['type' => 'Image', 'url' => 'https://friendica.example/photo/contact/1'],
						'manuallyApprovesFollowers' => false,
						'discoverable'              => true,
					],
					'published'  => '2026-10-04T09:44:06Z',
					'instrument' => ['id' => 'https://friendica.example/friendica', 'type' => 'Application', 'name' => 'Friendica', 'url' => 'https://friendica.example'],
					'to'         => ['https://www.w3.org/ns/activitystreams#Public'],
					'cc'         => ['https://friendica.example/followers/alice'],
					'object'     => [
						'id'            => 'https://friendica.example/objects/ec054ce7-636a-c21f-e6b2-926313628263',
						'type'          => 'Note',
						'inReplyTo'     => 'https://social.example/users/bob/statuses/1',
						'diaspora:guid' => 'ec054ce7-636a-c21f-e6b2-926313628263',
						'published'     => '2026-10-04T09:44:06Z',
						'url'           => 'https://friendica.example/display/ec054ce7-636a-c21f-e6b2-926313628263',
						'attributedTo'  => [
							'id'                        => 'https://friendica.example/profile/alice',
							'type'                      => 'Person',
							'url'                       => 'https://friendica.example/~alice',
							'preferredUsername'         => 'alice',
							'name'                      => 'Alice',
							'icon'                      => ['type' => 'Image', 'url' => 'https://friendica.example/photo/contact/1'],
							'manuallyApprovesFollowers' => false,
							'discoverable'              => true,
						],
						'sensitive'         => false,
						'conversation'      => 'https://social.example/contexts/1',
						'content'           => '<p>Reply</p>',
						'contentMap'        => ['en' => '<p>Reply</p>'],
						'source'            => ['content' => 'Reply', 'mediaType' => 'text/bbcode'],
						'interactionPolicy' => ['canQuote' => ['automaticApproval' => ['https://www.w3.org/ns/activitystreams#Public']]],
						'attachment'        => [],
						'tag'               => [['type' => 'Mention', 'href' => 'https://social.example/users/bob', 'name' => '@bob@social.example']],
						'replies'           => ['id' => 'https://friendica.example/objects/ec054ce7-636a-c21f-e6b2-926313628263/replies', 'type' => 'Collection', 'totalItems' => 0],
						'to'                => ['https://www.w3.org/ns/activitystreams#Public'],
						'cc'                => ['https://friendica.example/followers/alice'],
					],
				],
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataSignableDocuments')]
	public function testIsSignableDocument(array $document): void
	{
		$this->initEnvironment();

		self::assertTrue(JsonLD::isSignable($document));
	}

	public function testCompactWithoutContext(): void
	{
		$this->initEnvironment();

		$compacted = JsonLD::compact(['id' => 'https://social.example/notes/1', 'type' => 'Note', 'content' => 'Hello', 'attributedTo' => 'https://social.example/users/alice']);
		unset($compacted['@context']);

		self::assertSame([
			'@id'             => 'https://social.example/notes/1',
			'@type'           => 'as:Note',
			'as:attributedTo' => ['@id' => 'https://social.example/users/alice'],
			'as:content'      => 'Hello',
		], $compacted);
	}

	public function testCompactUndefinedType(): void
	{
		$this->initEnvironment();

		$compacted = JsonLD::compact(['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => 'https://books.example/review/1', 'type' => 'Review', 'name' => 'Review']);
		unset($compacted['@context']);

		self::assertSame([
			'@id'     => 'https://books.example/review/1',
			'@type'   => '_:Review',
			'as:name' => 'Review',
		], $compacted);
	}

	public static function dataSuspiciousCommand(): array
	{
		$note = ['id' => 'https://social.example/notes/2', 'type' => 'Note', 'content' => 'Forged post'];

		return [
			'graph' => [
				'changes' => ['@graph' => [$note, ['id' => 'https://social.example/notes/3', 'type' => 'Note']]],
			],
			'empty-graph' => [
				'changes' => ['@graph' => []],
			],
			'included' => [
				'changes' => ['@included' => $note],
			],
			'reverse' => [
				'changes' => ['@reverse' => ['attributedTo' => $note]],
			],
			'nested-included' => [
				'changes' => ['object' => ['id' => 'https://social.example/notes/1', 'type' => 'Note', '@included' => [$note]]],
			],
			'graph-container' => [
				'changes' => ['@context' => ['https://www.w3.org/ns/activitystreams', ['replies' => ['@id' => 'as:replies', '@container' => '@graph']]]],
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataSuspiciousCommand')]
	public function testCompactSuspiciousCommand(array $changes): void
	{
		$this->initEnvironment();

		self::assertSame([], JsonLD::compact(array_merge($this->getSignedActivity(), $changes), false));
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataSuspiciousCommand')]
	public function testNormalizeSuspiciousCommand(array $changes): void
	{
		$this->initEnvironment();

		self::assertSame([], JsonLD::normalize(array_merge($this->getSignedActivity(), $changes)));
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataSuspiciousCommand')]
	public function testIsSignableSuspiciousCommand(array $changes): void
	{
		$this->initEnvironment();

		self::assertFalse(JsonLD::isSignable(array_merge($this->getSignedActivity(), $changes)));
	}

	public static function dataFixtures(): array
	{
		$data = [];
		foreach (glob(self::FIXTURES . '/input/*.json') as $file) {
			$data[basename($file, '.json')] = ['name' => basename($file, '.json')];
		}
		return $data;
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataFixtures')]
	public function testCompactFixture(string $name): void
	{
		$this->initEnvironment();

		$input    = json_decode(file_get_contents(self::FIXTURES . '/input/' . $name . '.json'), true);
		$expected = json_decode(file_get_contents(self::FIXTURES . '/expected/' . $name . '.compact.json'), true);

		$compacted = JsonLD::compact($input);
		unset($compacted['@context']);

		self::assertSame($expected, $compacted);
	}

	public static function dataEventsOfOtherSystems(): array
	{
		return [
			'Mobilizon'              => ['mobilizon'],
			'Gancio'                 => ['gancio'],
			'WordPress Event Bridge' => ['wordpress-event-bridge'],
			'FEP-8a8e'               => ['fep-8a8e'],
		];
	}

	/**
	 * The environment fails the test when a remote context is fetched.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataEventsOfOtherSystems')]
	public function testCompactEventWithoutRemoteContext(string $system): void
	{
		$this->initEnvironment();

		$event = json_decode(file_get_contents(dirname(self::FIXTURES) . '/protocol/' . $system . '/event.json'), true);

		self::assertSame('as:Event', JsonLD::compact($event)['@type']);
	}

	public static function dataNormalizeFixtures(): array
	{
		return array_filter(self::dataFixtures(), fn (array $fixture): bool => file_exists(self::FIXTURES . '/expected/' . $fixture['name'] . '.nq'));
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataNormalizeFixtures')]
	public function testNormalizeFixture(string $name): void
	{
		$this->initEnvironment();

		$input    = json_decode(file_get_contents(self::FIXTURES . '/input/' . $name . '.json'), true);
		$expected = file_get_contents(self::FIXTURES . '/expected/' . $name . '.nq');

		self::assertSame($expected, JsonLD::normalize($input));
	}

	/**
	 * Normalizing doesn't apply the fixes for invalid JSON-LD, so these documents can't be normalized.
	 */
	public static function dataNormalizeInvalid(): array
	{
		return [
			'empty-context-entry' => ['name' => 'quirk-empty-context-entry'],
			'json-type'           => ['name' => 'quirk-json-type'],
			'null-id'             => ['name' => 'quirk-null-id'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataNormalizeInvalid')]
	public function testNormalizeInvalid(string $name): void
	{
		$this->initEnvironment();

		$input = json_decode(file_get_contents(self::FIXTURES . '/input/' . $name . '.json'), true);

		self::assertFalse(JsonLD::normalize($input));
	}

	/**
	 * Wires DI for documentLoader() tests with an empty cache.
	 *
	 * @param array<string, int> $cached Receives the cache durations by cache key
	 */
	private function initDocumentLoaderEnvironment(ICanSendHttpRequests $httpClient, array $blocklist = [], array &$cached = []): void
	{
		$cache = \Mockery::mock(ICanCache::class);
		$cache->shouldReceive('get')->andReturn(null);
		$cache->shouldReceive('set')->andReturnUsing(function (string $key, $value, int $duration) use (&$cached) {
			$cached[$key] = $duration;
			return true;
		});

		$config = \Mockery::mock(IManageConfigValues::class);
		$config->shouldReceive('get')->with('system', 'blocklist', [])->andReturn($blocklist);

		$basePath = \Mockery::mock(BasePath::class);
		$basePath->shouldReceive('getPath')->andReturn(dirname(__DIR__, 3));

		$dice = \Mockery::mock(Dice::class);
		$dice->shouldReceive('create')->with(LoggerInterface::class)->andReturn(new NullLogger());
		$dice->shouldReceive('create')->with(ICanCache::class)->andReturn($cache);
		$dice->shouldReceive('create')->with(BasePath::class)->andReturn($basePath);
		$dice->shouldReceive('create')->with(IManageConfigValues::class)->andReturn($config);
		$dice->shouldReceive('create')->with(ICanSendHttpRequests::class)->andReturn($httpClient);

		DI::init($dice, true);
	}

	private function mockHttpClientNotCalled(): ICanSendHttpRequests
	{
		$httpClient = \Mockery::mock(ICanSendHttpRequests::class);
		$httpClient->shouldNotReceive('get');
		return $httpClient;
	}

	private function mockHttpClientResponse(string $url, bool $success, string $body): ICanSendHttpRequests
	{
		$response = \Mockery::mock(ICanHandleHttpResponses::class);
		$response->shouldReceive('isSuccess')->andReturn($success);
		$response->shouldReceive('getReturnCode')->andReturn($success ? '200' : '404');
		$response->shouldReceive('getBodyString')->andReturn($body);

		$httpClient = \Mockery::mock(ICanSendHttpRequests::class);
		$httpClient->shouldReceive('get')->once()->with($url, \Mockery::any(), \Mockery::on(fn (array $opts): bool => !empty($opts[HttpClientOptions::TIMEOUT]) && !empty($opts[HttpClientOptions::CONTENT_LENGTH])))->andReturn($response);
		return $httpClient;
	}

	/**
	 * A non-HTTP context (file:// scheme) resolves to an empty context, not a local file.
	 */
	public function testDocumentLoaderIgnoresNonHttpScheme(): void
	{
		$this->initDocumentLoaderEnvironment($this->mockHttpClientNotCalled());

		$document = JsonLD::documentLoader('file:///etc/passwd');

		self::assertEquals(new \stdClass(), $document->document->{'@context'});
	}

	/**
	 * A filesystem path resolves to an empty context; the local path is never taken from the URL.
	 */
	public function testDocumentLoaderIgnoresFilesystemPath(): void
	{
		$this->initDocumentLoaderEnvironment($this->mockHttpClientNotCalled());

		$document = JsonLD::documentLoader('/var/www/html/static/x/http://a/../../../../composer.json');

		self::assertEquals(new \stdClass(), $document->document->{'@context'});
	}

	public static function dataBundledContexts(): array
	{
		return [
			'activitystreams' => ['https://www.w3.org/ns/activitystreams', 'activitystreams.jsonld'],
			'gotosocial'      => ['https://gotosocial.org/ns', 'gotosocial.jsonld'],
			'miscellany'      => ['https://purl.archive.org/miscellany', 'miscellany.jsonld'],
			'fep-8a8e'        => ['https://w3id.org/fep/8a8e', 'fep-8a8e.jsonld'],
		];
	}

	/**
	 * A known context is served from the bundled local copy.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataBundledContexts')]
	public function testDocumentLoaderServesKnownContextLocally(string $url, string $file): void
	{
		$this->initDocumentLoaderEnvironment($this->mockHttpClientNotCalled());

		$document = JsonLD::documentLoader($url);

		self::assertStringEndsWith('/static/' . $file, $document->documentUrl);
		self::assertObjectHasProperty('@context', json_decode($document->document));
	}

	/**
	 * An unknown context is fetched through the HTTP client and cached for a week.
	 */
	public function testDocumentLoaderFetchesUnknownContext(): void
	{
		$url    = 'https://remote.example/context';
		$cached = [];

		$this->initDocumentLoaderEnvironment($this->mockHttpClientResponse($url, true, '{"@context":{"foo":"https://remote.example/ns#foo"}}'), [], $cached);

		$document = JsonLD::documentLoader($url);

		self::assertSame('https://remote.example/ns#foo', $document->document->{'@context'}->foo);
		self::assertSame($url, $document->documentUrl);
		self::assertSame(Duration::WEEK, $cached['documentLoader:' . $url]);
	}

	public static function dataInvalidRemoteContexts(): array
	{
		return [
			'not found'      => [false, '{"@context":{}}'],
			'no json'        => [true, '<html></html>'],
			'no @context'    => [true, '{"foo":"bar"}'],
			'no json object' => [true, '["@context"]'],
		];
	}

	/**
	 * A failed or invalid fetch yields an empty context that is cached only shortly.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataInvalidRemoteContexts')]
	public function testDocumentLoaderFallsBackOnInvalidRemoteContext(bool $success, string $body): void
	{
		$url    = 'https://remote.example/context';
		$cached = [];

		$this->initDocumentLoaderEnvironment($this->mockHttpClientResponse($url, $success, $body), [], $cached);

		$document = JsonLD::documentLoader($url);

		self::assertEquals(new \stdClass(), $document->document->{'@context'});
		self::assertSame(Duration::HOUR, $cached['documentLoader:' . $url]);
	}

	/**
	 * A context on a blocked domain isn't fetched.
	 */
	public function testDocumentLoaderSkipsBlockedDomain(): void
	{
		$this->initDocumentLoaderEnvironment($this->mockHttpClientNotCalled(), [['domain' => '*.blocked.example', 'reason' => 'test']]);

		$document = JsonLD::documentLoader('https://context.blocked.example/ns');

		self::assertEquals(new \stdClass(), $document->document->{'@context'});
	}
}
