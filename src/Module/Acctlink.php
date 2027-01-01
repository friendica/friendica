<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module;

use Friendica\BaseModule;
use Friendica\Core\System;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Network\HTTPException\NotFoundException;

/**
 * Redirects to another URL based on the parameter 'addr'
 */
class Acctlink extends BaseModule
{
	protected function rawContent(array $request = [])
	{
		$addr = trim($_GET['addr'] ?? '');
		if (!$addr) {
			throw new NotFoundException('Parameter "addr" is missing or empty');
		}

		// Anonymous visitors only get a local lookup
		$contact = Contact::getByURL($addr, DI::userSession()->getLocalUserId() ? null : false, ['url']);
		if (!$contact) {
			throw new NotFoundException('Contact not found');
		}

		System::externalRedirect($contact['url']);
	}
}
