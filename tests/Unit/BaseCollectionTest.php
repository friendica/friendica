<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit;

use Friendica\BaseCollection;
use Friendica\BaseEntity;
use Friendica\Test\Util\CollectionDouble;
use Friendica\Test\Util\EntityDouble;
use PHPUnit\Framework\TestCase;

class BaseCollectionTest extends TestCase
{
	public function testChunk(): void
	{
		$entity1 = $this->createStub(BaseEntity::class);
		$entity2 = $this->createStub(BaseEntity::class);
		$entity3 = $this->createStub(BaseEntity::class);
		$entity4 = $this->createStub(BaseEntity::class);

		$collection = new BaseCollection([$entity1, $entity2]);

		$this->assertEquals([new BaseCollection([$entity1]), new BaseCollection([$entity2])], $collection->chunk(1));
		$this->assertEquals([new BaseCollection([$entity1, $entity2])], $collection->chunk(2));

		$collection = new BaseCollection([$entity1, $entity2, $entity3]);

		$this->assertEquals([new BaseCollection([$entity1]), new BaseCollection([$entity2]), new BaseCollection([$entity3])], $collection->chunk(1));
		$this->assertEquals([new BaseCollection([$entity1, $entity2]), new BaseCollection([$entity3])], $collection->chunk(2));
		$this->assertEquals([new BaseCollection([$entity1, $entity2, $entity3])], $collection->chunk(3));

		$collection = new BaseCollection([$entity1, $entity2, $entity3, $entity4]);

		$this->assertEquals([new BaseCollection([$entity1, $entity2]), new BaseCollection([$entity3, $entity4])], $collection->chunk(2));
		$this->assertEquals([new BaseCollection([$entity1, $entity2, $entity3]), new BaseCollection([$entity4])], $collection->chunk(3));
		$this->assertEquals([new BaseCollection([$entity1, $entity2, $entity3, $entity4])], $collection->chunk(4));
	}

	public function testChunkLengthException(): void
	{
		$this->expectException(\RangeException::class);

		$entity1 = $this->createStub(BaseEntity::class);

		$collection = new BaseCollection([$entity1]);

		$collection->chunk(0);
	}

	/**
	 * Test if the BaseCollection::column() works as expected
	 */
	public function testGetArrayCopy(): void
	{
		$collection = new CollectionDouble();
		$collection->append(new EntityDouble('test', 23, new \DateTime('now', new \DateTimeZone('UTC')), 'privTest'));
		$collection->append(new EntityDouble('test2', 25, new \DateTime('now', new \DateTimeZone('UTC')), 'privTest23'));

		self::assertEquals(['test', 'test2'], $collection->column('protString'));
		self::assertEmpty($collection->column('privString'));
		self::assertEquals([23,25], $collection->column('protInt'));
	}
}
