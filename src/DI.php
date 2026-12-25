<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica;

use Dice\Dice;
use Friendica\Base\Addon\AddonHelper;
use Friendica\Base\Hooks\HookRegistry;
use Friendica\Delivery\Theme\ThemeHelper;
use Friendica\Base\Logger\Capability\ICheckLoggerSettings;
use Friendica\Base\Logger\LoggerManager;
use Friendica\Base\Logger\Util\LoggerSettingsCheck;
use Friendica\Base\Session\Capability\IHandleSessions;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Delivery\Protocol\ATProtocol;
use Friendica\Base\Util\BasePath;
use Psr\Log\LoggerInterface;
use Friendica\Delivery\Api\Factory\Mastodon\Account;
use Friendica\Domain\PermissionSet\ACLFormatter;
use Friendica\Base\Activity\Activity;
use Friendica\Delivery\Protocol\ATProtocol\Actor;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Api\Factory\Mastodon\Application;
use Friendica\Base\App\Arguments;
use Friendica\Delivery\Api\Factory\Mastodon\Attachment;
use Friendica\Feature\Auth\Authentication;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Api\Factory\Mastodon\Card;
use Friendica\Feature\Channel\Factory\Channel;
use Friendica\Feature\Channel\Factory\ChannelPost;
use Friendica\Feature\Channel\Factory\Community;
use Friendica\Base\Config\Util\ConfigFileManager;
use Friendica\Delivery\Api\Factory\Mastodon\Conversation;
use Friendica\Delivery\Content\Conversation\ConversationDataProvider;
use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Feature\Auth\Cookie;
use Friendica\Base\Database\Database;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Database\Definition\DbaDefinition;
use Friendica\Domain\Post\Deletion;
use Friendica\Feature\Outbox\Factory\DeliveryQueueItem;
use Friendica\Delivery\Protocol\Diaspora\Repository\DiasporaContact;
use Friendica\Base\Mailer\Emailer;
use Friendica\Delivery\Api\Factory\Mastodon\Emoji;
use Friendica\Delivery\Api\Factory\Mastodon\Error;
use Friendica\Delivery\Content\Notification\Factory\FormattedNavNotification;
use Friendica\Feature\Notification\Factory\FormattedNotify;
use Friendica\Base\Session\FormSecurityToken;
use Friendica\Feature\Relationship\FriendSuggest\Factory\FriendSuggest;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\Lock\Capability\ICanLock;
use Friendica\Base\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Base\Storage\Capability\ICanWriteToStorage;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\KeyValueStorage\Capability\IManageKeyValuePairs;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Feature\Notification\Factory\Introduction;
use Friendica\Base\Util\IPasswordExposedChecker;
use Friendica\Delivery\Content\Item;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Post\LinkResolver;
use Friendica\Feature\Listen\Repository\Listen;
use Friendica\Delivery\Api\Factory\Mastodon\ListEntity;
use Friendica\Domain\Contact\LocalRelationship\Repository\LocalRelationship;
use Friendica\Delivery\Content\Post\MediaUsageRenderer;
use Friendica\Base\App\Mode;
use Friendica\Feature\Channel\Factory\Network;
use Friendica\Delivery\Api\Factory\Mastodon\Notification;
use Friendica\Feature\Notification\Factory\Notify;
use Friendica\Delivery\Http\Page;
use Friendica\Base\Logger\Parsed\ParsedLogIterator;
use Friendica\Domain\PermissionSet\Factory\PermissionSet;
use Friendica\Delivery\Api\Factory\Mastodon\Poll;
use Friendica\Feature\Poll\PollEditing;
use Friendica\Delivery\Content\Post\PollRenderer;
use Friendica\Domain\Post\Repository\PollVote;
use Friendica\Feature\Poll\PollVoting;
use Friendica\Delivery\Protocol\PostFetcher;
use Friendica\Delivery\Content\Conversation\PostInteractions;
use Friendica\Domain\Post\Factory\PostMedia;
use Friendica\Domain\Post\PostPermissions;
use Friendica\Delivery\Content\Conversation\PostTemplateBuilder;
use Friendica\Base\Queue\Repository\Process;
use Friendica\Delivery\Protocol\ATProtocol\Processor;
use Friendica\Feature\Profile\ProfileField\Factory\ProfileField;
use Friendica\Base\Util\Profiler;
use Friendica\Delivery\Api\Factory\Mastodon\Relationship;
use Friendica\Delivery\Content\Text\RenderedContent;
use Friendica\Feature\Moderation\Factory\Report;
use Friendica\Base\Network\RobotsTxt;
use Friendica\Delivery\Http\Router;
use Friendica\Delivery\Api\Factory\Mastodon\ScheduledStatus;
use Friendica\Delivery\Api\Factory\Mastodon\Status;
use Friendica\Delivery\Content\Conversation\StatusEditor;
use Friendica\Delivery\Api\Factory\Mastodon\StatusSource;
use Friendica\Base\Storage\Repository\StorageManager;
use Friendica\Delivery\Api\Factory\Mastodon\Subscription;
use Friendica\Base\System\System;
use Friendica\Feature\Channel\Factory\SystemChannelPost;
use Friendica\Feature\Channel\Factory\Timeline;
use Friendica\Domain\Post\UriGenerator;
use Friendica\Delivery\Api\Factory\Twitter\User;
use Friendica\Feature\Channel\Repository\UserDefinedChannel;
use Friendica\Domain\Server\Repository\UserGServer;
use Friendica\Delivery\Content\Text\BBCode\Video;
use Friendica\Base\Database\Definition\ViewDefinition;

