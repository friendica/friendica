<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Friendica\Base\BaseFactory;
use Friendica\Delivery\Api\Collection\Mastodon\Fields;
use Friendica\Feature\Profile\ProfileField\Collection\ProfileFields;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Feature\Profile\ProfileField\Entity\ProfileField;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

class Field extends BaseFactory
{
	/**
	 * @param ProfileField $profileField
	 *
	 * @return \Friendica\Delivery\Api\Object\Mastodon\Field
	 * @throws InternalServerErrorException
	 */
	public function createFromProfileField(ProfileField $profileField): \Friendica\Delivery\Api\Object\Mastodon\Field
	{
		return new \Friendica\Delivery\Api\Object\Mastodon\Field($profileField->label, BBCode::convertForUriId($profileField->uriId, $profileField->value, BBCode::ACTIVITYPUB));
	}

	/**
	 * @param ProfileFields $profileFields
	 *
	 * @return Fields
	 * @throws InternalServerErrorException
	 */
	public function createFromProfileFields(ProfileFields $profileFields): Fields
	{
		$fields = [];

		foreach ($profileFields as $profileField) {
			$fields[] = $this->createFromProfileField($profileField);
		}

		return new Fields($fields);
	}
}
