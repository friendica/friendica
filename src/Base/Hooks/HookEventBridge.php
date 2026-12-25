<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Base\Hooks;

use Friendica\Base\Storage\Capability\ICanConfigureStorage;
use Friendica\Base\Storage\Capability\ICanReadFromStorage;
use Friendica\Base\Queue\Worker;
use Friendica\Base\Event\AccountAuthenticateEvent;
use Friendica\Base\Event\AccountRegisterEvent;
use Friendica\Base\Event\AccountRegisterFormEvent;
use Friendica\Base\Event\AccountRegisterPostEvent;
use Friendica\Base\Event\AccountRemoveEvent;
use Friendica\Base\Event\AclLookupEndEvent;
use Friendica\Base\Event\AddonSettingsEvent;
use Friendica\Base\Event\AddonSettingsPostEvent;
use Friendica\Base\Event\AddWorkerTaskEvent;
use Friendica\Base\Event\AppMenuEvent;
use Friendica\Base\Event\AvatarLookupEvent;
use Friendica\Base\Event\BbcodeToHtmlStartEvent;
use Friendica\Base\Event\BbcodeToMarkdownEndEvent;
use Friendica\Base\Event\BlockContactEvent;
use Friendica\Base\Event\CacheItemEvent;
use Friendica\Base\Event\CheckItemNotificationEvent;
use Friendica\Base\Event\ContactPhotoMenuEvent;
use Friendica\Base\Event\ConnectorSettingsEvent;
use Friendica\Base\Event\ConnectorSettingsPostEvent;
use Friendica\Base\Event\ContactBlockEndEvent;
use Friendica\Base\Event\ConversationStartEvent;
use Friendica\Base\Event\CronEvent;
use Friendica\Base\Event\DbStructureDefinitionEvent;
use Friendica\Base\Event\DbViewDefinitionEvent;
use Friendica\Base\Event\DetectLanguagesEvent;
use Friendica\Base\Event\DirectoryItemEvent;
use Friendica\Base\Event\DisplayItemEvent;
use Friendica\Base\Event\DisplaySettingsPostEvent;
use Friendica\Base\Event\EmailGetMessageEvent;
use Friendica\Base\Event\EmailGetMessageEndEvent;
use Friendica\Base\Event\EmailerSendEvent;
use Friendica\Base\Event\EmailerSendPrepareEvent;
use Friendica\Base\Event\EnotifyEvent;
use Friendica\Base\Event\EnotifyMailEvent;
use Friendica\Base\Event\EnotifyStoreEvent;
use Friendica\Base\Event\EditContactFormEvent;
use Friendica\Base\Event\EditContactPostEvent;
use Friendica\Base\Event\EventCreatedEvent;
use Friendica\Base\Event\EventUpdatedEvent;
use Friendica\Base\Event\ExpireEvent;
use Friendica\Base\Event\FetchItemByLinkEvent;
use Friendica\Base\Event\FeatureEnabledEvent;
use Friendica\Base\Event\FeatureGetEvent;
use Friendica\Base\Event\FollowContactEvent;
use Friendica\Base\Event\FooterEvent;
use Friendica\Base\Event\GenerateMapEvent;
use Friendica\Base\Event\GenerateNamedMapEvent;
use Friendica\Base\Event\GetSiteInfoEvent;
use Friendica\Base\Event\GlobalDirUpdateEvent;
use Friendica\Base\Event\HeadEvent;
use Friendica\Base\Event\HtmlToBbcodeEndEvent;
use Friendica\Base\Event\InsertPostLocalEvent;
use Friendica\Base\Event\InsertPostLocalStartEvent;
use Friendica\Base\Event\InsertPostLocalEndEvent;
use Friendica\Base\Event\InsertPostRemoteEvent;
use Friendica\Base\Event\InsertPostRemoteEndEvent;
use Friendica\Base\Event\JotNetworksEvent;
use Friendica\Base\Event\JotToolEvent;
use Friendica\Base\Event\ItemPhotoMenuEvent;
use Friendica\Base\Event\ItemTaggedEvent;
use Friendica\Base\Event\PreparePostEndEvent;
use Friendica\Base\Event\PreparePostEvent;
use Friendica\Base\Event\PreparePostFilterContentEvent;
use Friendica\Base\Event\PreparePostStartEvent;
use Friendica\Base\Event\PhotoUploadEndEvent;
use Friendica\Base\Event\PhotoUploadEvent;
use Friendica\Base\Event\PhotoUploadFormEvent;
use Friendica\Base\Event\PhotoUploadStartEvent;
use Friendica\Base\Event\ProbeDetectEvent;
use Friendica\Base\Event\ProfileSettingsFormEvent;
use Friendica\Base\Event\ProfileSettingsPostEvent;
use Friendica\Base\Event\ProfileSidebarEvent;
use Friendica\Base\Event\ProfileSidebarStartEvent;
use Friendica\Base\Event\ProfileTabsEvent;
use Friendica\Base\Event\ProtocolSupportsFollowEvent;
use Friendica\Base\Event\ProtocolSupportsProbeEvent;
use Friendica\Base\Event\ProtocolSupportsRevokeFollowEvent;
use Friendica\Base\Event\CollectRoutesEvent;
use Friendica\Base\Event\LoggedInEvent;
use Friendica\Base\Event\LoginFormEvent;
use Friendica\Base\Event\MagicAuthSuccessEvent;
use Friendica\Base\Event\MapGetCoordinatesEvent;
use Friendica\Base\Event\ModAboutContentEvent;
use Friendica\Base\Event\ModerationUsersTabsEvent;
use Friendica\Base\Event\ModHomeContentEvent;
use Friendica\Base\Event\ModProfileContentEvent;
use Friendica\Base\Event\NavInfoEvent;
use Friendica\Base\Event\NetworkToNameEvent;
use Friendica\Base\Event\NetworkContentStartEvent;
use Friendica\Base\Event\NetworkContentTabsEvent;
use Friendica\Base\Event\ZrlInitEvent;
use Friendica\Base\Event\ConfigLoadedEvent;
use Friendica\Base\Event\HomeInitEvent;
use Friendica\Base\Event\InitEvent;
use Friendica\Base\Event\LoggingOutEvent;
use Friendica\Base\Event\NotifierEndEvent;
use Friendica\Base\Event\NotifierNormalEvent;
use Friendica\Base\Event\OcrDetectionEvent;
use Friendica\Base\Event\OtherEncapsulateEvent;
use Friendica\Base\Event\OtherUnencapsulateEvent;
use Friendica\Base\Event\PageHeaderEvent;
use Friendica\Base\Event\PageContentTopEvent;
use Friendica\Base\Event\PageEndEvent;
use Friendica\Base\Event\PageInfoEvent;
use Friendica\Base\Event\ParseLinkEvent;
use Friendica\Base\Mailer\IEmail;
use Friendica\Base\Event\PermissionTooltipContentEvent;
use Friendica\Base\Event\RenderLocationEvent;
use Friendica\Base\Event\RevokeFollowContactEvent;
use Friendica\Base\Event\SmileyListEvent;
use Friendica\Base\Event\StorageConfigEvent;
use Friendica\Base\Event\StorageInstanceEvent;
use Friendica\Base\Event\TemplateVarsEvent;
use Friendica\Base\Event\UnblockContactEvent;
use Friendica\Base\Event\UnfollowContactEvent;
use Friendica\Base\Event\UserExportOptionsEvent;
use Friendica\Base\Event\ModuleContentEvent;
use Friendica\Base\Event\ModuleInitEvent;
use Friendica\Base\Event\ModulePostEvent;
use Friendica\Base\Event\ModulePostRecipientEvent;
use Friendica\Base\Event\NamedEvent;

/**
 * Bridge between the EventDispatcher and the Hook class.
 *
 * @internal Provides BC
 */
final class HookEventBridge
{
	private const MODULE_NAMESPACE = 'Friendica\\Delivery\\Module\\';

	// Old module namespace, its hook names are deprecated since 2026.11.
	private const LEGACY_MODULE_NAMESPACE = 'Friendica\\Module\\';

	// Module classes that were not below the old module namespace.
	private const LEGACY_MODULE_CLASSES = [
		self::MODULE_NAMESPACE . 'BaseModule'   => 'Friendica\\BaseModule',
		self::MODULE_NAMESPACE . 'LegacyModule' => 'Friendica\\LegacyModule',
	];

	/** @phpstan-ignore property.unusedType(This allows us to mock the Hook call in tests.) */
	private static ?\Closure $mockedCallHook = null;

