<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Domain\Server\Repository;

use Friendica\Base\Database\Database;
use Friendica\Domain\Server\Entity\GServer as GServerEntity;
use Friendica\Domain\Server\Factory\GServer as GServerFactory;
use Friendica\Base\Network\HTTPException\NotFoundException;

final class GServer
{
	private string $table_name = 'gserver';

	public function __construct(private readonly Database $db, private readonly GServerFactory $factory) {}

	/**
	 * @param int $gsid
	 *
	 * @throws \Friendica\Base\Network\HTTPException\NotFoundException
	 */
	public function selectOneById(int $gsid): GServerEntity
	{
		$fields = $this->db->selectFirst($this->table_name, [], ['id' => $gsid], []);

		if (!$this->db->isResult($fields)) {
			throw new NotFoundException();
		}

		return $this->factory->createFromTableRow($fields);
	}
}
