<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Item;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\Queue\Worker;
use Friendica\DI;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Network\HTTPException\ForbiddenException;

/**
 * Module for completing threads
 */
final class Complete extends BaseModule
{
	protected function post(array $request = [])
	{
		$l10n = DI::l10n();
		DI::logger()->debug('Complete thread requested.', ['parameters' => $this->parameters]);
		if (!DI::userSession()->isAuthenticated()) {
			throw new ForbiddenException($l10n->t('Access denied.'));
		}

		if (!isset($this->parameters['id'])) {
			throw new BadRequestException();
		}

		$itemId = intval($this->parameters['id']);

		Worker::add(Worker::PRIORITY_MEDIUM, 'FetchMissingReplies', $itemId);

		$return = [
			'status'  => 'ok',
			'item_id' => $itemId,
			'verb'    => 'complete',
			'state'   => 1,
		];

		DI::logger()->debug('Complete thread executed.', ['parameters' => $this->parameters]);
		$this->earlyJsonExit($return);
	}
}
