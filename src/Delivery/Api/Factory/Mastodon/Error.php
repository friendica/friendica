<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Friendica\Base\BaseFactory;
use Friendica\Base\L10n\L10n;
use Psr\Log\LoggerInterface;

/** @todo A Factory shouldn't return something to the frontpage, it's for creating content, not showing it */
class Error extends BaseFactory
{
	public function __construct(LoggerInterface $logger, private readonly L10n $l10n)
	{
		parent::__construct($logger);
	}

	public function RecordNotFound(): \Friendica\Delivery\Api\Object\Mastodon\Error
	{
		$error             = $this->l10n->t('Record not found');
		$error_description = '';
		return new \Friendica\Delivery\Api\Object\Mastodon\Error($error, $error_description);
	}

	public function UnprocessableEntity(string $error = ''): \Friendica\Delivery\Api\Object\Mastodon\Error
	{
		$error             = $error ?: $this->l10n->t('Unprocessable Entity');
		$error_description = '';
		return new \Friendica\Delivery\Api\Object\Mastodon\Error($error, $error_description);
	}

	// $error is one of the fixed OAuth error codes from RFC 6749 (e.g. "invalid_request"), not a display message
	public function BadRequest(string $error = '', string $error_description = ''): \Friendica\Delivery\Api\Object\Mastodon\Error
	{
		$error = $error ?: 'invalid_request';
		return new \Friendica\Delivery\Api\Object\Mastodon\Error($error, $error_description);
	}

	public function Unauthorized(string $error = '', string $error_description = ''): \Friendica\Delivery\Api\Object\Mastodon\Error
	{
		$error = $error ?: $this->l10n->t('Unauthorized');
		return new \Friendica\Delivery\Api\Object\Mastodon\Error($error, $error_description);
	}

	public function Forbidden(string $error = ''): \Friendica\Delivery\Api\Object\Mastodon\Error
	{
		$error             = $error ?: $this->l10n->t('Token is not authorized with a valid user or is missing a required scope');
		$error_description = '';
		return new \Friendica\Delivery\Api\Object\Mastodon\Error($error, $error_description);
	}

	public function InternalError(string $error = ''): \Friendica\Delivery\Api\Object\Mastodon\Error
	{
		$error             = $error ?: $this->l10n->t('Internal Server Error');
		$error_description = '';
		return new \Friendica\Delivery\Api\Object\Mastodon\Error($error, $error_description);
	}
}