	/**
	 * This maps the new event names to the legacy Hook names.
	 */
	private static array $eventMapper = [
		InitEvent::NAME                         => 'init_1',
		HomeInitEvent::NAME                     => 'home_init',
		LoggingOutEvent::NAME                   => 'logging_out',
		ConfigLoadedEvent::NAME                 => 'load_config',
		CollectRoutesEvent::NAME                => 'route_collection',
		AccountAuthenticateEvent::NAME          => 'authenticate',
		AccountRegisterEvent::NAME              => 'register_account',
		AccountRegisterFormEvent::NAME          => 'register_form',
		AccountRegisterPostEvent::NAME          => 'register_post',
		AccountRemoveEvent::NAME                => 'remove_user',
		AclLookupEndEvent::NAME                 => 'acl_lookup_end',
		AddWorkerTaskEvent::NAME                => 'proc_run',
		AddonSettingsEvent::NAME                => 'addon_settings',
		AddonSettingsPostEvent::NAME            => 'addon_settings_post',
		AppMenuEvent::NAME                      => 'app_menu',
		AvatarLookupEvent::NAME                 => 'avatar_lookup',
		BbcodeToHtmlStartEvent::NAME            => 'bbcode',
		BbcodeToMarkdownEndEvent::NAME          => 'bb2diaspora',
		BlockContactEvent::NAME                 => 'block',
		CacheItemEvent::NAME                    => 'put_item_in_cache',
		CheckItemNotificationEvent::NAME        => 'check_item_notification',
		ConnectorSettingsEvent::NAME            => 'connector_settings',
		ConnectorSettingsPostEvent::NAME        => 'connector_settings_post',
		ContactPhotoMenuEvent::NAME             => 'contact_photo_menu',
		ConversationStartEvent::NAME            => 'conversation_start',
		CronEvent::NAME                         => 'cron',
		DbStructureDefinitionEvent::NAME        => 'dbstructure_definition',
		DbViewDefinitionEvent::NAME             => 'dbview_definition',
		DetectLanguagesEvent::NAME              => 'detect_languages',
		DirectoryItemEvent::NAME                => 'directory_item',
		DisplayItemEvent::NAME                  => 'display_item',
		DisplaySettingsPostEvent::NAME          => 'display_settings_post',
		EditContactFormEvent::NAME              => 'contact_edit',
		EditContactPostEvent::NAME              => 'contact_edit_post',
		EmailGetMessageEvent::NAME              => 'email_getmessage',
		EmailGetMessageEndEvent::NAME           => 'email_getmessage_end',
		EmailerSendEvent::NAME                  => 'emailer_send',
		EmailerSendPrepareEvent::NAME           => 'emailer_send_prepare',
		EnotifyEvent::NAME                      => 'enotify',
		EnotifyMailEvent::NAME                  => 'enotify_mail',
		EnotifyStoreEvent::NAME                 => 'enotify_store',
		EventCreatedEvent::NAME                 => 'event_created',
		EventUpdatedEvent::NAME                 => 'event_updated',
		ExpireEvent::NAME                       => 'expire',
		FeatureEnabledEvent::NAME               => 'isEnabled',
		FeatureGetEvent::NAME                   => 'get',
		FetchItemByLinkEvent::NAME              => 'item_by_link',
		FollowContactEvent::NAME                => 'follow',
		GenerateMapEvent::NAME                  => 'generate_map',
		GenerateNamedMapEvent::NAME             => 'generate_named_map',
		GetSiteInfoEvent::NAME                  => 'getsiteinfo',
		GlobalDirUpdateEvent::NAME              => 'globaldir_update',
		HtmlToBbcodeEndEvent::NAME              => 'html2bbcode',
		InsertPostLocalEvent::NAME              => 'post_local',
		InsertPostLocalEndEvent::NAME           => 'post_local_end',
		InsertPostRemoteEvent::NAME             => 'post_remote',
		InsertPostRemoteEndEvent::NAME          => 'post_remote_end',
		InsertPostLocalStartEvent::NAME         => 'post_local_start',
		ItemPhotoMenuEvent::NAME                => 'item_photo_menu',
		ItemTaggedEvent::NAME                   => 'tagged',
		JotNetworksEvent::NAME                  => 'jot_networks',
		LoggedInEvent::NAME                     => 'logged_in',
		LoginFormEvent::NAME                    => 'login_hook',
		MagicAuthSuccessEvent::NAME             => 'magic_auth_success',
		MapGetCoordinatesEvent::NAME            => 'Map::getCoordinates',
		ModerationUsersTabsEvent::NAME          => 'moderation_users_tabs',
		NavInfoEvent::NAME                      => 'nav_info',
		NetworkContentStartEvent::NAME          => 'network_content_init',
		NetworkContentTabsEvent::NAME           => 'network_tabs',
		NetworkToNameEvent::NAME                => 'network_to_name',
		NotifierEndEvent::NAME                  => 'notifier_end',
		NotifierNormalEvent::NAME               => 'notifier_normal',
		OcrDetectionEvent::NAME                 => 'ocr-detection',
		OtherEncapsulateEvent::NAME             => 'other_encapsulate',
		OtherUnencapsulateEvent::NAME           => 'other_unencapsulate',
		PageInfoEvent::NAME                     => 'page_info_data',
		ParseLinkEvent::NAME                    => 'parse_link',
		PermissionTooltipContentEvent::NAME     => 'lockview_content',
		PhotoUploadEvent::NAME                  => 'photo_post_file',
		PhotoUploadEndEvent::NAME               => 'photo_post_end',
		PhotoUploadFormEvent::NAME              => 'photo_upload_form',
		PhotoUploadStartEvent::NAME             => 'photo_post_init',
		PreparePostEvent::NAME                  => 'prepare_body',
		PreparePostEndEvent::NAME               => 'prepare_body_final',
		PreparePostFilterContentEvent::NAME     => 'prepare_body_content_filter',
		PreparePostStartEvent::NAME             => 'prepare_body_init',
		ProbeDetectEvent::NAME                  => 'probe_detect',
		ProfileSettingsFormEvent::NAME          => 'profile_edit',
		ProfileSettingsPostEvent::NAME          => 'profile_post',
		ProfileSidebarEvent::NAME               => 'profile_sidebar',
		ProfileSidebarStartEvent::NAME          => 'profile_sidebar_enter',
		ProfileTabsEvent::NAME                  => 'profile_tabs',
		ProtocolSupportsFollowEvent::NAME       => 'support_follow',
		ProtocolSupportsProbeEvent::NAME        => 'support_probe',
		ProtocolSupportsRevokeFollowEvent::NAME => 'support_revoke_follow',
		RenderLocationEvent::NAME               => 'render_location',
		RevokeFollowContactEvent::NAME          => 'revoke_follow',
		SmileyListEvent::NAME                   => 'smilie',
		StorageConfigEvent::NAME                => 'storage_config',
		StorageInstanceEvent::NAME              => 'storage_instance',
		TemplateVarsEvent::NAME                 => 'template_vars',
		UnblockContactEvent::NAME               => 'unblock',
		UnfollowContactEvent::NAME              => 'unfollow',
		UserExportOptionsEvent::NAME            => 'uexport_options',
		ZrlInitEvent::NAME                      => 'zrl_init',
		HeadEvent::NAME                         => 'head',
		FooterEvent::NAME                       => 'footer',
		PageHeaderEvent::NAME                   => 'page_header',
		PageContentTopEvent::NAME               => 'page_content_top',
		PageEndEvent::NAME                      => 'page_end',
		ModHomeContentEvent::NAME               => 'home_content',
		ModAboutContentEvent::NAME              => 'about_hook',
		ModProfileContentEvent::NAME            => 'profile_advanced',
		JotToolEvent::NAME                      => 'jot_tool',
		ContactBlockEndEvent::NAME              => 'contact_block_end',
	];