/**
 * This class is capable of getting all dynamic created classes
 *
 * @see https://designpatternsphp.readthedocs.io/en/latest/Structural/Registry/README.html
 */
abstract class DI
{
	/** @var Dice */
	private static $dice;

	/**
	 * Initialize the singleton DI container with the Dice instance
	 *
	 * @param Dice $dice             The Dice instance
	 * @param bool $disableDepByHand If true, the database dependencies aren't set, thus any occurrence of logging or
	 *                               profiling in database methods would lead to an error. This flag is for testing only.
	 */
	public static function init(Dice $dice, bool $disableDepByHand = false)
	{
		self::$dice = $dice;

		if (!$disableDepByHand) {
			self::setCompositeRootDependencyByHand();
		}
	}

	/**
	 * I HATE this method, but everything else needs refactoring at the database itself
	 * Set the database dependencies manually, because of current, circular dependencies between the database and the config table
	 *
	 * @todo Instead of this madness, split the database in a core driver-dependent (mysql, mariadb, postgresql, ..) part without any other dependency unlike credentials and in the full-featured, driver-independent database class with all dependencies
	 */
	public static function setCompositeRootDependencyByHand()
	{
		$database = static::dba();
		$database->setDependency(static::config(), static::profiler(), static::logger(), static::lock());
	}

	/**
	 * Returns a clone of the current dice instance
	 *
	 * @internal This useful for overloading the current instance with mocked methods during tests
	 */
	public static function getDice(): Dice
	{
		return clone self::$dice;
	}

	//
	// common instances
	//

	public static function appHelper(): AppHelper
	{
		return self::$dice->create(AppHelper::class);
	}

	public static function dba(): Database
	{
		return self::$dice->create(Database::class);
	}

	public static function dbaDefinition(): DbaDefinition
	{
		return self::$dice->create(DbaDefinition::class);
	}

	public static function viewDefinition(): ViewDefinition
	{
		return self::$dice->create(ViewDefinition::class);
	}

	//
	// "App" namespace instances
	//

	public static function args(): Arguments
	{
		return self::$dice->create(Arguments::class);
	}

	public static function baseUrl(): BaseURL
	{
		return self::$dice->create(BaseURL::class);
	}

	public static function mode(): Mode
	{
		return self::$dice->create(Mode::class);
	}

	public static function page(): Page
	{
		return self::$dice->create(Page::class);
	}

	public static function router(): Router
	{
		return self::$dice->create(Router::class);
	}

	//
	// "AtProtocol" namespace instances
	//

	public static function atProtocol(): ATProtocol
	{
		return self::$dice->create(ATProtocol::class);
	}

	public static function atpActor(): Actor
	{
		return self::$dice->create(Actor::class);
	}

	public static function atpProcessor(): Processor
	{
		return self::$dice->create(Processor::class);
	}

	//
	// "Content" namespace instances
	//

	public static function contentItem(): Item
	{
		return self::$dice->create(Item::class);
	}

	public static function postTemplateBuilder(): PostTemplateBuilder
	{
		return self::$dice->create(PostTemplateBuilder::class);
	}

	public static function conversationDataProvider(): ConversationDataProvider
	{
		return self::$dice->create(ConversationDataProvider::class);
	}

	public static function postInteractions(): PostInteractions
	{
		return self::$dice->create(PostInteractions::class);
	}

	public static function conversationRenderer(): ConversationRenderer
	{
		return self::$dice->create(ConversationRenderer::class);
	}

	public static function statusEditor(): StatusEditor
	{
		return self::$dice->create(StatusEditor::class);
	}

	public static function bbCodeVideo(): Video
	{
		return self::$dice->create(Video::class);
	}

