<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Domain\PermissionSet\Factory;

use Friendica\Base\BaseFactory;
use Friendica\Base\Capabilities\ICanCreateFromTableRow;
use Friendica\Domain\PermissionSet\Entity;
use Friendica\Domain\PermissionSet\ACLFormatter;
use Psr\Log\LoggerInterface;

class PermissionSet extends BaseFactory implements ICanCreateFromTableRow
{
	/** @var ACLFormatter */
	protected $formatter;

	public function __construct(LoggerInterface $logger, ACLFormatter $formatter)
	{
		parent::__construct($logger);

		$this->formatter = $formatter;
	}

	/**
	 * @inheritDoc
	 */
	public function createFromTableRow(array $row): Entity\PermissionSet
	{
		return new Entity\PermissionSet(
			$row['uid'],
			$this->formatter->expand($row['allow_cid'] ?? ''),
			$this->formatter->expand($row['allow_gid'] ?? ''),
			$this->formatter->expand($row['deny_cid'] ?? ''),
			$this->formatter->expand($row['deny_gid'] ?? ''),
			$row['id'] ?? null,
		);
	}

	/**
	 * Creates a new PermissionSet based on it's fields
	 *
	 * @param int    $uid
	 * @param string $allow_cid
	 * @param string $allow_gid
	 * @param string $deny_cid
	 * @param string $deny_gid
	 *
	 * @return Entity\PermissionSet
	 */
	public function createFromString(
		int $uid,
		string $allow_cid = '',
		string $allow_gid = '',
		string $deny_cid = '',
		string $deny_gid = '',
		?int $id = null,
	): Entity\PermissionSet {
		return $this->createFromTableRow([
			'uid'       => $uid,
			'allow_cid' => $allow_cid,
			'allow_gid' => $allow_gid,
			'deny_cid'  => $deny_cid,
			'deny_gid'  => $deny_gid,
			'id'        => $id,
		]);
	}
}
