<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

/**
 * Old class names from before the tier namespaces (#15981), see static/legacy-class-map.php.
 *
 * @deprecated 2026.11 - use the new class names, see doc/en/developer/upgrade-2026.11.md
 */
spl_autoload_register(static function (string $class): void {
	static $map = null;
	if (!str_starts_with($class, 'Friendica\\')) {
		return;
	}
	$map ??= require __DIR__ . '/legacy-class-map.php';
	if (isset($map[$class])) {
		@trigger_error(sprintf('%s is deprecated, use %s', $class, $map[$class]), E_USER_DEPRECATED);
		class_alias($map[$class], $class);
	}
});

// catch, instanceof and type checks don't autoload, so interfaces and exceptions are aliased right away.
foreach ([
	'Friendica\\AppHelper'                                                                      => 'Friendica\\Base\\App\\AppHelper',
	'Friendica\\Capabilities\\ICanCreateFromTableRow'                                           => 'Friendica\\Base\\Capabilities\\ICanCreateFromTableRow',
	'Friendica\\Capabilities\\ICanCreateResponses'                                              => 'Friendica\\Base\\Capabilities\\ICanCreateResponses',
	'Friendica\\Capabilities\\ICanHandleRequests'                                               => 'Friendica\\Base\\Capabilities\\ICanHandleRequests',
	'Friendica\\Capabilities\\IRequestHandler'                                                  => 'Friendica\\Base\\Capabilities\\IRequestHandler',
	'Friendica\\Contact\\FriendSuggest\\Exception\\FriendSuggestNotFoundException'              => 'Friendica\\Feature\\Relationship\\FriendSuggest\\Exception\\FriendSuggestNotFoundException',
	'Friendica\\Contact\\FriendSuggest\\Exception\\FriendSuggestPersistenceException'           => 'Friendica\\Feature\\Relationship\\FriendSuggest\\Exception\\FriendSuggestPersistenceException',
	'Friendica\\Contact\\Introduction\\Exception\\IntroductionNotFoundException'                => 'Friendica\\Feature\\Relationship\\Introduction\\Exception\\IntroductionNotFoundException',
	'Friendica\\Contact\\Introduction\\Exception\\IntroductionPersistenceException'             => 'Friendica\\Feature\\Relationship\\Introduction\\Exception\\IntroductionPersistenceException',
	'Friendica\\Contact\\LocalRelationship\\Exception\\LocalRelationshipPersistenceException'   => 'Friendica\\Domain\\Contact\\LocalRelationship\\Exception\\LocalRelationshipPersistenceException',
	'Friendica\\Core\\Addon\\AddonHelper'                                                       => 'Friendica\\Base\\Addon\\AddonHelper',
	'Friendica\\Core\\Addon\\Exception\\AddonInvalidConfigFileException'                        => 'Friendica\\Base\\Addon\\Exception\\AddonInvalidConfigFileException',
	'Friendica\\Core\\Addon\\Exception\\InvalidAddonException'                                  => 'Friendica\\Base\\Addon\\Exception\\InvalidAddonException',
	'Friendica\\Core\\Cache\\Capability\\ICanCache'                                             => 'Friendica\\Base\\Cache\\Capability\\ICanCache',
	'Friendica\\Core\\Cache\\Capability\\ICanCacheInMemory'                                     => 'Friendica\\Base\\Cache\\Capability\\ICanCacheInMemory',
	'Friendica\\Core\\Cache\\Exception\\CachePersistenceException'                              => 'Friendica\\Base\\Cache\\Exception\\CachePersistenceException',
	'Friendica\\Core\\Cache\\Exception\\InvalidCacheDriverException'                            => 'Friendica\\Base\\Cache\\Exception\\InvalidCacheDriverException',
	'Friendica\\Core\\Config\\Capability\\IManageConfigValues'                                  => 'Friendica\\Base\\Config\\Capability\\IManageConfigValues',
	'Friendica\\Core\\Config\\Capability\\ISetConfigValuesTransactionally'                      => 'Friendica\\Base\\Config\\Capability\\ISetConfigValuesTransactionally',
	'Friendica\\Core\\Config\\Exception\\ConfigFileException'                                   => 'Friendica\\Base\\Config\\Exception\\ConfigFileException',
	'Friendica\\Core\\Config\\Exception\\ConfigPersistenceException'                            => 'Friendica\\Base\\Config\\Exception\\ConfigPersistenceException',
	'Friendica\\Core\\Container'                                                                => 'Friendica\\Container',
	'Friendica\\Core\\EarlyExitException'                                                       => 'Friendica\\Base\\App\\EarlyExitException',
	'Friendica\\Core\\Event\\NamedEvent'                                                        => 'Friendica\\Base\\Event\\NamedEvent',
	'Friendica\\Core\\Hooks\\Capability\\BehavioralHookType'                                    => 'Friendica\\Base\\Hooks\\Capability\\BehavioralHookType',
	'Friendica\\Core\\Hooks\\Capability\\ICanCreateInstances'                                   => 'Friendica\\Base\\Hooks\\Capability\\ICanCreateInstances',
	'Friendica\\Core\\Hooks\\Capability\\ICanRegisterStrategies'                                => 'Friendica\\Base\\Hooks\\Capability\\ICanRegisterStrategies',
	'Friendica\\Core\\Hooks\\Exceptions\\HookConfigException'                                   => 'Friendica\\Base\\Hooks\\Exceptions\\HookConfigException',
	'Friendica\\Core\\Hooks\\Exceptions\\HookInstanceException'                                 => 'Friendica\\Base\\Hooks\\Exceptions\\HookInstanceException',
	'Friendica\\Core\\Hooks\\Exceptions\\HookRegisterArgumentException'                         => 'Friendica\\Base\\Hooks\\Exceptions\\HookRegisterArgumentException',
	'Friendica\\Core\\KeyValueStorage\\Capability\\IManageKeyValuePairs'                        => 'Friendica\\Base\\KeyValueStorage\\Capability\\IManageKeyValuePairs',
	'Friendica\\Core\\KeyValueStorage\\Exceptions\\KeyValueStoragePersistenceException'         => 'Friendica\\Base\\KeyValueStorage\\Exceptions\\KeyValueStoragePersistenceException',
	'Friendica\\Core\\Lock\\Capability\\ICanLock'                                               => 'Friendica\\Base\\Lock\\Capability\\ICanLock',
	'Friendica\\Core\\Lock\\Exception\\InvalidLockDriverException'                              => 'Friendica\\Base\\Lock\\Exception\\InvalidLockDriverException',
	'Friendica\\Core\\Lock\\Exception\\LockPersistenceException'                                => 'Friendica\\Base\\Lock\\Exception\\LockPersistenceException',
	'Friendica\\Core\\Logger\\Capability\\DefaultContextLogger'                                 => 'Friendica\\Base\\Logger\\Capability\\DefaultContextLogger',
	'Friendica\\Core\\Logger\\Capability\\ICheckLoggerSettings'                                 => 'Friendica\\Base\\Logger\\Capability\\ICheckLoggerSettings',
	'Friendica\\Core\\Logger\\Capability\\IHaveCallIntrospections'                              => 'Friendica\\Base\\Logger\\Capability\\IHaveCallIntrospections',
	'Friendica\\Core\\Logger\\Capability\\LogChannel'                                           => 'Friendica\\Base\\Logger\\Capability\\LogChannel',
	'Friendica\\Core\\Logger\\Exception\\LogLevelException'                                     => 'Friendica\\Base\\Logger\\Exception\\LogLevelException',
	'Friendica\\Core\\Logger\\Exception\\LoggerArgumentException'                               => 'Friendica\\Base\\Logger\\Exception\\LoggerArgumentException',
	'Friendica\\Core\\Logger\\Exception\\LoggerException'                                       => 'Friendica\\Base\\Logger\\Exception\\LoggerException',
	'Friendica\\Core\\Logger\\Exception\\LoggerUnusableException'                               => 'Friendica\\Base\\Logger\\Exception\\LoggerUnusableException',
	'Friendica\\Core\\Logger\\Factory\\LoggerFactory'                                           => 'Friendica\\Base\\Logger\\Factory\\LoggerFactory',
	'Friendica\\Core\\Logger\\Util\\FileSystemUtil'                                             => 'Friendica\\Base\\Logger\\Util\\FileSystemUtil',
	'Friendica\\Core\\PConfig\\Capability\\IManagePersonalConfigValues'                         => 'Friendica\\Base\\PConfig\\Capability\\IManagePersonalConfigValues',
	'Friendica\\Core\\PConfig\\Exception\\PConfigPersistenceException'                          => 'Friendica\\Base\\PConfig\\Exception\\PConfigPersistenceException',
	'Friendica\\Core\\Session\\Capability\\IHandleSessions'                                     => 'Friendica\\Base\\Session\\Capability\\IHandleSessions',
	'Friendica\\Core\\Session\\Capability\\IHandleUserSessions'                                 => 'Friendica\\Base\\Session\\Capability\\IHandleUserSessions',
	'Friendica\\Core\\Storage\\Capability\\ICanConfigureStorage'                                => 'Friendica\\Base\\Storage\\Capability\\ICanConfigureStorage',
	'Friendica\\Core\\Storage\\Capability\\ICanReadFromStorage'                                 => 'Friendica\\Base\\Storage\\Capability\\ICanReadFromStorage',
	'Friendica\\Core\\Storage\\Capability\\ICanWriteToStorage'                                  => 'Friendica\\Base\\Storage\\Capability\\ICanWriteToStorage',
	'Friendica\\Core\\Storage\\Exception\\InvalidClassStorageException'                         => 'Friendica\\Base\\Storage\\Exception\\InvalidClassStorageException',
	'Friendica\\Core\\Storage\\Exception\\ReferenceStorageException'                            => 'Friendica\\Base\\Storage\\Exception\\ReferenceStorageException',
	'Friendica\\Core\\Storage\\Exception\\StorageException'                                     => 'Friendica\\Base\\Storage\\Exception\\StorageException',
	'Friendica\\Core\\Worker\\Exception\\ProcessPersistenceException'                           => 'Friendica\\Base\\Queue\\Exception\\ProcessPersistenceException',
	'Friendica\\Database\\DatabaseException'                                                    => 'Friendica\\Base\\Database\\DatabaseException',
	'Friendica\\Module\\Special\\HTTPException'                                                 => 'Friendica\\Delivery\\Module\\Special\\HTTPException',
	'Friendica\\Navigation\\Notifications\\Exception\\NoMessageException'                       => 'Friendica\\Feature\\Notification\\Exception\\NoMessageException',
	'Friendica\\Navigation\\Notifications\\Exception\\NotificationCreationInterceptedException' => 'Friendica\\Feature\\Notification\\Exception\\NotificationCreationInterceptedException',
	'Friendica\\Navigation\\Notifications\\Exception\\UnexpectedNotificationTypeException'      => 'Friendica\\Feature\\Notification\\Exception\\UnexpectedNotificationTypeException',
	'Friendica\\Network\\HTTPClient\\Capability\\ICanHandleHttpResponses'                       => 'Friendica\\Base\\Network\\HTTPClient\\Capability\\ICanHandleHttpResponses',
	'Friendica\\Network\\HTTPClient\\Capability\\ICanSendHttpRequests'                          => 'Friendica\\Base\\Network\\HTTPClient\\Capability\\ICanSendHttpRequests',
	'Friendica\\Network\\HTTPClient\\Client\\ResponseTooLargeException'                         => 'Friendica\\Base\\Network\\HTTPClient\\Client\\ResponseTooLargeException',
	'Friendica\\Network\\HTTPException'                                                         => 'Friendica\\Base\\Network\\HTTPException',
	'Friendica\\Network\\HTTPException\\AcceptedException'                                      => 'Friendica\\Base\\Network\\HTTPException\\AcceptedException',
	'Friendica\\Network\\HTTPException\\BadGatewayException'                                    => 'Friendica\\Base\\Network\\HTTPException\\BadGatewayException',
	'Friendica\\Network\\HTTPException\\BadRequestException'                                    => 'Friendica\\Base\\Network\\HTTPException\\BadRequestException',
	'Friendica\\Network\\HTTPException\\ConflictException'                                      => 'Friendica\\Base\\Network\\HTTPException\\ConflictException',
	'Friendica\\Network\\HTTPException\\ExpectationFailedException'                             => 'Friendica\\Base\\Network\\HTTPException\\ExpectationFailedException',
	'Friendica\\Network\\HTTPException\\ForbiddenException'                                     => 'Friendica\\Base\\Network\\HTTPException\\ForbiddenException',
	'Friendica\\Network\\HTTPException\\FoundException'                                         => 'Friendica\\Base\\Network\\HTTPException\\FoundException',
	'Friendica\\Network\\HTTPException\\GatewayTimeoutException'                                => 'Friendica\\Base\\Network\\HTTPException\\GatewayTimeoutException',
	'Friendica\\Network\\HTTPException\\GoneException'                                          => 'Friendica\\Base\\Network\\HTTPException\\GoneException',
	'Friendica\\Network\\HTTPException\\ImATeapotException'                                     => 'Friendica\\Base\\Network\\HTTPException\\ImATeapotException',
	'Friendica\\Network\\HTTPException\\InternalServerErrorException'                           => 'Friendica\\Base\\Network\\HTTPException\\InternalServerErrorException',
	'Friendica\\Network\\HTTPException\\LengthRequiredException'                                => 'Friendica\\Base\\Network\\HTTPException\\LengthRequiredException',
	'Friendica\\Network\\HTTPException\\MethodNotAllowedException'                              => 'Friendica\\Base\\Network\\HTTPException\\MethodNotAllowedException',
	'Friendica\\Network\\HTTPException\\MovedPermanentlyException'                              => 'Friendica\\Base\\Network\\HTTPException\\MovedPermanentlyException',
	'Friendica\\Network\\HTTPException\\NoContentException'                                     => 'Friendica\\Base\\Network\\HTTPException\\NoContentException',
	'Friendica\\Network\\HTTPException\\NonAcceptableException'                                 => 'Friendica\\Base\\Network\\HTTPException\\NonAcceptableException',
	'Friendica\\Network\\HTTPException\\NotFoundException'                                      => 'Friendica\\Base\\Network\\HTTPException\\NotFoundException',
	'Friendica\\Network\\HTTPException\\NotImplementedException'                                => 'Friendica\\Base\\Network\\HTTPException\\NotImplementedException',
	'Friendica\\Network\\HTTPException\\NotModifiedException'                                   => 'Friendica\\Base\\Network\\HTTPException\\NotModifiedException',
	'Friendica\\Network\\HTTPException\\OKException'                                            => 'Friendica\\Base\\Network\\HTTPException\\OKException',
	'Friendica\\Network\\HTTPException\\PreconditionFailedException'                            => 'Friendica\\Base\\Network\\HTTPException\\PreconditionFailedException',
	'Friendica\\Network\\HTTPException\\ServiceUnavailableException'                            => 'Friendica\\Base\\Network\\HTTPException\\ServiceUnavailableException',
	'Friendica\\Network\\HTTPException\\TemporaryRedirectException'                             => 'Friendica\\Base\\Network\\HTTPException\\TemporaryRedirectException',
	'Friendica\\Network\\HTTPException\\TooManyRequestsException'                               => 'Friendica\\Base\\Network\\HTTPException\\TooManyRequestsException',
	'Friendica\\Network\\HTTPException\\UnauthorizedException'                                  => 'Friendica\\Base\\Network\\HTTPException\\UnauthorizedException',
	'Friendica\\Network\\HTTPException\\UnprocessableEntityException'                           => 'Friendica\\Base\\Network\\HTTPException\\UnprocessableEntityException',
	'Friendica\\Network\\HTTPException\\UnsupportedMediaTypeException'                          => 'Friendica\\Base\\Network\\HTTPException\\UnsupportedMediaTypeException',
	'Friendica\\Object\\EMail\\IEmail'                                                          => 'Friendica\\Base\\Mailer\\IEmail',
	'Friendica\\Object\\Search\\IResult'                                                        => 'Friendica\\Feature\\Search\\Result\\IResult',
	'Friendica\\Post\\Exception\\InvalidPollException'                                          => 'Friendica\\Domain\\Post\\Exception\\InvalidPollException',
	'Friendica\\Post\\Exception\\InvalidVoteException'                                          => 'Friendica\\Domain\\Post\\Exception\\InvalidVoteException',
	'Friendica\\Post\\Exception\\PollNotFoundException'                                         => 'Friendica\\Domain\\Post\\Exception\\PollNotFoundException',
	'Friendica\\Profile\\ProfileField\\Exception\\ProfileFieldNotFoundException'                => 'Friendica\\Feature\\Profile\\ProfileField\\Exception\\ProfileFieldNotFoundException',
	'Friendica\\Profile\\ProfileField\\Exception\\ProfileFieldPersistenceException'             => 'Friendica\\Feature\\Profile\\ProfileField\\Exception\\ProfileFieldPersistenceException',
	'Friendica\\Profile\\ProfileField\\Exception\\UnexpectedPermissionSetException'             => 'Friendica\\Feature\\Profile\\ProfileField\\Exception\\UnexpectedPermissionSetException',
	'Friendica\\Security\\OAuth1\\OAuthException'                                               => 'Friendica\\Feature\\Auth\\OAuth1\\OAuthException',
	'Friendica\\Security\\PermissionSet\\Exception\\PermissionSetNotFoundException'             => 'Friendica\\Domain\\PermissionSet\\Exception\\PermissionSetNotFoundException',
	'Friendica\\Security\\PermissionSet\\Exception\\PermissionSetPersistenceException'          => 'Friendica\\Domain\\PermissionSet\\Exception\\PermissionSetPersistenceException',
	'Friendica\\Security\\TwoFactor\\Exception\\TrustedBrowserNotFoundException'                => 'Friendica\\Feature\\Auth\\TwoFactor\\Exception\\TrustedBrowserNotFoundException',
	'Friendica\\Security\\TwoFactor\\Exception\\TrustedBrowserPersistenceException'             => 'Friendica\\Feature\\Auth\\TwoFactor\\Exception\\TrustedBrowserPersistenceException',
	'Friendica\\Util\\IPasswordExposedChecker'                                                  => 'Friendica\\Base\\Util\\IPasswordExposedChecker',
] as $old => $new) {
	class_alias($new, $old);
}