	/**
	 * @return array<string, string>
	 */
	public static function getStaticSubscribedEvents(): array
	{
		return [
			InitEvent::NAME                         => 'onNamedEvent',
			HomeInitEvent::NAME                     => 'onNamedEvent',
			LoggingOutEvent::NAME                   => 'onNamedEvent',
			ConfigLoadedEvent::NAME                 => 'onConfigLoadedEvent',
			CollectRoutesEvent::NAME                => 'onCollectRoutesEvent',
			AccountAuthenticateEvent::NAME          => 'onAccountAuthenticateEvent',
			AccountRegisterEvent::NAME              => 'onAccountRegisterEvent',
			AccountRegisterFormEvent::NAME          => 'onAccountRegisterFormEvent',
			AccountRegisterPostEvent::NAME          => 'onAccountRegisterPostEvent',
			AccountRemoveEvent::NAME                => 'onAccountRemoveEvent',
			AclLookupEndEvent::NAME                 => 'onAclLookupEndEvent',
			AddWorkerTaskEvent::NAME                => 'onAddWorkerTaskEvent',
			AddonSettingsEvent::NAME                => 'onAddonSettingsEvent',
			AddonSettingsPostEvent::NAME            => 'onAddonSettingsPostEvent',
			AppMenuEvent::NAME                      => 'onAppMenuEvent',
			AvatarLookupEvent::NAME                 => 'onAvatarLookupEvent',
			BbcodeToHtmlStartEvent::NAME            => 'onBbcodeToHtmlEvent',
			BbcodeToMarkdownEndEvent::NAME          => 'onBbcodeToMarkdownEndEvent',
			BlockContactEvent::NAME                 => 'onBlockContactEvent',
			CacheItemEvent::NAME                    => 'onCacheItemEvent',
			CheckItemNotificationEvent::NAME        => 'onCheckItemNotificationEvent',
			ConnectorSettingsEvent::NAME            => 'onConnectorSettingsEvent',
			ConnectorSettingsPostEvent::NAME        => 'onConnectorSettingsPostEvent',
			ContactPhotoMenuEvent::NAME             => 'onContactPhotoMenuEvent',
			ConversationStartEvent::NAME            => 'onConversationStartEvent',
			CronEvent::NAME                         => 'onCronEvent',
			DbStructureDefinitionEvent::NAME        => 'onDbStructureDefinitionEvent',
			DbViewDefinitionEvent::NAME             => 'onDbViewDefinitionEvent',
			DetectLanguagesEvent::NAME              => 'onDetectLanguagesEvent',
			DirectoryItemEvent::NAME                => 'onDirectoryItemEvent',
			DisplayItemEvent::NAME                  => 'onDisplayItemEvent',
			DisplaySettingsPostEvent::NAME          => 'onDisplaySettingsPostEvent',
			EditContactFormEvent::NAME              => 'onEditContactFormEvent',
			EditContactPostEvent::NAME              => 'onEditContactPostEvent',
			EmailGetMessageEvent::NAME              => 'onEmailGetMessageEvent',
			EmailGetMessageEndEvent::NAME           => 'onEmailGetMessageEndEvent',
			EmailerSendEvent::NAME                  => 'onEmailerSendEvent',
			EmailerSendPrepareEvent::NAME           => 'onEmailerSendPrepareEvent',
			EnotifyEvent::NAME                      => 'onEnotifyEvent',
			EnotifyMailEvent::NAME                  => 'onEnotifyMailEvent',
			EnotifyStoreEvent::NAME                 => 'onEnotifyStoreEvent',
			EventCreatedEvent::NAME                 => 'onEventCreatedEvent',
			EventUpdatedEvent::NAME                 => 'onEventUpdatedEvent',
			ExpireEvent::NAME                       => 'onExpireEvent',
			FeatureEnabledEvent::NAME               => 'onFeatureEnabledEvent',
			FeatureGetEvent::NAME                   => 'onFeatureGetEvent',
			FetchItemByLinkEvent::NAME              => 'onFetchItemByLinkEvent',
			FollowContactEvent::NAME                => 'onFollowContactEvent',
			GenerateMapEvent::NAME                  => 'onGenerateMapEvent',
			GenerateNamedMapEvent::NAME             => 'onGenerateNamedMapEvent',
			GetSiteInfoEvent::NAME                  => 'onGetSiteInfoEvent',
			GlobalDirUpdateEvent::NAME              => 'onGlobalDirUpdateEvent',
			HtmlToBbcodeEndEvent::NAME              => 'onHtmlToBbcodeEvent',
			InsertPostLocalEvent::NAME              => 'onInsertPostLocalEvent',
			InsertPostLocalEndEvent::NAME           => 'onInsertPostLocalEndEvent',
			InsertPostRemoteEvent::NAME             => 'onInsertPostRemoteEvent',
			InsertPostRemoteEndEvent::NAME          => 'onInsertPostRemoteEndEvent',
			InsertPostLocalStartEvent::NAME         => 'onInsertPostLocalStartEvent',
			ItemPhotoMenuEvent::NAME                => 'onItemPhotoMenuEvent',
			ItemTaggedEvent::NAME                   => 'onItemTaggedEvent',
			JotNetworksEvent::NAME                  => 'onJotNetworksEvent',
			LoggedInEvent::NAME                     => 'onLoggedInEvent',
			LoginFormEvent::NAME                    => 'onLoginFormEvent',
			MagicAuthSuccessEvent::NAME             => 'onMagicAuthSuccessEvent',
			MapGetCoordinatesEvent::NAME            => 'onMapGetCoordinatesEvent',
			ModerationUsersTabsEvent::NAME          => 'onModerationUsersTabsEvent',
			NavInfoEvent::NAME                      => 'onNavInfoEvent',
			NetworkContentStartEvent::NAME          => 'onNetworkContentStartEvent',
			NetworkContentTabsEvent::NAME           => 'onNetworkContentTabsEvent',
			NetworkToNameEvent::NAME                => 'onNetworkToNameEvent',
			NotifierEndEvent::NAME                  => 'onNotifierEndEvent',
			NotifierNormalEvent::NAME               => 'onNotifierNormalEvent',
			OcrDetectionEvent::NAME                 => 'onOcrDetectionEvent',
			OtherEncapsulateEvent::NAME             => 'onOtherEncapsulateEvent',
			OtherUnencapsulateEvent::NAME           => 'onOtherUnencapsulateEvent',
			PageInfoEvent::NAME                     => 'onPageInfoEvent',
			ParseLinkEvent::NAME                    => 'onParseLinkEvent',
			PermissionTooltipContentEvent::NAME     => 'onPermissionTooltipContentEvent',
			PhotoUploadEvent::NAME                  => 'onPhotoUploadEvent',
			PhotoUploadEndEvent::NAME               => 'onPhotoUploadEndEvent',
			PhotoUploadFormEvent::NAME              => 'onPhotoUploadFormEvent',
			PhotoUploadStartEvent::NAME             => 'onPhotoUploadStartEvent',
			PreparePostEvent::NAME                  => 'onPreparePostEvent',
			PreparePostEndEvent::NAME               => 'onPreparePostEndEvent',
			PreparePostFilterContentEvent::NAME     => 'onPreparePostFilterContentEvent',
			PreparePostStartEvent::NAME             => 'onPreparePostStartEvent',
			ProbeDetectEvent::NAME                  => 'onProbeDetectEvent',
			ProfileSettingsFormEvent::NAME          => 'onProfileSettingsFormEvent',
			ProfileSettingsPostEvent::NAME          => 'onProfileSettingsPostEvent',
			ProfileSidebarEvent::NAME               => 'onProfileSidebarEvent',
			ProfileSidebarStartEvent::NAME          => 'onProfileSidebarStartEvent',
			ProfileTabsEvent::NAME                  => 'onProfileTabsEvent',
			ProtocolSupportsFollowEvent::NAME       => 'onProtocolSupportsFollowEvent',
			ProtocolSupportsProbeEvent::NAME        => 'onProtocolSupportsProbeEvent',
			ProtocolSupportsRevokeFollowEvent::NAME => 'onProtocolSupportsRevokeFollowEvent',
			RenderLocationEvent::NAME               => 'onRenderLocationEvent',
			RevokeFollowContactEvent::NAME          => 'onRevokeFollowContactEvent',
			SmileyListEvent::NAME                   => 'onSmileyListEvent',
			StorageConfigEvent::NAME                => 'onStorageConfigEvent',
			StorageInstanceEvent::NAME              => 'onStorageInstanceEvent',
			TemplateVarsEvent::NAME                 => 'onTemplateVarsEvent',
			UnblockContactEvent::NAME               => 'onUnblockContactEvent',
			UnfollowContactEvent::NAME              => 'onUnfollowContactEvent',
			UserExportOptionsEvent::NAME            => 'onUserExportOptionsEvent',
			ZrlInitEvent::NAME                      => 'onZrlInitEvent',
			ContactBlockEndEvent::NAME              => 'onContactBlockEndEvent',
			FooterEvent::NAME                       => 'onFooterEvent',
			HeadEvent::NAME                         => 'onHeadEvent',
			JotToolEvent::NAME                      => 'onJotToolEvent',
			ModAboutContentEvent::NAME              => 'onModAboutContentEvent',
			ModHomeContentEvent::NAME               => 'onModHomeContentEvent',
			ModProfileContentEvent::NAME            => 'onModProfileContentEvent',
			PageContentTopEvent::NAME               => 'onPageContentTopEvent',
			PageEndEvent::NAME                      => 'onPageEndEvent',
			PageHeaderEvent::NAME                   => 'onPageHeaderEvent',
			ModuleContentEvent::NAME                => 'onModuleContentEvent',
			ModuleInitEvent::NAME                   => 'onModuleInitEvent',
			ModulePostEvent::NAME                   => 'onModulePostEvent',
			ModulePostRecipientEvent::NAME          => 'onModulePostRecipientEvent',
		];
	}

	public static function onNamedEvent(NamedEvent $event): void
	{
		static::callHook($event->getName(), '');
	}

