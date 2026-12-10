<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Domain\Contact\LocalRelationship\Entity;

use Friendica\Domain\Contact\Enum\ContactRelation;
use Friendica\Domain\Contact\Protocol;
use Friendica\Domain\Contact\Contact;

/**
 * @property-read int    $userId
 * @property-read int    $contactId
 * @property-read int    $uriId
 * @property-read bool   $blocked
 * @property-read bool   $ignored
 * @property-read bool   $collapsed
 * @property-read bool   $hidden
 * @property-read bool   $pending
 * @property-read int    $rel
 * @property-read string $info
 * @property-read int    $notifyNewPosts
 * @property-read int    $remoteSelf
 * @property-read int    $fetchFurtherInformation
 * @property-read string $ffiKeywordDenylist
 * @property-read string $hubVerify
 * @property-read string $protocol
 * @property-read int    $rating
 * @property-read int    $priority
 */
class LocalRelationship extends \Friendica\Base\BaseEntity
{
	// Fetch Further Information options, not a binary flag
	public const FFI_NONE        = 0;
	public const FFI_INFORMATION = 1;
	public const FFI_KEYWORD     = 3;
	public const FFI_BOTH        = 2;

	public const MIRROR_DEACTIVATED    = 0;
	public const MIRROR_OWN_POST       = 2;
	public const MIRROR_NATIVE_RESHARE = 3;

	/** @var int */
	protected $userId;
	/** @var int */
	protected $contactId;
	/** @var bool */
	protected $blocked;
	/** @var bool */
	protected $ignored;
	/** @var bool */
	protected $collapsed;
	/** @var bool */
	protected $hidden;
	/** @var bool */
	protected $pending;
	/** @var int */
	protected $rel;
	/** @var string */
	protected $info;
	/** @var int One of NOTIFY_NEW_POSTS_* */
	protected $notifyNewPosts;
	/** @var int One of MIRROR_* */
	protected $remoteSelf;
	/** @var int One of FFI_* */
	protected $fetchFurtherInformation;
	/** @var string */
	protected $ffiKeywordDenylist;
	/** @var string */
	protected $hubVerify;
	/** @var string */
	protected $protocol;
	/** @var int */
	protected $rating;
	/** @var int */
	protected $priority;

	public function __construct(int $userId, int $contactId, bool $blocked = false, bool $ignored = false, bool $collapsed = false, bool $hidden = false, bool $pending = false, int $rel = Contact::NOTHING, string $info = '', int $notifyNewPosts = Contact::NOTIFY_NEW_POSTS_NONE, int $remoteSelf = self::MIRROR_DEACTIVATED, int $fetchFurtherInformation = self::FFI_NONE, string $ffiKeywordDenylist = '', string $hubVerify = '', string $protocol = Protocol::PHANTOM, ?int $rating = null, ?int $priority = null)
	{
		$this->userId                  = $userId;
		$this->contactId               = $contactId;
		$this->blocked                 = $blocked;
		$this->ignored                 = $ignored;
		$this->collapsed               = $collapsed;
		$this->hidden                  = $hidden;
		$this->pending                 = $pending;
		$this->rel                     = $rel;
		$this->info                    = $info;
		$this->notifyNewPosts          = $notifyNewPosts;
		$this->remoteSelf              = $remoteSelf;
		$this->fetchFurtherInformation = $fetchFurtherInformation;
		$this->ffiKeywordDenylist      = $ffiKeywordDenylist;
		$this->hubVerify               = $hubVerify;
		$this->protocol                = $protocol;
		$this->rating                  = $rating;
		$this->priority                = $priority;
	}

	public function addFollow()
	{
		$this->rel = $this->relation()->addSharer()->value;
	}

	public function removeFollow()
	{
		$this->rel = $this->relation()->removeSharer()->value;
	}

	public function addFollower()
	{
		$this->rel = $this->relation()->addFollower()->value;
	}

	public function removeFollower()
	{
		$this->rel = $this->relation()->removeFollower()->value;
	}

	private function relation(): ContactRelation
	{
		return ContactRelation::tryFrom($this->rel) ?? ContactRelation::Nothing;
	}
}
