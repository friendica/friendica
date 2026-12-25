<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker\Contact;

use Friendica\Base\Database\DBA;
use Friendica\Base\Database\DBStructure;
use Friendica\DI;
use Friendica\Domain\Media\Photo;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Thread;
use Friendica\Domain\Post\ThreadUser;
use Friendica\Domain\Post\User;

/**
 * Removes all content related to the given contact id, doesn't remove the contact itself
 */
class RemoveContent
{
	public static function execute(int $id): bool
	{
		if (empty($id)) {
			return false;
		}

		DI::logger()->info('Start deleting contact content', ['cid' => $id]);

		// Now we delete the contact and all depending tables
		DBA::delete('post-tag', ['cid' => $id]);

		if (DBStructure::existsTable('item')) {
			DBA::delete('item', ['author-id' => $id]);
			DBA::delete('item', ['owner-id' => $id]);
			DBA::delete('item', ['causer-id' => $id]);
			DBA::delete('item', ['contact-id' => $id]);
		}

		DBA::delete('mail', ['contact-id' => $id]);
		DBA::delete('mail', ['author-id' => $id]);

		ThreadUser::delete(['author-id' => $id]);
		ThreadUser::delete(['owner-id' => $id]);
		ThreadUser::delete(['causer-id' => $id]);
		ThreadUser::delete(['contact-id' => $id]);
		Thread::delete(['author-id' => $id]);
		Thread::delete(['owner-id' => $id]);
		Thread::delete(['causer-id' => $id]);
		User::delete(['author-id' => $id]);
		User::delete(['owner-id' => $id]);
		User::delete(['causer-id' => $id]);
		User::delete(['contact-id' => $id]);
		Post::delete(['author-id' => $id]);
		Post::delete(['owner-id' => $id]);
		Post::delete(['causer-id' => $id]);

		Photo::delete(['contact-id' => $id]);

		DBA::delete('contact-relation', ['relation-cid' => $id]);
		DBA::delete('contact-relation', ['cid' => $id]);
		DBA::delete('event', ['cid' => $id]);
		DI::fsuggest()->delete(DI::fsuggest()->selectForContact($id));
		DBA::delete('post-tag', ['cid' => $id]);
		DBA::delete('user-contact', ['cid' => $id]);

		DBA::delete('group_member', ['contact-id' => $id]);
		DI::intro()->delete(DI::introFactory()->createDummy($id));

		return true;
	}
}