	//
	// "Core" namespace instances
	//

	public static function cache(): ICanCache
	{
		return self::$dice->create(ICanCache::class);
	}

	/**
	 * The cache that is shared between all processes, in contrast to cache(), which can be local to a process
	 */
	public static function distributedCache(): ICanCache
	{
		return self::$dice->create('$distributedCache');
	}

	public static function config(): IManageConfigValues
	{
		return self::$dice->create(IManageConfigValues::class);
	}

	public static function configFileManager(): ConfigFileManager
	{
		return self::$dice->create(ConfigFileManager::class);
	}

	public static function keyValue(): IManageKeyValuePairs
	{
		return self::$dice->create(IManageKeyValuePairs::class);
	}

	public static function pConfig(): IManagePersonalConfigValues
	{
		return self::$dice->create(IManagePersonalConfigValues::class);
	}

	public static function lock(): ICanLock
	{
		return self::$dice->create(ICanLock::class);
	}

	public static function clock(): \Psr\Clock\ClockInterface
	{
		return self::$dice->create(\Psr\Clock\ClockInterface::class);
	}

	public static function l10n(): L10n
	{
		return self::$dice->create(L10n::class);
	}

	public static function process(): Process
	{
		return self::$dice->create(Process::class);
	}

	public static function session(): IHandleSessions
	{
		return self::$dice->create(IHandleSessions::class);
	}

	public static function userSession(): IHandleUserSessions
	{
		return self::$dice->create(IHandleUserSessions::class);
	}

	public static function storageManager(): StorageManager
	{
		return self::$dice->create(StorageManager::class);
	}

	/**
	 * @internal Addons use `Friendica\Base\Hooks\Hook`
	 */
	public static function hookRegistry(): HookRegistry
	{
		return self::$dice->create(HookRegistry::class);
	}

	public static function addonHelper(): AddonHelper
	{
		return self::$dice->create(AddonHelper::class);
	}

	public static function themeHelper(): ThemeHelper
	{
		return self::$dice->create(ThemeHelper::class);
	}

	public static function system(): System
	{
		return self::$dice->create(System::class);
	}

	public static function sysmsg(): SystemMessages
	{
		return self::$dice->create(SystemMessages::class);
	}

	//
	// "LoggerInterface" instances
	//

	/**
	 * Flushes the Logger instance, so the factory is called again
	 * (creates a new id and retrieves the current PID)
	 */
	public static function flushLogger()
	{
		$flushDice = self::$dice
			->addRule(LoggerInterface::class, self::$dice->getRule(LoggerInterface::class));

		static::init($flushDice);
	}

	public static function logCheck(): ICheckLoggerSettings
	{
		return self::$dice->create(LoggerSettingsCheck::class);
	}

	public static function logger(): LoggerInterface
	{
		return self::$dice->create(LoggerInterface::class);
	}

	/**
	 * @internal Only for use in Friendica\Base\Queue\Worker class
	 *
	 * @see Friendica\Base\Queue\Worker::execFunction()
	 */
	public static function loggerManager(): LoggerManager
	{
		return self::$dice->create(LoggerManager::class);
	}

	//
	// "Factory" namespace instances
	//

	public static function mstdnAccount(): Account
	{
		return self::$dice->create(Account::class);
	}

	public static function mstdnApplication(): Application
	{
		return self::$dice->create(Application::class);
	}

	public static function mstdnAttachment(): Attachment
	{
		return self::$dice->create(Attachment::class);
	}

	public static function mstdnCard(): Card
	{
		return self::$dice->create(Card::class);
	}

	public static function mstdnConversation(): Conversation
	{
		return self::$dice->create(Conversation::class);
	}

	public static function mstdnEmoji(): Emoji
	{
		return self::$dice->create(Emoji::class);
	}

	public static function mstdnError(): Error
	{
		return self::$dice->create(Error::class);
	}

	public static function mstdnPoll(): Poll
	{
		return self::$dice->create(Poll::class);
	}

	public static function mstdnRelationship(): Relationship
	{
		return self::$dice->create(Relationship::class);
	}

	public static function mstdnStatus(): Status
	{
		return self::$dice->create(Status::class);
	}

	public static function mstdnStatusSource(): StatusSource
	{
		return self::$dice->create(StatusSource::class);
	}

	public static function mstdnScheduledStatus(): ScheduledStatus
	{
		return self::$dice->create(ScheduledStatus::class);
	}

	public static function mstdnSubscription(): Subscription
	{
		return self::$dice->create(Subscription::class);
	}

	public static function mstdnList(): ListEntity
	{
		return self::$dice->create(ListEntity::class);
	}