	/**
	 * Map the DisplayItemEvent to `display_item` hook
	 */
	public static function onDisplayItemEvent(DisplayItemEvent $event): void
	{
		$hook_data = [
			'item'   => $event->getItemArray(),
			'output' => $event->getTemplateDataArray(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setTemplateDataArray(static::arrayOrKeep($hook_data['output'] ?? null, $event->getTemplateDataArray()));
	}

	/**
	 * Map the DisplaySettingsPostEvent to `display_settings_post` hook
	 */
	public static function onDisplaySettingsPostEvent(DisplaySettingsPostEvent $event): void
	{
		static::callHook($event->getName(), $event->getRequestArray());
	}

	/**
	 * Map the CacheItemEvent to `put_item_in_cache` hook
	 */
	public static function onCacheItemEvent(CacheItemEvent $event): void
	{
		$hook_data = [
			'item'          => $event->getItemArray(),
			'rendered-html' => $event->getRenderedHtml(),
			'rendered-hash' => $event->getRenderedHash(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setRenderedHtml(static::stringOrKeep($hook_data['rendered-html'] ?? null, $event->getRenderedHtml()));
		$event->setRenderedHash(static::stringOrKeep($hook_data['rendered-hash'] ?? null, $event->getRenderedHash()));
	}

	/**
	 * Map the CheckItemNotificationEvent to `check_item_notification` hook
	 */
	public static function onCheckItemNotificationEvent(CheckItemNotificationEvent $event): void
	{
		$hook_data = [
			'uid'      => $event->getUserId(),
			'profiles' => $event->getProfilesArray(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setProfilesArray(static::arrayOrKeep($hook_data['profiles'] ?? null, $event->getProfilesArray()));
	}

	/**
	 * Map the ConnectorSettingsPostEvent to `connector_settings_post` hook
	 */
	public static function onConnectorSettingsPostEvent(ConnectorSettingsPostEvent $event): void
	{
		static::callHook($event->getName(), $event->getRequestArray());
	}

	/**
	 * Map the ConversationStartEvent to `conversation_start` hook
	 */
	public static function onConversationStartEvent(ConversationStartEvent $event): void
	{
		$hook_data = [
			'items'   => $event->getItemsArray(),
			'mode'    => $event->getMode(),
			'update'  => $event->isUpdate(),
			'preview' => $event->isPreview(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setItemsArray(static::arrayOrKeep($hook_data['items'] ?? null, $event->getItemsArray()));
	}

	/**
	 * Map the DbStructureDefinitionEvent to `dbstructure_definition` hook
	 */
	public static function onDbStructureDefinitionEvent(DbStructureDefinitionEvent $event): void
	{
		$event->setDefinitionArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getDefinitionArray()), $event->getDefinitionArray()));
	}

	/**
	 * Map the DbViewDefinitionEvent to `dbview_definition` hook
	 */
	public static function onDbViewDefinitionEvent(DbViewDefinitionEvent $event): void
	{
		$event->setDefinitionArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getDefinitionArray()), $event->getDefinitionArray()));
	}

	/**
	 * Map the DetectLanguagesEvent to `detect_languages` hook
	 */
	public static function onDetectLanguagesEvent(DetectLanguagesEvent $event): void
	{
		$hook_data = [
			'text'      => $event->getText(),
			'detected'  => $event->getDetected(),
			'uri-id'    => $event->getUriId(),
			'author-id' => $event->getAuthorId(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setDetected(static::arrayOrKeep($hook_data['detected'] ?? null, $event->getDetected()));
	}

	/**
	 * Map the FetchItemByLinkEvent to `item_by_link` hook
	 */
	public static function onFetchItemByLinkEvent(FetchItemByLinkEvent $event): void
	{
		$hook_data = [
			'uri'     => $event->getUri(),
			'uid'     => $event->getUserId(),
			'item_id' => $event->getItemId(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setItemId(isset($hook_data['item_id']) ? (int) $hook_data['item_id'] : null);
	}

	/**
	 * Map the FeatureEnabledEvent to `isEnabled` hook
	 */
	public static function onFeatureEnabledEvent(FeatureEnabledEvent $event): void
	{
		$hook_data = [
			'uid'     => $event->getUid(),
			'feature' => $event->getFeature(),
			'enabled' => $event->isEnabled(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		// null from a hook means disabled, like before
		$event->setEnabled(array_key_exists('enabled', $hook_data) ? (bool) $hook_data['enabled'] : $event->isEnabled());
	}

	/**
	 * Map the FeatureGetEvent to `get` hook
	 */
	public static function onFeatureGetEvent(FeatureGetEvent $event): void
	{
		$event->setFeatures(static::arrayOrKeep(static::callHook($event->getName(), $event->getFeatures()), $event->getFeatures()));
	}

	/**
	 * Map the FollowContactEvent to `follow` hook
	 */
	public static function onFollowContactEvent(FollowContactEvent $event): void
	{
		$hook_data = [
			'url'     => $event->getUrl(),
			'uid'     => $event->getUid(),
			'contact' => $event->getContactArray(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		if (empty($hook_data)) {
			$event->setAborted();
			return;
		}

		$event->setContactArray(static::arrayOrKeep($hook_data['contact'] ?? null, $event->getContactArray()));
	}

	/**
	 * Map the GetSiteInfoEvent to `getsiteinfo` hook
	 */
	public static function onGetSiteInfoEvent(GetSiteInfoEvent $event): void
	{
		$event->setSiteInfoArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getSiteInfoArray()), $event->getSiteInfoArray()));
	}

	/**
	 * Map the GlobalDirUpdateEvent to `globaldir_update` hook
	 */
	public static function onGlobalDirUpdateEvent(GlobalDirUpdateEvent $event): void
	{
		$hook_data = [
			'url' => $event->getUrl(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		// null is meant to stop the directory submission, like the empty url did before
		if (array_key_exists('url', $hook_data) && (is_string($hook_data['url']) || $hook_data['url'] === null)) {
			$event->setUrl((string) $hook_data['url']);
		}
	}

	/**
	 * Map the ItemTaggedEvent to `tagged` hook
	 */
	public static function onItemTaggedEvent(ItemTaggedEvent $event): void
	{
		$hook_data = [
			'item' => $event->getItemArray(),
			'user' => $event->getUserArray(),
		];

		static::callHook($event->getName(), $hook_data);
	}

	/**
	 * Map the ItemPhotoMenuEvent to `item_photo_menu` hook
	 */
	public static function onItemPhotoMenuEvent(ItemPhotoMenuEvent $event): void
	{
		$hook_data = [
			'item' => $event->getItemArray(),
			'menu' => $event->getMenuArray(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setMenuArray(static::arrayOrKeep($hook_data['menu'] ?? null, $event->getMenuArray()));
	}

	/**
	 * Map the DirectoryItemEvent to `directory_item` hook
	 */
	public static function onDirectoryItemEvent(DirectoryItemEvent $event): void
	{
		$hook_data = [
			'contact' => $event->getContactArray(),
			'entry'   => $event->getEntryArray(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setEntryArray(static::arrayOrKeep($hook_data['entry'] ?? null, $event->getEntryArray()));
	}

	/**
	 * Map the NotifierEndEvent to `notifier_end` hook
	 *
	 * The item array is passed as the whole hook data to stay backward-compatible.
	 */
	public static function onNotifierEndEvent(NotifierEndEvent $event): void
	{
		static::callHook($event->getName(), $event->getItemArray());
	}

	/**
	 * Map the EnotifyEvent to `enotify` hook
	 *
	 * The data array is passed as the whole hook data to stay backward-compatible.
	 */
	public static function onEnotifyEvent(EnotifyEvent $event): void
	{
		$event->setDataArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getDataArray()), $event->getDataArray()));
	}

	/**
	 * Map the EnotifyStoreEvent to `enotify_store` hook
	 *
	 * The data array is passed as the whole hook data to stay backward-compatible.
	 */
	public static function onEnotifyStoreEvent(EnotifyStoreEvent $event): void
	{
		$event->setDataArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getDataArray()), $event->getDataArray()));
	}

	/**
	 * Map the EnotifyMailEvent to `enotify_mail` hook
	 *
	 * The data array is passed as the whole hook data to stay backward-compatible.
	 */
	public static function onEnotifyMailEvent(EnotifyMailEvent $event): void
	{
		$event->setDataArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getDataArray()), $event->getDataArray()));
	}

	/**
	 * Map the EditContactFormEvent to `contact_edit` hook
	 */
	public static function onEditContactFormEvent(EditContactFormEvent $event): void
	{
		$hook_data = [
			'contact' => $event->getContactArray(),
			'output'  => $event->getOutput(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setOutput(static::stringOrKeep($hook_data['output'] ?? null, $event->getOutput()));
	}

	/**
	 * Map the EditContactPostEvent to `contact_edit_post` hook
	 *
	 * The request data is passed as the whole hook data to stay backward-compatible.
	 */
	public static function onEditContactPostEvent(EditContactPostEvent $event): void
	{
		$event->setRequestArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getRequestArray()), $event->getRequestArray()));
	}

	public static function onConfigLoadedEvent(ConfigLoadedEvent $event): void
	{
		static::callHook($event->getName(), $event->getConfig());
	}

	public static function onCollectRoutesEvent(CollectRoutesEvent $event): void
	{
		$event->setRouteCollector(
			static::callHook($event->getName(), $event->getRouteCollector()),
		);
	}

	/**
	 * Map the PERMISSION_TOOLTIP_CONTENT event to `lockview_content` hook
	 */
	public static function onPermissionTooltipContentEvent(PermissionTooltipContentEvent $event): void
	{
		$event->setModelArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getModelArray()), $event->getModelArray()));
	}