	public static function mstdnNotification(): Notification
	{
		return self::$dice->create(Notification::class);
	}

	public static function twitterStatus(): \Friendica\Delivery\Api\Factory\Twitter\Status
	{
		return self::$dice->create(\Friendica\Delivery\Api\Factory\Twitter\Status::class);
	}

	public static function twitterUser(): User
	{
		return self::$dice->create(User::class);
	}

	public static function notificationIntro(): Introduction
	{
		return self::$dice->create(Introduction::class);
	}

	//
	// "Model" namespace instances
	//
	public static function modelProcess(): Process
	{
		return self::$dice->create(Process::class);
	}

	public static function cookie(): Cookie
	{
		return self::$dice->create(Cookie::class);
	}

	public static function storage(): ICanWriteToStorage
	{
		return self::$dice->create(ICanWriteToStorage::class);
	}

	public static function parsedLogIterator(): ParsedLogIterator
	{
		return self::$dice->create(ParsedLogIterator::class);
	}

	//
	// "Module" namespace
	//

	public static function apiResponse(): ApiResponse
	{
		return self::$dice->create(ApiResponse::class);
	}

	//
	// "Network" namespace
	//

	public static function httpClient(): ICanSendHttpRequests
	{
		return self::$dice->create(ICanSendHttpRequests::class);
	}

	public static function robotsTxt(): RobotsTxt
	{
		return self::$dice->create(RobotsTxt::class);
	}

	//
	// "Repository" namespace
	//

	public static function fsuggest(): \Friendica\Feature\Relationship\FriendSuggest\Repository\FriendSuggest
	{
		return self::$dice->create(\Friendica\Feature\Relationship\FriendSuggest\Repository\FriendSuggest::class);
	}

	public static function fsuggestFactory(): FriendSuggest
	{
		return self::$dice->create(FriendSuggest::class);
	}

	public static function TimelineFactory(): Timeline
	{
		return self::$dice->create(Timeline::class);
	}

	public static function CommunityFactory(): Community
	{
		return self::$dice->create(Community::class);
	}

	public static function ChannelFactory(): Channel
	{
		return self::$dice->create(Channel::class);
	}

	public static function ChannelPost(): ChannelPost
	{
		return self::$dice->create(ChannelPost::class);
	}

	public static function SystemChannelPost(): SystemChannelPost
	{
		return self::$dice->create(SystemChannelPost::class);
	}

	public static function userDefinedChannel(): UserDefinedChannel
	{
		return self::$dice->create(UserDefinedChannel::class);
	}

	public static function NetworkFactory(): Network
	{
		return self::$dice->create(Network::class);
	}

	public static function ActivityFactory(): \Friendica\Feature\Channel\Factory\Activity
	{
		return self::$dice->create(\Friendica\Feature\Channel\Factory\Activity::class);
	}

	public static function intro(): \Friendica\Feature\Relationship\Introduction\Repository\Introduction
	{
		return self::$dice->create(\Friendica\Feature\Relationship\Introduction\Repository\Introduction::class);
	}

	public static function introFactory(): \Friendica\Feature\Relationship\Introduction\Factory\Introduction
	{
		return self::$dice->create(\Friendica\Feature\Relationship\Introduction\Factory\Introduction::class);
	}

	public static function listenRepository(): Listen
	{
		return self::$dice->create(Listen::class);
	}

	public static function report(): \Friendica\Feature\Moderation\Repository\Report
	{
		return self::$dice->create(\Friendica\Feature\Moderation\Repository\Report::class);
	}

	public static function reportFactory(): Report
	{
		return self::$dice->create(Report::class);
	}

	public static function localRelationship(): LocalRelationship
	{
		return self::$dice->create(LocalRelationship::class);
	}

	public static function postPermissions(): PostPermissions
	{
		return self::$dice->create(PostPermissions::class);
	}

	public static function permissionSet(): \Friendica\Domain\PermissionSet\Repository\PermissionSet
	{
		return self::$dice->create(\Friendica\Domain\PermissionSet\Repository\PermissionSet::class);
	}

	public static function permissionSetFactory(): PermissionSet
	{
		return self::$dice->create(PermissionSet::class);
	}

	public static function profileField(): \Friendica\Feature\Profile\ProfileField\Repository\ProfileField
	{
		return self::$dice->create(\Friendica\Feature\Profile\ProfileField\Repository\ProfileField::class);
	}

	public static function profileFieldFactory(): ProfileField
	{
		return self::$dice->create(ProfileField::class);
	}

	public static function notification(): \Friendica\Feature\Notification\Repository\Notification
	{
		return self::$dice->create(\Friendica\Feature\Notification\Repository\Notification::class);
	}

	public static function notificationFactory(): \Friendica\Feature\Notification\Factory\Notification
	{
		return self::$dice->create(\Friendica\Feature\Notification\Factory\Notification::class);
	}

	public static function notify(): \Friendica\Feature\Notification\Repository\Notify
	{
		return self::$dice->create(\Friendica\Feature\Notification\Repository\Notify::class);
	}

	public static function notifyFactory(): Notify
	{
		return self::$dice->create(Notify::class);
	}

	public static function formattedNotificationFactory(): FormattedNotify
	{
		return self::$dice->create(FormattedNotify::class);
	}

	public static function formattedNavNotificationFactory(): FormattedNavNotification
	{
		return self::$dice->create(FormattedNavNotification::class);
	}

	//
	// "Federation" namespace instances
	//

	public static function deliveryQueueItemFactory(): DeliveryQueueItem
	{
		return self::$dice->create(DeliveryQueueItem::class);
	}

	public static function deliveryQueueItemRepo(): \Friendica\Feature\Outbox\Repository\DeliveryQueueItem
	{
		return self::$dice->create(\Friendica\Feature\Outbox\Repository\DeliveryQueueItem::class);
	}

	//
	// "Post" namespace instances
	//

	public static function postDeletion(): Deletion
	{
		return self::$dice->create(Deletion::class);
	}

	public static function postLinkResolver(): LinkResolver
	{
		return self::$dice->create(LinkResolver::class);
	}

	public static function postFetcher(): PostFetcher
	{
		return self::$dice->create(PostFetcher::class);
	}

	public static function postUriGenerator(): UriGenerator
	{
		return self::$dice->create(UriGenerator::class);
	}

	//
	// "Protocol" namespace instances
	//

	public static function activity(): Activity
	{
		return self::$dice->create(Activity::class);
	}

	public static function dsprContact(): DiasporaContact
	{
		return self::$dice->create(DiasporaContact::class);
	}

	//
	// "Security" namespace instances
	//

	public static function auth(): Authentication
	{
		return self::$dice->create(Authentication::class);
	}

	public static function formSecurityToken(): FormSecurityToken
	{
		return self::$dice->create(FormSecurityToken::class);
	}

	//
	// "User" namespace instances
	//

	public static function userGServer(): UserGServer
	{
		return self::$dice->create(UserGServer::class);
	}

	//
	// "Util" namespace instances
	//

	public static function aclFormatter(): ACLFormatter
	{
		return self::$dice->create(ACLFormatter::class);
	}

	public static function basePath(): string
	{
		/** @var BasePath */
		$basePath = self::$dice->create(BasePath::class);

		return $basePath->getPath();
	}

	public static function dtFormat(): DateTimeFormat
	{
		return self::$dice->create(DateTimeFormat::class);
	}

	public static function profiler(): Profiler
	{
		return self::$dice->create(Profiler::class);
	}

	public static function emailer(): Emailer
	{
		return self::$dice->create(Emailer::class);
	}

	public static function renderedContent(): RenderedContent
	{
		return self::$dice->create(RenderedContent::class);
	}

	public static function postMediaRepository(): \Friendica\Domain\Post\Repository\PostMedia
	{
		return self::$dice->create(\Friendica\Domain\Post\Repository\PostMedia::class);
	}

	public static function pollRenderer(): PollRenderer
	{
		return self::$dice->create(PollRenderer::class);
	}

	public static function pollEditing(): PollEditing
	{
		return self::$dice->create(PollEditing::class);
	}

	public static function pollVoteRepository(): PollVote
	{
		return self::$dice->create(PollVote::class);
	}

	public static function pollVoting(): PollVoting
	{
		return self::$dice->create(PollVoting::class);
	}

	public static function postMediaFactory(): PostMedia
	{
		return self::$dice->create(PostMedia::class);
	}

	// @todo Only for the procedural mod/photos.php; remove once photos is migrated to a module with constructor injection.
	public static function mediaUsageRenderer(): MediaUsageRenderer
	{
		return self::$dice->create(MediaUsageRenderer::class);
	}

	public static function passwordExposedChecker(): IPasswordExposedChecker
	{
		return self::$dice->create(IPasswordExposedChecker::class);
	}

	/**
	 * @internal The EventDispatcher should never called outside of the core, like in addons or themes
	 */
	public static function eventDispatcher(): \Psr\EventDispatcher\EventDispatcherInterface
	{
		return self::$dice->create(\Psr\EventDispatcher\EventDispatcherInterface::class);
	}
}