	/**
	 * Map the InsertPostLocalEvent to `post_local` hook
	 */
	public static function onInsertPostLocalEvent(InsertPostLocalEvent $event): void
	{
		$event->setItemArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getItemArray()), $event->getItemArray()));
	}

	/**
	 * Map the InsertPostLocalStartEvent to `post_local_start` hook
	 *
	 * The request array is passed as the whole hook data to stay backward-compatible.
	 */
	public static function onInsertPostLocalStartEvent(InsertPostLocalStartEvent $event): void
	{
		$event->setRequestArray(
			static::arrayOrKeep(static::callHook($event->getName(), $event->getRequestArray()), $event->getRequestArray()),
		);
	}

	/**
	 * Map the InsertPostLocalEndEvent to `post_local_end` hook
	 */
	public static function onInsertPostLocalEndEvent(InsertPostLocalEndEvent $event): void
	{
		$event->setItemArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getItemArray()), $event->getItemArray()));
	}

	/**
	 * Map the InsertPostRemoteEvent to `post_remote` hook
	 */
	public static function onInsertPostRemoteEvent(InsertPostRemoteEvent $event): void
	{
		$event->setItemArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getItemArray()), $event->getItemArray()));
	}

	/**
	 * Map the InsertPostRemoteEndEvent to `post_remote_end` hook
	 */
	public static function onInsertPostRemoteEndEvent(InsertPostRemoteEndEvent $event): void
	{
		$event->setItemArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getItemArray()), $event->getItemArray()));
	}

	/**
	 * Map the PreparePostStartEvent to `prepare_body_init` hook
	 */
	public static function onPreparePostStartEvent(PreparePostStartEvent $event): void
	{
		$event->setItemArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getItemArray()), $event->getItemArray()));
	}

	/**
	 * Map the PreparePostFilterContentEvent to `prepare_body_content_filter` hook
	 */
	public static function onPreparePostFilterContentEvent(PreparePostFilterContentEvent $event): void
	{
		$hook_data = [
			'item'           => $event->getItemArray(),
			'uid'            => $event->getUserId(),
			'filter_reasons' => $event->getFilterReasons(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setFilterReasons(static::arrayOrKeep($hook_data['filter_reasons'] ?? null, $event->getFilterReasons()));
	}

	/**
	 * Map the PreparePostEvent to `prepare_body` hook
	 */
	public static function onPreparePostEvent(PreparePostEvent $event): void
	{
		$hook_data = [
			'item'           => $event->getItemArray(),
			'html'           => $event->getHtml(),
			'preview'        => $event->isPreview(),
			'filter_reasons' => $event->getFilterReasons(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setHtml(static::stringOrKeep($hook_data['html'] ?? null, $event->getHtml()));
	}

	/**
	 * Map the PreparePostEndEvent to `prepare_body_final` hook
	 */
	public static function onPreparePostEndEvent(PreparePostEndEvent $event): void
	{
		$hook_data = [
			'item' => $event->getItemArray(),
			'html' => $event->getHtml(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setHtml(static::stringOrKeep($hook_data['html'] ?? null, $event->getHtml()));
	}

	/**
	 * Map the PhotoUploadStartEvent to `photo_post_init` hook
	 */
	public static function onPhotoUploadStartEvent(PhotoUploadStartEvent $event): void
	{
		$event->setRequestArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getRequestArray()), $event->getRequestArray()));
	}

	/**
	 * Map the PhotoUploadEvent to `photo_post_file` hook
	 */
	public static function onPhotoUploadEvent(PhotoUploadEvent $event): void
	{
		$data = [
			'src'      => $event->getSrc(),
			'filename' => $event->getFilename(),
			'filesize' => $event->getFilesize(),
			'type'     => $event->getType(),
		];

		$data = static::callHook($event->getName(), $data);

		$event->setSrc(static::stringOrKeep($data['src'] ?? null, $event->getSrc()));
		$event->setFilename(static::stringOrKeep($data['filename'] ?? null, $event->getFilename()));
		$event->setFilesize(is_numeric($data['filesize'] ?? null) ? (int) $data['filesize'] : $event->getFilesize());
		$event->setType(static::stringOrKeep($data['type'] ?? null, $event->getType()));
	}

	/**
	 * Map the PhotoUploadFormEvent to `photo_upload_form` hook
	 *
	 * The form data is passed as the whole hook data to stay backward-compatible.
	 */
	public static function onPhotoUploadFormEvent(PhotoUploadFormEvent $event): void
	{
		$event->setFormArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getFormArray()), $event->getFormArray()));
	}

	/**
	 * Map the PhotoUploadEndEvent to `photo_post_end` hook
	 */
	public static function onPhotoUploadEndEvent(PhotoUploadEndEvent $event): void
	{
		// one-way-event: we don't care about the returned value
		static::callHook($event->getName(), (int) $event->getId());
	}

	/**
	 * Map the ProfileSidebarEvent event to `profile_sidebar` hook
	 */
	public static function onProfileSidebarEvent(ProfileSidebarEvent $event): void
	{
		$hook_data = [
			'profile' => $event->getProfileArray(),
			'entry'   => $event->getEntry(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setEntry(static::stringOrKeep($hook_data['entry'] ?? null, $event->getEntry()));
	}

	/**
	 * Map the ProfileSettingsFormEvent to `profile_edit` hook
	 */
	public static function onProfileSettingsFormEvent(ProfileSettingsFormEvent $event): void
	{
		$hook_data = [
			'profile' => $event->getProfileArray(),
			'entry'   => $event->getEntry(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setEntry(static::stringOrKeep($hook_data['entry'] ?? null, $event->getEntry()));
	}

	/**
	 * Map the ProfileSettingsPostEvent to `profile_post` hook
	 *
	 * The request data is passed as the whole hook data to stay backward-compatible.
	 */
	public static function onProfileSettingsPostEvent(ProfileSettingsPostEvent $event): void
	{
		$event->setRequestArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getRequestArray()), $event->getRequestArray()));
	}

	/**
	 * Map the ProfileSidebarStartEvent event to `profile_sidebar_enter` hook
	 */
	public static function onProfileSidebarStartEvent(ProfileSidebarStartEvent $event): void
	{
		$profile = static::callHook($event->getName(), $event->getProfileArray());

		$event->setProfileArray(static::arrayOrKeep($profile, $event->getProfileArray()));
	}

	/**
	 * Map the ProfileTabsEvent to `profile_tabs` hook
	 *
	 * The tabs list is the only data that can be modified.
	 */
	public static function onProfileTabsEvent(ProfileTabsEvent $event): void
	{
		$data = static::callHook($event->getName(), [
			'is_owner' => $event->isOwner(),
			'nickname' => $event->getNickname(),
			'tab'      => $event->getTab(),
			'tabs'     => $event->getTabsArray(),
		]);

		$event->setTabsArray(static::arrayOrKeep($data['tabs'] ?? null, $event->getTabsArray()));
	}

	/**
	 * Map the BbcodeToHtmlStartEvent event to `bbcode` hook
	 */
	public static function onBbcodeToHtmlEvent(BbcodeToHtmlStartEvent $event): void
	{
		$event->setBbcode2html(static::stringOrKeep(static::callHook($event->getName(), $event->getBbcode2html()), $event->getBbcode2html()));
	}

	/**
	 * Map the HtmlToBbcodeEndEvent event to `html2bbcode` hook
	 */
	public static function onHtmlToBbcodeEvent(HtmlToBbcodeEndEvent $event): void
	{
		$event->setHtml2bbcode(static::stringOrKeep(static::callHook($event->getName(), $event->getHtml2bbcode()), $event->getHtml2bbcode()));
	}

	/**
	 * Map the BbcodeToMarkdownEndEvent event to `bb2diaspora` hook
	 */
	public static function onBbcodeToMarkdownEndEvent(BbcodeToMarkdownEndEvent $event): void
	{
		$event->setBbcode2markdown(static::stringOrKeep(static::callHook($event->getName(), $event->getBbcode2markdown()), $event->getBbcode2markdown()));
	}

	/**
	 * Map the BlockContactEvent to `block` hook
	 */
	public static function onBlockContactEvent(BlockContactEvent $event): void
	{
		$hook_data = [
			'contact' => $event->getContactArray(),
			'uid'     => $event->getUid(),
			'result'  => $event->getResult(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		if (isset($hook_data['result'])) {
			$event->setResult((bool) $hook_data['result']);
		}
	}

	/**
	 * Map the AppMenuEvent to `app_menu` hook
	 */
	public static function onAppMenuEvent(AppMenuEvent $event): void
	{
		$hook_data = [
			'app_menu' => $event->getAppMenuArray(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setAppMenuArray(static::arrayOrKeep($hook_data['app_menu'] ?? null, $event->getAppMenuArray()));
	}

	/**
	 * Map the AvatarLookupEvent to `avatar_lookup` hook
	 */
	public static function onAvatarLookupEvent(AvatarLookupEvent $event): void
	{
		$hook_data = [
			'size'    => $event->getSize(),
			'email'   => $event->getEmail(),
			'url'     => $event->getUrl(),
			'success' => $event->isSuccess(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setUrl(static::stringOrKeep($hook_data['url'] ?? null, $event->getUrl()));
		$event->setSuccess(!empty($hook_data['success']));
	}

	/**
	 * Map the ProbeDetectEvent to `probe_detect` hook
	 */
	public static function onProbeDetectEvent(ProbeDetectEvent $event): void
	{
		$hook_data = [
			'uri'     => $event->getUri(),
			'network' => $event->getNetwork(),
			'uid'     => $event->getUid(),
			'result'  => $event->getResult(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		if (isset($hook_data['result'])) {
			$event->setResult(is_array($hook_data['result']) ? $hook_data['result'] : false);
		}
	}

	/**
	 * Map the ProtocolSupportsFollowEvent to `support_follow` hook
	 */
	public static function onProtocolSupportsFollowEvent(ProtocolSupportsFollowEvent $event): void
	{
		$hook_data = [
			'protocol' => $event->getProtocol(),
			'result'   => $event->getResult(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		if (isset($hook_data['result'])) {
			$event->setResult($hook_data['result'] === true);
		}
	}

	/**
	 * Map the ProtocolSupportsProbeEvent to `support_probe` hook
	 */
	public static function onProtocolSupportsProbeEvent(ProtocolSupportsProbeEvent $event): void
	{
		$hook_data = [
			'protocol' => $event->getProtocol(),
			'result'   => $event->getResult(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		if (isset($hook_data['result'])) {
			$event->setResult($hook_data['result'] === true);
		}
	}

	/**
	 * Map the ProtocolSupportsRevokeFollowEvent to `support_revoke_follow` hook
	 */
	public static function onProtocolSupportsRevokeFollowEvent(ProtocolSupportsRevokeFollowEvent $event): void
	{
		$hook_data = [
			'protocol' => $event->getProtocol(),
			'result'   => $event->getResult(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		if (isset($hook_data['result'])) {
			$event->setResult($hook_data['result'] === true);
		}
	}

	/**
	 * Map the ACCOUNT_AUTHENTICATE event to `authenticate` hook
	 */
	public static function onAccountAuthenticateEvent(AccountAuthenticateEvent $event): void
	{
		$addon_auth = [
			'username'      => $event->getUsername(),
			'password'      => $event->getPassword(),
			'authenticated' => $event->isAuthenticated() ? 1 : 0,
			'user_record'   => $event->getUserRecordArray(),
		];

		$addon_auth = static::callHook($event->getName(), $addon_auth);

		$event->setAuthenticated(!empty($addon_auth['authenticated']));
		$event->setUserRecordArray(is_array($addon_auth['user_record'] ?? null) ? $addon_auth['user_record'] : null);
	}

	/**
	 * Map the ACCOUNT_REGISTER_FORM event to `register_form` hook
	 */
	public static function onAccountRegisterFormEvent(AccountRegisterFormEvent $event): void
	{
		$template = $event->getMarkupTemplate();

		$template = static::callHook($event->getName(), $template);

		$event->setMarkupTemplate((string) $template);
	}

	/**
	 * Map the ACCOUNT_REGISTER_POST event to `register_post` hook
	 */
	public static function onAccountRegisterPostEvent(AccountRegisterPostEvent $event): void
	{
		$data = ['post' => $event->getPostArray()];
		$data = static::callHook($event->getName(), $data);
		$event->setPostArray(is_array($data['post'] ?? null) ? $data['post'] : $event->getPostArray());
	}

	/**
	 * Map the ACCOUNT_REGISTER event to `register_account` hook
	 */
	public static function onAccountRegisterEvent(AccountRegisterEvent $event): void
	{
		$event->setUserId((int) static::callHook($event->getName(), $event->getUserId()));
	}

	/**
	 * Map the ACCOUNT_REMOVE event to `remove_account` hook
	 */
	public static function onAccountRemoveEvent(AccountRemoveEvent $event): void
	{
		$event->setUserArray((array) static::callHook($event->getName(), $event->getUserArray()));
	}

	/**
	 * Map the AclLookupEndEvent to `acl_lookup_end` hook
	 */
	public static function onAclLookupEndEvent(AclLookupEndEvent $event): void
	{
		$hook_data = [
			'tot'      => $event->getTotal(),
			'start'    => $event->getStart(),
			'count'    => $event->getCount(),
			'circles'  => $event->getCircles(),
			'contacts' => $event->getContacts(),
			'items'    => $event->getItems(),
			'type'     => $event->getType(),
			'search'   => $event->getSearch(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setTotal(is_numeric($hook_data['tot'] ?? null) ? (int) $hook_data['tot'] : $event->getTotal());
		$event->setStart(is_int($hook_data['start'] ?? null) || is_string($hook_data['start'] ?? null) ? $hook_data['start'] : $event->getStart());
		$event->setCount(is_int($hook_data['count'] ?? null) || is_string($hook_data['count'] ?? null) ? $hook_data['count'] : $event->getCount());
		$event->setItems(static::arrayOrKeep($hook_data['items'] ?? null, $event->getItems()));
	}

	/**
	 * Map the AddWorkerTaskEvent to `proc_run` hook
	 */
	public static function onAddWorkerTaskEvent(AddWorkerTaskEvent $event): void
	{
		$hook_data = [
			'args'    => $event->getArgsArray(),
			'run_cmd' => $event->isRunCmd(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		// null from a hook means that the task is not started, like before
		$event->setRunCmd(array_key_exists('run_cmd', $hook_data) ? (bool) $hook_data['run_cmd'] : $event->isRunCmd());
	}

	/**
	 * Collect the sections of the `addon_settings` hooks for the AddonSettingsEvent
	 */
	public static function onAddonSettingsEvent(AddonSettingsEvent $event): void
	{
		foreach (static::collectHookData($event->getName()) as $data) {
			if (!empty($data['href'])) {
				$event->addLink((string) ($data['addon'] ?? ''), (string) ($data['title'] ?? ''), (string) $data['href']);
			} elseif (!empty($data['addon'])) {
				$event->addPanel((string) $data['addon'], (string) ($data['title'] ?? ''), (string) ($data['html'] ?? ''), static::toSubmit($data['submit'] ?? null));
			}
		}
	}

	/**
	 * Collect the sections of the `connector_settings` hooks for the ConnectorSettingsEvent
	 */
	public static function onConnectorSettingsEvent(ConnectorSettingsEvent $event): void
	{
		foreach (static::collectHookData($event->getName()) as $data) {
			if (!empty($data['connector'])) {
				$event->addPanel(
					(string) $data['connector'],
					(string) ($data['title'] ?? ''),
					(string) ($data['html'] ?? ''),
					(string) ($data['image'] ?? ''),
					(bool) ($data['enabled'] ?? true),
					static::toSubmit($data['submit'] ?? null),
				);
			}
		}
	}

	/**
	 * Map the CronEvent to the `cron` hook, one worker job per hook
	 */
	public static function onCronEvent(CronEvent $event): void
	{
		Hook::fork(Worker::PRIORITY_MEDIUM, 'cron');
	}

	/**
	 * Map the NotifierNormalEvent to the `notifier_normal` hook, one worker job per hook unless `hook_fork` declines it
	 */
	public static function onNotifierNormalEvent(NotifierNormalEvent $event): void
	{
		Hook::fork($event->getPriority(), 'notifier_normal', $event->getItemArray());
	}

	/**
	 * Map the ExpireEvent to the `expire` hook, one worker job per hook
	 */
	public static function onExpireEvent(ExpireEvent $event): void
	{
		foreach (Hook::getByName('expire') as $hook) {
			Worker::add(
				['priority' => $event->getPriority(), 'created' => $event->getCreated(), 'dont_fork' => true],
				'Expire',
				'hook',
				$hook[1],
			);
		}
	}

	/**
	 * Map the AddonSettingsPostEvent to `addon_settings_post` hook
	 */
	public static function onAddonSettingsPostEvent(AddonSettingsPostEvent $event): void
	{
		static::callHook($event->getName(), $event->getRequestArray());
	}

	/**
	 * Map the LOGGED_IN event to `logged_in` hook
	 */
	public static function onLoggedInEvent(LoggedInEvent $event): void
	{
		static::callHook($event->getName(), $event->getRecordArray());
	}

	/**
	 * Map the MAGIC_AUTH_SUCCESS event to `magic_auth_success` hook
	 */
	public static function onMagicAuthSuccessEvent(MagicAuthSuccessEvent $event): void
	{
		$data = [
			'visitor' => $event->getVisitorArray(),
			'url'     => $event->getUrl(),
		];
		$data = static::callHook($event->getName(), $data);
		if (is_array($data['visitor'] ?? null)) {
			$event->setVisitorArray($data['visitor']);
		}
	}

	/**
	 * Map the ModerationUsersTabsEvent to `moderation_users_tabs` hook
	 */
	public static function onModerationUsersTabsEvent(ModerationUsersTabsEvent $event): void
	{
		$hook_data = [
			'tabs'        => $event->getTabsArray(),
			'selectedTab' => $event->getSelectedTab(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setTabsArray(static::arrayOrKeep($hook_data['tabs'] ?? null, $event->getTabsArray()));
	}

	/**
	 * Map the NavInfoEvent to `nav_info` hook
	 */
	public static function onNavInfoEvent(NavInfoEvent $event): void
	{
		$hook_data = [
			'banner'       => $event->getBanner(),
			'nav'          => $event->getNavArray(),
			'sitelocation' => $event->getSitelocation(),
			'userinfo'     => $event->getUserinfoArray(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setBanner(static::stringOrKeep($hook_data['banner'] ?? null, $event->getBanner()));
		$event->setNavArray(static::arrayOrKeep($hook_data['nav'] ?? null, $event->getNavArray()));
		$event->setSitelocation(static::stringOrKeep($hook_data['sitelocation'] ?? null, $event->getSitelocation()));
		$event->setUserinfoArray(is_array($hook_data['userinfo'] ?? null) ? $hook_data['userinfo'] : null);
	}

	/**
	 * Map the ZRL_INIT event to `zrl_init` hook
	 */
	public static function onZrlInitEvent(ZrlInitEvent $event): void
	{
		static::callHook($event->getName(), [
			'zrl' => $event->getZrlUrl(),
			'url' => $event->getUrl(),
		]);
	}

	/**
	 * Map the EventCreatedEvent to `event_created` hook
	 */
	public static function onEventCreatedEvent(EventCreatedEvent $event): void
	{
		// one-way-event: we don't care about the returned value
		static::callHook($event->getName(), (int) ($event->getEventArray()['id'] ?? 0));
	}

	/**
	 * Map the EventUpdatedEvent to `event_updated` hook
	 */
	public static function onEventUpdatedEvent(EventUpdatedEvent $event): void
	{
		// one-way-event: we don't care about the returned value
		static::callHook($event->getName(), (int) ($event->getEventArray()['id'] ?? 0));
	}

	/**
	 * Map the LOGIN_FORM event to `login_hook` hook
	 *
	 * login_hook receives a string by reference, so we wrap/unwrap it in an array.
	 */
	public static function onLoginFormEvent(LoginFormEvent $event): void
	{
		$event->setHtml((string) static::callHook($event->getName(), $event->getHtml()));
	}

	/**
	 * Map the EmailerSendPrepareEvent to `emailer_send_prepare` hook
	 *
	 * emailer_send_prepare receives an IEmail object by reference, so we wrap/unwrap it.
	 */
	public static function onEmailerSendPrepareEvent(EmailerSendPrepareEvent $event): void
	{
		$email = static::callHook($event->getName(), $event->getEmail());

		$event->setEmail($email instanceof IEmail ? $email : null);
	}

	/**
	 * Map the EmailerSendEvent to `emailer_send` hook
	 */
	public static function onEmailerSendEvent(EmailerSendEvent $event): void
	{
		$hook_data = [
			'to'         => $event->getToAddress(),
			'subject'    => $event->getSubject(),
			'body'       => $event->getBody(),
			'headers'    => $event->getHeaders(),
			'parameters' => $event->getParameters(),
			'sent'       => $event->isSent(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setToAddress(static::stringOrKeep($hook_data['to'] ?? null, $event->getToAddress()));
		$event->setSubject(static::stringOrKeep($hook_data['subject'] ?? null, $event->getSubject()));
		$event->setBody(static::stringOrKeep($hook_data['body'] ?? null, $event->getBody()));
		$event->setHeaders(static::stringOrKeep($hook_data['headers'] ?? null, $event->getHeaders()));

		// null is a valid value for the sendmail parameters
		if (array_key_exists('parameters', $hook_data) && (is_string($hook_data['parameters']) || $hook_data['parameters'] === null)) {
			$event->setParameters($hook_data['parameters']);
		}

		$event->setSent((bool) ($hook_data['sent'] ?? $event->isSent()));
	}

	/**
	 * Map the EmailGetMessageEvent to `email_getmessage` hook
	 */
	public static function onEmailGetMessageEvent(EmailGetMessageEvent $event): void
	{
		$hook_data = [
			'text' => $event->getText(),
			'html' => $event->getHtml(),
			'item' => $event->getItemArray(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setText(static::stringOrKeep($hook_data['text'] ?? null, $event->getText()));
		$event->setHtml(static::stringOrKeep($hook_data['html'] ?? null, $event->getHtml()));
		$event->setItemArray(is_array($hook_data['item'] ?? null) ? $hook_data['item'] : $event->getItemArray());
	}

	/**
	 * Map the EmailGetMessageEndEvent to `email_getmessage_end` hook
	 */
	public static function onEmailGetMessageEndEvent(EmailGetMessageEndEvent $event): void
	{
		$hook_data = $event->getItemArray();

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setItemArray(is_array($hook_data) ? $hook_data : $event->getItemArray());
	}

	/**
	 * Map the GenerateMapEvent to `generate_map` hook
	 */
	public static function onGenerateMapEvent(GenerateMapEvent $event): void
	{
		$hook_data = [
			'lat'  => $event->getLatitude(),
			'lon'  => $event->getLongitude(),
			'mode' => $event->getMode(),
			'html' => $event->getHtml(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setHtml(static::stringOrKeep($hook_data['html'] ?? null, $event->getHtml()));
	}

	/**
	 * Map the GenerateNamedMapEvent to `generate_named_map` hook
	 */
	public static function onGenerateNamedMapEvent(GenerateNamedMapEvent $event): void
	{
		$hook_data = [
			'location' => $event->getLocation(),
			'mode'     => $event->getMode(),
			'html'     => $event->getHtml(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$event->setHtml(static::stringOrKeep($hook_data['html'] ?? null, $event->getHtml()));
	}

	/**
	 * Map the MapGetCoordinatesEvent to `Map::getCoordinates` hook
	 */
	public static function onMapGetCoordinatesEvent(MapGetCoordinatesEvent $event): void
	{
		$hook_data = [
			'location' => $event->getLocation(),
			'lat'      => $event->getLatitude()  ?? false,
			'lon'      => $event->getLongitude() ?? false,
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		// the legacy hook returned the coordinates as they were set, e.g. as float
		$lat = $hook_data['lat'] ?? null;
		$lon = $hook_data['lon'] ?? null;

		$event->setLatitude(is_string($lat) || is_int($lat) || is_float($lat) ? $lat : null);
		$event->setLongitude(is_string($lon) || is_int($lon) || is_float($lon) ? $lon : null);
	}

	/**
	 * Map the OtherEncapsulateEvent to `other_encapsulate` hook
	 */
	public static function onOtherEncapsulateEvent(OtherEncapsulateEvent $event): void
	{
		$hook_data = [
			'data'   => $event->getData(),
			'pubkey' => $event->getPubkey(),
			'alg'    => $event->getAlg(),
			'result' => $event->getResult(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$result = $hook_data['result'] ?? null;

		// the legacy hook accepts the encrypted array as well as a string
		$event->setResult(is_array($result) || is_string($result) ? $result : $event->getResult());
	}

	/**
	 * Map the OtherUnencapsulateEvent to `other_unencapsulate` hook
	 */
	public static function onOtherUnencapsulateEvent(OtherUnencapsulateEvent $event): void
	{
		$hook_data = [
			'data'   => $event->getDataArray(),
			'prvkey' => $event->getPrivateKey(),
			'alg'    => $event->getAlg(),
			'result' => $event->getResult(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		$result = $hook_data['result'] ?? null;

		// the legacy hook accepts the decrypted string, false or an array
		$event->setResult(is_array($result) || is_string($result) || $result === false ? $result : $event->getResult());
	}

	public static function onNetworkToNameEvent(NetworkToNameEvent $event): void
	{
		$event->setNetworks(static::arrayOrKeep(static::callHook($event->getName(), $event->getNetworks()), $event->getNetworks()));
	}

	public static function onNetworkContentStartEvent(NetworkContentStartEvent $event): void
	{
		static::callHook($event->getName(), [
			'query' => $event->getQuery(),
		]);
	}

	public static function onNetworkContentTabsEvent(NetworkContentTabsEvent $event): void
	{
		$data = static::callHook($event->getName(), [
			'tabs' => $event->getTabs(),
		]);

		$event->setTabs(static::arrayOrKeep($data['tabs'] ?? null, $event->getTabs()));
	}

	public static function onParseLinkEvent(ParseLinkEvent $event): void
	{
		$data = static::callHook($event->getName(), [
			'url'    => $event->getUrl(),
			'format' => $event->getFormat(),
			'text'   => $event->getText(),
		]);

		if (is_string($data['text'] ?? null)) {
			$event->setText($data['text']);
		}
	}

	public static function onRenderLocationEvent(RenderLocationEvent $event): void
	{
		$data = static::callHook($event->getName(), [
			'location' => $event->getLocation(),
			'coord'    => $event->getCoord(),
			'html'     => $event->getHtml(),
		]);

		$event->setHtml(static::stringOrKeep($data['html'] ?? null, $event->getHtml()));
	}

	/**
	 * Map the RevokeFollowContactEvent to `revoke_follow` hook
	 */
	public static function onRevokeFollowContactEvent(RevokeFollowContactEvent $event): void
	{
		$hook_data = [
			'contact' => $event->getContactArray(),
			'uid'     => $event->getUid(),
			'result'  => $event->getResult(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		if (isset($hook_data['result'])) {
			$event->setResult((bool) $hook_data['result']);
		}
	}

	public static function onPageInfoEvent(PageInfoEvent $event): void
	{
		$event->setDataArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getDataArray()), $event->getDataArray()));
	}

	public static function onSmileyListEvent(SmileyListEvent $event): void
	{
		$data = static::callHook($event->getName(), [
			'texts' => $event->getTexts(),
			'icons' => $event->getIcons(),
		]);

		$event->setTexts(static::arrayOrKeep($data['texts'] ?? null, $event->getTexts()));
		$event->setIcons(static::arrayOrKeep($data['icons'] ?? null, $event->getIcons()));
	}

	/**
	 * Map the StorageConfigEvent to `storage_config` hook
	 */
	public static function onStorageConfigEvent(StorageConfigEvent $event): void
	{
		$hook_data = [
			'name'           => $event->getBackendName(),
			'storage_config' => $event->getConfig(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		if (($hook_data['storage_config'] ?? null) instanceof ICanConfigureStorage) {
			$event->setConfig($hook_data['storage_config']);
		}
	}

	/**
	 * Map the StorageInstanceEvent to `storage_instance` hook
	 */
	public static function onStorageInstanceEvent(StorageInstanceEvent $event): void
	{
		$hook_data = [
			'name'    => $event->getBackendName(),
			'storage' => $event->getStorage(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		if (($hook_data['storage'] ?? null) instanceof ICanReadFromStorage) {
			$event->setStorage($hook_data['storage']);
		}
	}

	public static function onTemplateVarsEvent(TemplateVarsEvent $event): void
	{
		$data = static::callHook($event->getName(), [
			'template' => $event->getTemplate(),
			'vars'     => $event->getVars(),
		]);

		$event->setVars(static::arrayOrKeep($data['vars'] ?? null, $event->getVars()));
	}

	/**
	 * Map the UnfollowContactEvent to `unfollow` hook
	 */
	public static function onUnfollowContactEvent(UnfollowContactEvent $event): void
	{
		$hook_data = [
			'contact' => $event->getContactArray(),
			'uid'     => $event->getUid(),
			'result'  => $event->getResult(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		if (isset($hook_data['result'])) {
			$event->setResult((bool) $hook_data['result']);
		}
	}

	/**
	 * Map the UnblockContactEvent to `unblock` hook
	 */
	public static function onUnblockContactEvent(UnblockContactEvent $event): void
	{
		$hook_data = [
			'contact' => $event->getContactArray(),
			'uid'     => $event->getUid(),
			'result'  => $event->getResult(),
		];

		$hook_data = static::callHook($event->getName(), $hook_data);

		if (isset($hook_data['result'])) {
			$event->setResult((bool) $hook_data['result']);
		}
	}

	/**
	 * Map the UserExportOptionsEvent to `uexport_options` hook
	 */
	public static function onUserExportOptionsEvent(UserExportOptionsEvent $event): void
	{
		$event->setOptionsArray(static::arrayOrKeep(static::callHook($event->getName(), $event->getOptionsArray()), $event->getOptionsArray()));
	}

	public static function onContactPhotoMenuEvent(ContactPhotoMenuEvent $event): void
	{
		$data = static::callHook($event->getName(), [
			'contact' => $event->getContact(),
			'menu'    => $event->getMenu(),
		]);

		$event->setMenu(static::arrayOrKeep($data['menu'] ?? null, $event->getMenu()));
	}

	public static function onJotNetworksEvent(JotNetworksEvent $event): void
	{
		$event->setJotnetsFields(static::arrayOrKeep(static::callHook($event->getName(), $event->getJotnetsFields()), $event->getJotnetsFields()));
	}

	public static function onOcrDetectionEvent(OcrDetectionEvent $event): void
	{
		$hookData = ['img_str' => $event->getImgStr()];

		if ($event->getDescription() !== null) {
			$hookData['description'] = $event->getDescription();
		}

		$data = static::callHook($event->getName(), $hookData);

		if (is_string($data['description'] ?? null)) {
			$event->setDescription($data['description']);
		}
	}

	/**
	 * Map the HeadEvent to `head` hook
	 */
	public static function onHeadEvent(HeadEvent $event): void
	{
		$event->setHtml(static::stringOrKeep(static::callHook($event->getName(), $event->getHtml()), $event->getHtml()));
	}

	/**
	 * Map the FooterEvent to `footer` hook
	 */
	public static function onFooterEvent(FooterEvent $event): void
	{
		$event->setHtml(static::stringOrKeep(static::callHook($event->getName(), $event->getHtml()), $event->getHtml()));
	}

	/**
	 * Map the PageHeaderEvent to `page_header` hook
	 */
	public static function onPageHeaderEvent(PageHeaderEvent $event): void
	{
		$event->setHtml(static::stringOrKeep(static::callHook($event->getName(), $event->getHtml()), $event->getHtml()));
	}

	/**
	 * Map the PageContentTopEvent to `page_content_top` hook
	 */
	public static function onPageContentTopEvent(PageContentTopEvent $event): void
	{
		$event->setHtml(static::stringOrKeep(static::callHook($event->getName(), $event->getHtml()), $event->getHtml()));
	}

	/**
	 * Map the PageEndEvent to `page_end` hook
	 */
	public static function onPageEndEvent(PageEndEvent $event): void
	{
		$event->setHtml(static::stringOrKeep(static::callHook($event->getName(), $event->getHtml()), $event->getHtml()));
	}

	/**
	 * Map the ModHomeContentEvent to `home_content` hook
	 */
	public static function onModHomeContentEvent(ModHomeContentEvent $event): void
	{
		$event->setHtml(static::stringOrKeep(static::callHook($event->getName(), $event->getHtml()), $event->getHtml()));
	}

	/**
	 * Map the ModAboutContentEvent to `about_hook` hook
	 */
	public static function onModAboutContentEvent(ModAboutContentEvent $event): void
	{
		$event->setHtml(static::stringOrKeep(static::callHook($event->getName(), $event->getHtml()), $event->getHtml()));
	}

	/**
	 * Map the ModProfileContentEvent to `profile_advanced` hook
	 */
	public static function onModProfileContentEvent(ModProfileContentEvent $event): void
	{
		$event->setHtml(static::stringOrKeep(static::callHook($event->getName(), $event->getHtml()), $event->getHtml()));
	}

	/**
	 * Map the JotToolEvent to `jot_tool` hook
	 */
	public static function onJotToolEvent(JotToolEvent $event): void
	{
		$event->setHtml(static::stringOrKeep(static::callHook($event->getName(), $event->getHtml()), $event->getHtml()));
	}

	/**
	 * Map the ContactBlockEndEvent to `contact_block_end` hook
	 */
	public static function onContactBlockEndEvent(ContactBlockEndEvent $event): void
	{
		$event->setHtml(static::stringOrKeep(static::callHook($event->getName(), $event->getHtml()), $event->getHtml()));
	}

	public static function onModuleInitEvent(ModuleInitEvent $event): void
	{
		static::callHook($event->getModuleName() . '_mod_init', '');
	}

	public static function onModulePostEvent(ModulePostEvent $event): void
	{
		$event->setPost(
			static::callHook($event->getModuleName() . '_mod_post', $event->getPost()),
		);
	}

	public static function onModuleContentEvent(ModuleContentEvent $event): void
	{
		$arr = ['content' => $event->getContent()];
		$arr = static::callHook($event->getModuleClass() . '_mod_content', $arr);

		// Hook name of the class before the tier namespaces, remove it with static/legacy-class-aliases.php.
		$class    = $event->getModuleClass();
		$oldClass = self::LEGACY_MODULE_CLASSES[$class] ?? null;
		if ($oldClass === null && str_starts_with($class, self::MODULE_NAMESPACE)) {
			$oldClass = self::LEGACY_MODULE_NAMESPACE . substr($class, strlen(self::MODULE_NAMESPACE));
		}
		if ($oldClass !== null) {
			$arr = static::callHook($oldClass . '_mod_content', $arr);
		}

		$event->setContent($arr['content']);
	}

	public static function onModulePostRecipientEvent(ModulePostRecipientEvent $event): void
	{
		$event->setHtml(
			static::callHook($event->getModuleName() . '_post_recipient', $event->getHtml()),
		);
	}

	/**
	 * Returns the value from a hook result if it is an array, otherwise the current value.
	 *
	 * Addons can return anything via the legacy hooks, but the events are typed.
	 *
	 * @param mixed $value
	 */
	private static function arrayOrKeep($value, array $current): array
	{
		return is_array($value) ? $value : $current;
	}

	/**
	 * Returns the value from a hook result if it is a string, otherwise the current value.
	 *
	 * @param mixed $value
	 */
	private static function stringOrKeep($value, string $current): string
	{
		return is_string($value) ? $value : $current;
	}

	/**
	 * Calls the hooks one by one, each with an empty array, and returns what each of them filled in
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function collectHookData(string $eventName): array
	{
		$name    = static::$eventMapper[$eventName] ?? $eventName;
		$results = [];

		foreach (Hook::getByName($name) as $hook) {
			$data = [];
			Hook::callSingle($name, $hook, $data);
			$results[] = $data;
		}

		return $results;
	}

	/**
	 * @param mixed $submit null if the hook didn't set it
	 *
	 * @return string|array<string, ?string>|null
	 */
	private static function toSubmit($submit): string|array|null
	{
		if ($submit === null || is_array($submit)) {
			return $submit;
		}

		return (string) $submit;
	}

	/**
	 * @param int|string|array|object $data
	 *
	 * @return int|string|array|object
	 */
	private static function callHook(string $name, $data)
	{
		// If possible, map the event name to the legacy Hook name
		$name = static::$eventMapper[$name] ?? $name;

		// Little hack to allow mocking the Hook call in tests.
		if (static::$mockedCallHook instanceof \Closure) {
			return (static::$mockedCallHook)->__invoke($name, $data);
		}

		Hook::callAll($name, $data);

		return $data;
	}
}
