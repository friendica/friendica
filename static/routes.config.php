<?php

/* Copyright (C) 2010-2026, the Friendica project
 * SPDX-FileCopyrightText: 2010-2026 the Friendica project
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Configuration for the default routes in Friendica
 *
 * The syntax is either
 * - 'route' => [ Module::class , [ HTTPMethod(s) ] ]
 * - 'group' => [ 'route' => [ Module::class, [ HTTPMethod(s) ] ]
 *
 * It's possible to create recursive groups
 *
 */

use Friendica\App\Router as R;
use Friendica\Module;

$profileRoutes = [
	''                                                                => [Module\Profile\Index::class,         [R::GET, R::HEAD]],
	'/contacts/common'                                                => [Module\Profile\Common::class,        [R::GET]],
	'/contacts[/{type}]'                                              => [Module\Profile\Contacts::class,      [R::GET]],
	'/circles/{circle_id:\d+}/download'                               => [Module\Profile\CircleExport::class,  [R::GET]],
	'/{filter:activities|media|original|posts|quotes|reshares|votes}' => [Module\Profile\Posts::class, [R::GET]],
	'/photos'                                                         => [Module\Profile\Photos::class,        [R::GET, R::POST]],
	'/profile'                                                        => [Module\Profile\Profile::class,       [R::GET]],
	'/remote_follow'                                                  => [Module\Profile\RemoteFollow::class,  [R::GET, R::POST]],
	'/restricted'                                                     => [Module\Profile\Restricted::class,    [R::GET         ]],
	'/schedule'                                                       => [Module\Profile\Schedule::class,      [R::GET, R::POST]],
	'/conversations[/{category}[/{date1}[/{date2}]]]'                 => [Module\Profile\Conversations::class, [R::GET, R::HEAD]],
];

// Only available for https://domain.tld/~username
$themeRoutes = [
	'/post/{guid}'                            => [Module\Profile\ThemePage::class, [R::GET]],
	'/tagged/{tag}'                           => [Module\Profile\ThemePage::class, [R::GET]],
	'/day/{year:\d{4}}/{month:\d+}/{day:\d+}' => [Module\Profile\ThemePage::class, [R::GET]],
];

$apiRoutes = [
	'/account' => [
		'/verify_credentials[.{extension:json|xml|rss|atom}]'   => [Module\Api\Twitter\Account\VerifyCredentials::class,  [R::GET         ]],
		'/rate_limit_status[.{extension:json|xml|rss|atom}]'    => [Module\Api\Twitter\Account\RateLimitStatus::class,    [R::GET         ]],
		'/update_profile[.{extension:json|xml|rss|atom}]'       => [Module\Api\Twitter\Account\UpdateProfile::class,      [        R::POST]],
		'/update_profile_image[.{extension:json|xml|rss|atom}]' => [Module\Api\Twitter\Account\UpdateProfileImage::class, [        R::POST]],
	],

	'/blocks/ids[.{extension:json|xml|rss|atom}]'                 => [Module\Api\Twitter\Blocks\Ids::class,               [R::GET         ]],
	'/blocks/list[.{extension:json|xml|rss|atom}]'                => [Module\Api\Twitter\Blocks\Lists::class,             [R::GET         ]],
	'/conversation/show[.{extension:json|xml|rss|atom}]'          => [Module\Api\GNUSocial\Statusnet\Conversation::class, [R::GET         ]],
	'/conversation/show/{id:\d+}[.{extension:json|xml|rss|atom}]' => [Module\Api\GNUSocial\Statusnet\Conversation::class, [R::GET         ]],
	'/direct_messages'                                            => [
		'/all[.{extension:json|xml|rss|atom}]'          => [Module\Api\Twitter\DirectMessages\All::class,          [R::GET         ]],
		'/conversation[.{extension:json|xml|rss|atom}]' => [Module\Api\Twitter\DirectMessages\Conversation::class, [R::GET         ]],
		'/destroy[.{extension:json|xml|rss|atom}]'      => [Module\Api\Twitter\DirectMessages\Destroy::class,      [        R::POST]],
		'/new[.{extension:json|xml|rss|atom}]'          => [Module\Api\Twitter\DirectMessages\NewDM::class,        [        R::POST]],
		'/sent[.{extension:json|xml|rss|atom}]'         => [Module\Api\Twitter\DirectMessages\Sent::class,         [R::GET         ]],
	],
	'/direct_messages[.{extension:json|xml|rss|atom}]' => [Module\Api\Twitter\DirectMessages\Inbox::class,     [R::GET, R::POST]],

	'/externalprofile/show[.{extension:json|xml|rss|atom}]' => [Module\Api\Twitter\Users\Show::class,               [R::GET         ]],
	'/favorites/create[.{extension:json|xml|rss|atom}]'     => [Module\Api\Twitter\Favorites\Create::class,         [        R::POST]],
	'/favorites/destroy[.{extension:json|xml|rss|atom}]'    => [Module\Api\Twitter\Favorites\Destroy::class,        [        R::POST]],
	'/favorites[.{extension:json|xml|rss|atom}]'            => [Module\Api\Twitter\Favorites::class,                [R::GET         ]],
	'/followers/ids[.{extension:json|xml|rss|atom}]'        => [Module\Api\Twitter\Followers\Ids::class,            [R::GET         ]],
	'/followers/list[.{extension:json|xml|rss|atom}]'       => [Module\Api\Twitter\Followers\Lists::class,          [R::GET         ]],
	'/friends/ids[.{extension:json|xml|rss|atom}]'          => [Module\Api\Twitter\Friends\Ids::class,              [R::GET         ]],
	'/friends/list[.{extension:json|xml|rss|atom}]'         => [Module\Api\Twitter\Friends\Lists::class,            [R::GET         ]],
	'/friendships/destroy[.{extension:json|xml|rss|atom}]'  => [Module\Api\Twitter\Friendships\Destroy::class,      [        R::POST]],
	'/friendships/incoming[.{extension:json|xml|rss|atom}]' => [Module\Api\Twitter\Friendships\Incoming::class,     [R::GET         ]],
	'/friendships/show[.{extension:json|xml|rss|atom}]'     => [Module\Api\Twitter\Friendships\Show::class,         [R::GET         ]],

	'/friendica' => [
		'/activity/{verb:attendmaybe|attendno|attendyes|dislike|like|unattendmaybe|unattendno|unattendyes|undislike|unlike}[.{extension:json|xml|rss|atom}]' => [Module\Api\Friendica\Activity::class, [        R::POST]],

		'/statuses/{id:\d+}/dislike'                               => [Module\Api\Friendica\Statuses\Dislike::class,       [        R::POST]],
		'/statuses/{id:\d+}/disliked_by'                           => [Module\Api\Friendica\Statuses\DislikedBy::class,    [R::GET         ]],
		'/statuses/{id:\d+}/undislike'                             => [Module\Api\Friendica\Statuses\Undislike::class,     [        R::POST]],
		'/notification/seen[.{extension:json|xml|rss|atom}]'       => [Module\Api\Friendica\Notification\Seen::class,      [        R::POST]],
		'/notification[.{extension:json|xml|rss|atom}]'            => [Module\Api\Friendica\Notification::class,           [R::GET         ]],
		'/notifications[.{extension:json|xml|rss|atom}]'           => [Module\Api\Friendica\Notification::class,           [R::GET         ]],
		'/direct_messages_setseen[.{extension:json|xml|rss|atom}]' => [Module\Api\Friendica\DirectMessages\Setseen::class, [        R::POST]],
		'/direct_messages_search[.{extension:json|xml|rss|atom}]'  => [Module\Api\Friendica\DirectMessages\Search::class,  [R::GET         ]],
		'/events[.{extension:json|xml|rss|atom}]'                  => [Module\Api\Friendica\Events\Index::class,           [R::GET         ]],
		'/event_create[.{extension:json|xml|rss|atom}]'            => [Module\Api\Friendica\Events\Create::class,          [        R::POST]],
		'/event_delete[.{extension:json|xml|rss|atom}]'            => [Module\Api\Friendica\Events\Delete::class,          [        R::POST]],
		'/circle_show[.{extension:json|xml|rss|atom}]'             => [Module\Api\Friendica\Circle\Show::class,            [R::GET         ]],
		'/circle_create[.{extension:json|xml|rss|atom}]'           => [Module\Api\Friendica\Circle\Create::class,          [        R::POST]],
		'/circle_delete[.{extension:json|xml|rss|atom}]'           => [Module\Api\Friendica\Circle\Delete::class,          [        R::POST]],
		'/circle_update[.{extension:json|xml|rss|atom}]'           => [Module\Api\Friendica\Circle\Update::class,          [        R::POST]],

		// @deprecated Keep for Backward compatibility
		'/group_show[.{extension:json|xml|rss|atom}]'   => [Module\Api\Friendica\Circle\Show::class,            [R::GET         ]],
		'/group_create[.{extension:json|xml|rss|atom}]' => [Module\Api\Friendica\Circle\Create::class,          [        R::POST]],
		'/group_delete[.{extension:json|xml|rss|atom}]' => [Module\Api\Friendica\Circle\Delete::class,          [        R::POST]],
		'/group_update[.{extension:json|xml|rss|atom}]' => [Module\Api\Friendica\Circle\Update::class,          [        R::POST]],

		'/profile/show[.{extension:json|xml|rss|atom}]'      => [Module\Api\Friendica\Profile\Show::class,           [R::GET         ]],
		'/photoalbums[.{extension:json|xml|rss|atom}]'       => [Module\Api\Friendica\Photoalbum\Index::class,       [R::GET         ]],
		'/photoalbum[.{extension:json|xml|rss|atom}]'        => [Module\Api\Friendica\Photoalbum\Show::class,        [R::GET         ]],
		'/photoalbum/delete[.{extension:json|xml|rss|atom}]' => [Module\Api\Friendica\Photoalbum\Delete::class,      [        R::POST]],
		'/photoalbum/update[.{extension:json|xml|rss|atom}]' => [Module\Api\Friendica\Photoalbum\Update::class,      [        R::POST]],
		'/photos/list[.{extension:json|xml|rss|atom}]'       => [Module\Api\Friendica\Photo\Lists::class,            [R::GET         ]],
		'/photo/create[.{extension:json|xml|rss|atom}]'      => [Module\Api\Friendica\Photo\Create::class,           [        R::POST]],
		'/photo/delete[.{extension:json|xml|rss|atom}]'      => [Module\Api\Friendica\Photo\Delete::class,           [        R::POST]],
		'/photo/update[.{extension:json|xml|rss|atom}]'      => [Module\Api\Friendica\Photo\Update::class,           [        R::POST]],
		'/photo[.{extension:json|xml|rss|atom}]'             => [Module\Api\Friendica\Photo::class,                  [R::GET         ]],
		'/attach/delete[.{extension:json|xml|rss|atom}]'     => [Module\Api\Friendica\Attach\Delete::class,          [        R::POST]],
	],

	'/gnusocial/config[.{extension:json|xml|rss|atom}]'  => [Module\Api\GNUSocial\GNUSocial\Config::class,  [R::GET         ]],
	'/gnusocial/version[.{extension:json|xml|rss|atom}]' => [Module\Api\GNUSocial\GNUSocial\Version::class, [R::GET         ]],
	'/help/test[.{extension:json|xml|rss|atom}]'         => [Module\Api\GNUSocial\Help\Test::class,         [R::GET         ]],

	'/lists' => [
		'/create[.{extension:json|xml|rss|atom}]'        => [Module\Api\Twitter\Lists\Create::class,    [        R::POST]],
		'/destroy[.{extension:json|xml|rss|atom}]'       => [Module\Api\Twitter\Lists\Destroy::class,   [        R::POST]],
		'/list[.{extension:json|xml|rss|atom}]'          => [Module\Api\Twitter\Lists\Lists::class,     [R::GET         ]],
		'/ownerships[.{extension:json|xml|rss|atom}]'    => [Module\Api\Twitter\Lists\Ownership::class, [R::GET         ]],
		'/statuses[.{extension:json|xml|rss|atom}]'      => [Module\Api\Twitter\Lists\Statuses::class,  [R::GET         ]],
		'/subscriptions[.{extension:json|xml|rss|atom}]' => [Module\Api\Twitter\Lists\Lists::class,     [R::GET         ]],
		'/update[.{extension:json|xml|rss|atom}]'        => [Module\Api\Twitter\Lists\Update::class,    [        R::POST]],
	],

	'/media/upload[.{extension:json|xml|rss|atom}]'                    => [Module\Api\Twitter\Media\Upload::class,             [        R::POST]],
	'/media/metadata/create[.{extension:json|xml|rss|atom}]'           => [Module\Api\Twitter\Media\Metadata\Create::class,    [        R::POST]],
	'/saved_searches/list[.{extension:json|xml|rss|atom}]'             => [Module\Api\Twitter\SavedSearches::class,            [R::GET         ]],
	'/search/tweets[.{extension:json|xml|rss|atom}]'                   => [Module\Api\Twitter\Search\Tweets::class,            [R::GET         ]],
	'/search[.{extension:json|xml|rss|atom}]'                          => [Module\Api\Twitter\Search\Tweets::class,            [R::GET         ]],
	'/statusnet/config[.{extension:json|xml|rss|atom}]'                => [Module\Api\GNUSocial\GNUSocial\Config::class,       [R::GET         ]],
	'/statusnet/conversation[.{extension:json|xml|rss|atom}]'          => [Module\Api\GNUSocial\Statusnet\Conversation::class, [R::GET         ]],
	'/statusnet/conversation/{id:\d+}[.{extension:json|xml|rss|atom}]' => [Module\Api\GNUSocial\Statusnet\Conversation::class, [R::GET         ]],
	'/statusnet/version[.{extension:json|xml|rss|atom}]'               => [Module\Api\GNUSocial\GNUSocial\Version::class,      [R::GET         ]],

	'/statuses' => [
		'/destroy[.{extension:json|xml|rss|atom}]'                => [Module\Api\Twitter\Statuses\Destroy::class,               [        R::POST]],
		'/destroy/{id:\d+}[.{extension:json|xml|rss|atom}]'       => [Module\Api\Twitter\Statuses\Destroy::class,               [        R::POST]],
		'/followers[.{extension:json|xml|rss|atom}]'              => [Module\Api\Twitter\Followers\Lists::class,                [R::GET         ]],
		'/friends[.{extension:json|xml|rss|atom}]'                => [Module\Api\Twitter\Friends\Lists::class,                  [R::GET         ]],
		'/friends_timeline[.{extension:json|xml|rss|atom}]'       => [Module\Api\Twitter\Statuses\HomeTimeline::class,          [R::GET         ]],
		'/home_timeline[.{extension:json|xml|rss|atom}]'          => [Module\Api\Twitter\Statuses\HomeTimeline::class,          [R::GET         ]],
		'/mediap[.{extension:json|xml|rss|atom}]'                 => [Module\Api\Twitter\Statuses\Update::class,                [        R::POST]],
		'/mentions[.{extension:json|xml|rss|atom}]'               => [Module\Api\Twitter\Statuses\Mentions::class,              [R::GET         ]],
		'/mentions_timeline[.{extension:json|xml|rss|atom}]'      => [Module\Api\Twitter\Statuses\Mentions::class,              [R::GET         ]],
		'/networkpublic_timeline[.{extension:json|xml|rss|atom}]' => [Module\Api\Twitter\Statuses\NetworkPublicTimeline::class, [R::GET         ]],
		'/public_timeline[.{extension:json|xml|rss|atom}]'        => [Module\Api\Twitter\Statuses\PublicTimeline::class,        [R::GET         ]],
		'/replies[.{extension:json|xml|rss|atom}]'                => [Module\Api\Twitter\Statuses\Mentions::class,              [R::GET         ]],
		'/retweet[.{extension:json|xml|rss|atom}]'                => [Module\Api\Twitter\Statuses\Retweet::class,               [        R::POST]],
		'/retweet/{id:\d+}[.{extension:json|xml|rss|atom}]'       => [Module\Api\Twitter\Statuses\Retweet::class,               [        R::POST]],
		'/show[.{extension:json|xml|rss|atom}]'                   => [Module\Api\Twitter\Statuses\Show::class,                  [R::GET         ]],
		'/show/{id:\d+}[.{extension:json|xml|rss|atom}]'          => [Module\Api\Twitter\Statuses\Show::class,                  [R::GET         ]],
		'/update[.{extension:json|xml|rss|atom}]'                 => [Module\Api\Twitter\Statuses\Update::class,                [        R::POST]],
		'/update_with_media[.{extension:json|xml|rss|atom}]'      => [Module\Api\Twitter\Statuses\Update::class,                [        R::POST]],
		'/user_timeline[.{extension:json|xml|rss|atom}]'          => [Module\Api\Twitter\Statuses\UserTimeline::class,          [R::GET         ]],
	],

	'/users' => [
		'/lookup[.{extension:json|xml|rss|atom}]'        => [Module\Api\Twitter\Users\Lookup::class, [R::GET         ]],
		'/search[.{extension:json|xml|rss|atom}]'        => [Module\Api\Twitter\Users\Search::class, [R::GET         ]],
		'/show[.{extension:json|xml|rss|atom}]'          => [Module\Api\Twitter\Users\Show::class,   [R::GET         ]],
		'/show/{id:\d+}[.{extension:json|xml|rss|atom}]' => [Module\Api\Twitter\Users\Show::class,   [R::GET         ]],
	],
	'/whoami' => [Module\ActivityPub\Whoami::class, [R::GET         ]],
];

return [
	'/' => [Module\Home::class, [R::GET]],

	'/.well-known' => [
		'/nodeinfo'                   => [Module\WellKnown\NodeInfo::class,                 [R::GET]],
		'/oauth-authorization-server' => [Module\WellKnown\OAuthAuthorizationServer::class, [R::GET]],
		'/security.txt'               => [Module\WellKnown\SecurityTxt::class,              [R::GET]],
		'/webfinger'                  => [Module\Xrd::class,                                [R::GET]],
		'/x-nodeinfo2'                => [Module\NodeInfo210::class,                        [R::GET]],
		'/x-social-relay'             => [Module\WellKnown\XSocialRelay::class,             [R::GET]],
	],

	'/2fa' => [
		'[/]'       => [Module\Security\TwoFactor\Verify::class,   [R::GET, R::POST]],
		'/recovery' => [Module\Security\TwoFactor\Recovery::class, [R::GET, R::POST]],
		'/trust'    => [Module\Security\TwoFactor\Trust::class,    [R::GET, R::POST]],
		'/signout'  => [Module\Security\TwoFactor\SignOut::class,  [R::GET, R::POST]],
	],

	'/api' => [
		''     => $apiRoutes,
		'/1.1' => $apiRoutes,
		'/v1'  => [
			'/accounts'                                              => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::POST]], // not supported
			'/accounts/{id:\d+}'                                     => [Module\Api\Mastodon\Accounts::class,                     [R::GET         ]],
			'/accounts/{id:\d+}/statuses'                            => [Module\Api\Mastodon\Accounts\Statuses::class,            [R::GET         ]],
			'/accounts/{id:\d+}/collections'                         => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/accounts/{id:\d+}/in_collections'                      => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/accounts/{id:\d+}/featured_tags'                       => [Module\Api\Mastodon\Accounts\FeaturedTags::class,        [R::GET         ]], // Dummy, not supported
			'/accounts/{id:\d+}/followers'                           => [Module\Api\Mastodon\Accounts\Followers::class,           [R::GET         ]],
			'/accounts/{id:\d+}/following'                           => [Module\Api\Mastodon\Accounts\Following::class,           [R::GET         ]],
			'/accounts/{id:\d+}/lists'                               => [Module\Api\Mastodon\Accounts\Lists::class,               [R::GET         ]],
			'/accounts/{id:\d+}/identity_proofs'                     => [Module\Api\Mastodon\Accounts\IdentityProofs::class,      [R::GET         ]], // Dummy, not supported
			'/accounts/{id:\d+}/follow'                              => [Module\Api\Mastodon\Accounts\Follow::class,              [        R::POST]],
			'/accounts/{id:\d+}/unfollow'                            => [Module\Api\Mastodon\Accounts\Unfollow::class,            [        R::POST]],
			'/accounts/{id:\d+}/block'                               => [Module\Api\Mastodon\Accounts\Block::class,               [        R::POST]],
			'/accounts/{id:\d+}/unblock'                             => [Module\Api\Mastodon\Accounts\Unblock::class,             [        R::POST]],
			'/accounts/{id:\d+}/mute'                                => [Module\Api\Mastodon\Accounts\Mute::class,                [        R::POST]],
			'/accounts/{id:\d+}/unmute'                              => [Module\Api\Mastodon\Accounts\Unmute::class,              [        R::POST]],
			'/accounts/{id:\d+}/pin'                                 => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/accounts/{id:\d+}/unpin'                               => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/accounts/{id:\d+}/endorsements'                        => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/accounts/{id:\d+}/endorse'                             => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/accounts/{id:\d+}/unendorse'                           => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/accounts/{id:\d+}/note'                                => [Module\Api\Mastodon\Accounts\Note::class,                [        R::POST]],
			'/accounts/{id:\d+}/remove_from_followers'               => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/accounts/familiar_followers'                           => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/accounts/lookup'                                       => [Module\Api\Mastodon\Accounts\Lookup::class,              [R::GET         ]],
			'/accounts/relationships'                                => [Module\Api\Mastodon\Accounts\Relationships::class,       [R::GET         ]],
			'/accounts/search'                                       => [Module\Api\Mastodon\Accounts\Search::class,              [R::GET         ]],
			'/accounts/update_credentials'                           => [Module\Api\Mastodon\Accounts\UpdateCredentials::class,   [R::PATCH       ]],
			'/accounts/verify_credentials'                           => [Module\Api\Mastodon\Accounts\VerifyCredentials::class,   [R::GET         ]],
			'/accounts/{name}'                                       => [Module\Api\Mastodon\Accounts::class,                     [R::GET         ]],
			'/admin/accounts/{id:\d+}'                               => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::DELETE]], // not supported
			'/admin/accounts/{id:\d+}/{action}'                      => [Module\Api\Mastodon\Admin\Accounts::class,               [        R::POST]],
			'/admin/canonical_email_blocks'                          => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::POST]], // not supported
			'/admin/canonical_email_blocks/test'                     => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/admin/canonical_email_blocks/{id:\d+}'                 => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::DELETE]], // not supported
			'/admin/dimensions'                                      => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/admin/domain_allows'                                   => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::POST]], // not supported
			'/admin/domain_allows/{id:\d+}'                          => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::DELETE]], // not supported
			'/admin/domain_blocks'                                   => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::POST]], // not supported
			'/admin/domain_blocks/{id:\d+}'                          => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::PUT, R::DELETE]], // not supported
			'/admin/email_domain_blocks'                             => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::POST]], // not supported
			'/admin/email_domain_blocks/{id:\d+}'                    => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::DELETE]], // not supported
			'/admin/ip_blocks'                                       => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::POST]], // not supported
			'/admin/ip_blocks/{id:\d+}'                              => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::PUT, R::DELETE]], // not supported
			'/admin/measures'                                        => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/admin/retention'                                       => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/admin/trends/links'                                    => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/admin/trends/statuses'                                 => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/admin/trends/tags'                                     => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/admin/reports'                                         => [Module\Api\Mastodon\Admin\Reports::class,                [R::GET         ]],
			'/admin/reports/{id:\d+}'                                => [Module\Api\Mastodon\Admin\Reports::class,                [R::GET, R::PUT ]],
			'/admin/reports/{id:\d+}/{action}'                       => [Module\Api\Mastodon\Admin\Reports::class,                [        R::POST]],
			'/announcements'                                         => [Module\Api\Mastodon\Announcements::class,                [R::GET         ]], // Dummy, not supported
			'/announcements/{id:\d+}/dismiss'                        => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/announcements/{id:\d+}/reactions/{name}'               => [Module\Api\Mastodon\Unimplemented::class,                [R::PUT, R::DELETE]], // not supported
			'/annual_reports'                                        => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/annual_reports/{year:\d+}'                             => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/annual_reports/{year:\d+}/state'                       => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/annual_reports/{year:\d+}/read'                        => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/annual_reports/{year:\d+}/generate'                    => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/apps'                                                  => [Module\Api\Mastodon\Apps::class,                         [        R::POST]],
			'/apps/verify_credentials'                               => [Module\Api\Mastodon\Apps\VerifyCredentials::class,       [R::GET         ]],
			'/blocks'                                                => [Module\Api\Mastodon\Blocks::class,                       [R::GET         ]],
			'/bookmarks'                                             => [Module\Api\Mastodon\Bookmarks::class,                    [R::GET         ]],
			'/collections'                                           => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/collections/{id:\d+}'                                  => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::PATCH, R::DELETE]], // not supported
			'/collections/{collection_id:\d+}/items'                 => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/collections/{collection_id:\d+}/items/{id:\d+}'        => [Module\Api\Mastodon\Unimplemented::class,                [R::DELETE      ]], // not supported
			'/collections/{collection_id:\d+}/items/{id:\d+}/revoke' => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/conversations'                                         => [Module\Api\Mastodon\Conversations::class,                [R::GET         ]],
			'/conversations/{id:\d+}'                                => [Module\Api\Mastodon\Conversations::class,                [R::DELETE      ]],
			'/conversations/{id:\d+}/read'                           => [Module\Api\Mastodon\Conversations\Read::class,           [R::POST        ]],
			'/custom_emojis'                                         => [Module\Api\Mastodon\CustomEmojis::class,                 [R::GET         ]],
			'/domain_blocks'                                         => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::POST, R::DELETE]], // not supported
			'/directory'                                             => [Module\Api\Mastodon\Directory::class,                    [R::GET         ]],
			'/emails/confirmations'                                  => [Module\Api\Mastodon\Unimplemented::class,                [R::POST        ]], // not supported
			'/endorsements'                                          => [Module\Api\Mastodon\Endorsements::class,                 [R::GET         ]], // Dummy, not supported
			'/favourites'                                            => [Module\Api\Mastodon\Favourited::class,                   [R::GET         ]],
			'/featured_tags'                                         => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::POST]], // not supported
			'/featured_tags/{id:\d+}'                                => [Module\Api\Mastodon\Unimplemented::class,                [R::DELETE      ]], // not supported
			'/featured_tags/suggestions'                             => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/filters/{id:\d+}'                                      => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::POST, R::PUT, R::DELETE]], // not supported
			'/follow_requests'                                       => [Module\Api\Mastodon\FollowRequests::class,               [R::GET         ]],
			'/follow_requests/{id:\d+}/{action}'                     => [Module\Api\Mastodon\FollowRequests::class,               [        R::POST]],
			'/followed_tags'                                         => [Module\Api\Mastodon\FollowedTags::class,                 [R::GET         ]],
			'/instance'                                              => [Module\Api\Mastodon\Instance::class,                     [R::GET         ]],
			'/instance/activity'                                     => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // @todo
			'/instance/domain_blocks'                                => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // @todo
			'/instance/extended_description'                         => [Module\Api\Mastodon\Instance\ExtendedDescription::class, [R::GET         ]],
			'/instance/peers'                                        => [Module\Api\Mastodon\Instance\Peers::class,               [R::GET         ]],
			'/instance/privacy_policy'                               => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/instance/rules'                                        => [Module\Api\Mastodon\Instance\Rules::class,               [R::GET         ]],
			'/instance/terms_of_service'                             => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/instance/terms_of_service/{date}'                      => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/instance/translation_languages'                        => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/lists'                                                 => [Module\Api\Mastodon\Lists::class,                        [R::GET, R::POST]],
			'/lists/{id:\d+}'                                        => [Module\Api\Mastodon\Lists::class,                        [R::GET, R::PUT, R::DELETE]],
			'/lists/{id:\d+}/accounts'                               => [Module\Api\Mastodon\Lists\Accounts::class,               [R::GET, R::POST, R::DELETE]],
			'/markers'                                               => [Module\Api\Mastodon\Markers::class,                      [R::GET, R::POST]],
			'/media/{id}'                                            => [Module\Api\Mastodon\Media::class,                        [R::GET, R::PUT, R::DELETE]],
			'/mutes'                                                 => [Module\Api\Mastodon\Mutes::class,                        [R::GET         ]],
			'/notifications'                                         => [Module\Api\Mastodon\Notifications::class,                [R::GET         ]],
			'/notifications/{id:\d+}'                                => [Module\Api\Mastodon\Notifications::class,                [R::GET         ]],
			'/notifications/clear'                                   => [Module\Api\Mastodon\Notifications\Clear::class,          [        R::POST]],
			'/notifications/{id:\d+}/dismiss'                        => [Module\Api\Mastodon\Notifications\Dismiss::class,        [        R::POST]],
			'/notifications/dismiss'                                 => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/notifications/requests'                                => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/notifications/requests/merged'                         => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/notifications/requests/accept'                         => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/notifications/requests/dismiss'                        => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/notifications/requests/{id:\d+}'                       => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/notifications/requests/{id:\d+}/accept'                => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/notifications/requests/{id:\d+}/dismiss'               => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/notifications/unread_count'                            => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/pleroma/statuses/{id:\d+}/reactions'                   => [Module\Api\Mastodon\Statuses\Reactions::class,           [R::GET         ]],
			'/pleroma/statuses/{id:\d+}/reactions/{emoji}'           => [Module\Api\Mastodon\Statuses\Reactions::class,           [R::GET, R::PUT, R::DELETE]],
			'/polls/{id:\d+}'                                        => [Module\Api\Mastodon\Polls::class,                        [R::GET         ]],
			'/polls/{id:\d+}/votes'                                  => [Module\Api\Mastodon\Polls\Votes::class,                  [        R::POST]],
			'/preferences'                                           => [Module\Api\Mastodon\Preferences::class,                  [R::GET         ]],
			'/profile'                                               => [Module\Api\Mastodon\Unimplemented::class,                [R::GET, R::PATCH]], // not supported
			'/profile/avatar'                                        => [Module\Api\Mastodon\Unimplemented::class,                [R::DELETE      ]], // not supported
			'/profile/header'                                        => [Module\Api\Mastodon\Unimplemented::class,                [R::DELETE      ]], // not supported
			'/push/subscription'                                     => [Module\Api\Mastodon\PushSubscription::class,             [R::GET, R::POST, R::PUT, R::DELETE]],
			'/reports'                                               => [Module\Api\Mastodon\Reports::class,                      [        R::POST]],
			'/scheduled_statuses'                                    => [Module\Api\Mastodon\ScheduledStatuses::class,            [R::GET         ]],
			'/scheduled_statuses/{id:\d+}'                           => [Module\Api\Mastodon\ScheduledStatuses::class,            [R::GET, R::PUT, R::DELETE]],
			'/statuses'                                              => [Module\Api\Mastodon\Statuses::class,                     [R::GET, R::POST]],
			'/statuses/{id:\d+}'                                     => [Module\Api\Mastodon\Statuses::class,                     [R::GET, R::PUT, R::DELETE]],
			'/statuses/{id:\d+}/card'                                => [Module\Api\Mastodon\Statuses\Card::class,                [R::GET         ]],
			'/statuses/{id:\d+}/context'                             => [Module\Api\Mastodon\Statuses\Context::class,             [R::GET         ]],
			'/statuses/{id:\d+}/{action:react|unreact}/{emoji}'      => [Module\Api\Mastodon\Statuses\Reactions::class,           [        R::POST]],
			'/statuses/{id:\d+}/reblogged_by'                        => [Module\Api\Mastodon\Statuses\RebloggedBy::class,         [R::GET         ]],
			'/statuses/{id:\d+}/favourited_by'                       => [Module\Api\Mastodon\Statuses\FavouritedBy::class,        [R::GET         ]],
			'/statuses/{id:\d+}/quotes'                              => [Module\Api\Mastodon\Statuses\Quotes::class,              [R::GET         ]],
			'/statuses/{id:\d+}/favourite'                           => [Module\Api\Mastodon\Statuses\Favourite::class,           [        R::POST]],
			'/statuses/{id:\d+}/unfavourite'                         => [Module\Api\Mastodon\Statuses\Unfavourite::class,         [        R::POST]],
			'/statuses/{id:\d+}/reblog'                              => [Module\Api\Mastodon\Statuses\Reblog::class,              [        R::POST]],
			'/statuses/{id:\d+}/unreblog'                            => [Module\Api\Mastodon\Statuses\Unreblog::class,            [        R::POST]],
			'/statuses/{id:\d+}/bookmark'                            => [Module\Api\Mastodon\Statuses\Bookmark::class,            [        R::POST]],
			'/statuses/{id:\d+}/unbookmark'                          => [Module\Api\Mastodon\Statuses\Unbookmark::class,          [        R::POST]],
			'/statuses/{id:\d+}/mute'                                => [Module\Api\Mastodon\Statuses\Mute::class,                [        R::POST]],
			'/statuses/{id:\d+}/unmute'                              => [Module\Api\Mastodon\Statuses\Unmute::class,              [        R::POST]],
			'/statuses/{id:\d+}/pin'                                 => [Module\Api\Mastodon\Statuses\Pin::class,                 [        R::POST]],
			'/statuses/{id:\d+}/unpin'                               => [Module\Api\Mastodon\Statuses\Unpin::class,               [        R::POST]],
			'/statuses/{id:\d+}/history'                             => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/statuses/{id:\d+}/source'                              => [Module\Api\Mastodon\Statuses\Source::class,              [R::GET         ]],
			'/streaming'                                             => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/streaming/direct'                                      => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/streaming/hashtag'                                     => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/streaming/hashtag/local'                               => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/streaming/health'                                      => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/streaming/list'                                        => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/streaming/public'                                      => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/streaming/public/local'                                => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/streaming/public/remote'                               => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/streaming/user'                                        => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/streaming/user/notification'                           => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not implemented
			'/suggestions/{id:\d+}'                                  => [Module\Api\Mastodon\Unimplemented::class,                [R::DELETE      ]], // not implemented
			'/tags/{hashtag}'                                        => [Module\Api\Mastodon\Tags::class,                         [R::GET         ]],
			'/tags/{hashtag}/feature'                                => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/tags/{hashtag}/follow'                                 => [Module\Api\Mastodon\Tags\Follow::class,                  [        R::POST]],
			'/tags/{hashtag}/unfeature'                              => [Module\Api\Mastodon\Unimplemented::class,                [        R::POST]], // not supported
			'/tags/{hashtag}/unfollow'                               => [Module\Api\Mastodon\Tags\Unfollow::class,                [        R::POST]],
			'/timelines/direct'                                      => [Module\Api\Mastodon\Timelines\Direct::class,             [R::GET         ]],
			'/timelines/home'                                        => [Module\Api\Mastodon\Timelines\Home::class,               [R::GET         ]],
			'/timelines/link'                                        => [Module\Api\Mastodon\Unimplemented::class,                [R::GET         ]], // not supported
			'/timelines/list/{id}'                                   => [Module\Api\Mastodon\Timelines\ListTimeline::class,       [R::GET         ]],
			'/timelines/public'                                      => [Module\Api\Mastodon\Timelines\PublicTimeline::class  ,   [R::GET         ]],
			'/timelines/tag/{hashtag}'                               => [Module\Api\Mastodon\Timelines\Tag::class,                [R::GET         ]],
			'/trends'                                                => [Module\Api\Mastodon\Trends\Tags::class,                  [R::GET         ]],
			'/trends/links'                                          => [Module\Api\Mastodon\Trends\Links::class,                 [R::GET         ]],
			'/trends/statuses'                                       => [Module\Api\Mastodon\Trends\Statuses::class,              [R::GET         ]],
			'/trends/tags'                                           => [Module\Api\Mastodon\Trends\Tags::class,                  [R::GET         ]],
		],
		'/v2' => [
			'/instance'                           => [Module\Api\Mastodon\InstanceV2::class,    [R::GET         ]],
			'/filters/{id:\d+}'                   => [Module\Api\Mastodon\Unimplemented::class, [R::GET, R::PUT, R::DELETE]], // not supported
			'/filters/{filter_id:\d+}/keywords'   => [Module\Api\Mastodon\Unimplemented::class, [R::GET, R::POST]], // not supported
			'/filters/keywords/{id:\d+}'          => [Module\Api\Mastodon\Unimplemented::class, [R::GET, R::PUT, R::DELETE]], // not supported
			'/filters/{filter_id:\d+}/statuses'   => [Module\Api\Mastodon\Unimplemented::class, [R::GET, R::POST]], // not supported
			'/filters/statuses/{id:\d+}'          => [Module\Api\Mastodon\Unimplemented::class, [R::GET, R::DELETE]], // not supported
			'/notifications'                      => [Module\Api\Mastodon\Unimplemented::class, [R::GET         ]], // not supported
			'/notifications/policy'               => [Module\Api\Mastodon\Unimplemented::class, [R::GET, R::PATCH]], // not supported
			'/notifications/unread_count'         => [Module\Api\Mastodon\Unimplemented::class, [R::GET         ]], // not supported
			'/notifications/{group_key}'          => [Module\Api\Mastodon\Unimplemented::class, [R::GET         ]], // not supported
			'/notifications/{group_key}/accounts' => [Module\Api\Mastodon\Unimplemented::class, [R::GET         ]], // not supported
			'/notifications/{group_key}/dismiss'  => [Module\Api\Mastodon\Unimplemented::class, [        R::POST]], // not supported
		],
		'/v{version:\d+}' => [
			'/admin/accounts' => [Module\Api\Mastodon\Unimplemented::class, [R::GET         ]], // not supported
			'/filters'        => [Module\Api\Mastodon\Filters::class,       [R::GET, R::POST]], // Dummy, not supported
			'/media'          => [Module\Api\Mastodon\Media::class,         [        R::POST]],
			'/search'         => [Module\Api\Mastodon\Search::class,        [R::GET         ]],
			'/suggestions'    => [Module\Api\Mastodon\Suggestions::class,   [R::GET         ]],
		],
		'/meta'   => [Module\Api\Mastodon\Unimplemented::class, [R::POST        ]], // not supported
		'/oembed' => [Module\Api\Mastodon\Unimplemented::class, [R::GET         ]],
		'/proofs' => [Module\Api\Mastodon\Proofs::class,        [R::GET         ]], // Dummy, not supported
	],

	'/about[/more]' => [Module\About::class, [R::GET]],

	'/admin' => [
		'[/]' => [Module\Admin\Summary::class, [R::GET]],

		'/addons'         => [Module\Admin\Addons\Index::class,   [R::GET, R::POST]],
		'/addons/{addon}' => [Module\Admin\Addons\Details::class, [R::GET, R::POST]],

		'/dbsync[/{action}[/{update:\d+}]]' => [Module\Admin\DBSync::class, [R::GET, R::POST]],

		'/features'              => [Module\Admin\Features::class,   [R::GET, R::POST]],
		'/federation'            => [Module\Admin\Federation\Index::class,    [R::GET]],
		'/federation/{platform}' => [Module\Admin\Federation\Platform::class, [R::GET]],

		'/logs/view' => [Module\Admin\Logs\View::class,     [R::GET]],
		'/logs'      => [Module\Admin\Logs\Settings::class, [R::GET, R::POST]],

		'/phpinfo' => [Module\Admin\PhpInfo::class, [R::GET]],

		'/roles' => [Module\Admin\Roles::class, [R::GET, R::POST]],

		'/queue[/{status}]' => [Module\Admin\Queue::class, [R::GET]],

		'/site' => [Module\Admin\Site::class, [R::GET, R::POST]],

		'/storage'        => [Module\Admin\Storage::class, [R::GET, R::POST]],
		'/storage/{name}' => [Module\Admin\Storage::class, [        R::POST]],

		'/themes'               => [Module\Admin\Themes\Index::class,   [R::GET, R::POST]],
		'/themes/{theme}'       => [Module\Admin\Themes\Details::class, [R::GET, R::POST]],
		'/themes/{theme}/embed' => [Module\Admin\Themes\Embed::class,   [R::GET, R::POST]],

		'/tos' => [Module\Admin\Tos::class, [R::GET, R::POST]],
	],
	'/amcd'              => [Module\AccountManagementControlDocument::class, [R::GET]],
	'/acctlink'          => [Module\Acctlink::class,     [R::GET]],
	'/apps'              => [Module\Apps::class,         [R::GET]],
	'/attach/{item:\d+}' => [Module\Attach::class,       [R::GET]],

	// Mastodon route used by Fedifind to follow people who set their Webfinger address in their Twitter bio
	'/authorize_interaction' => [Module\Contact\Follow::class, [R::GET, R::POST]],

	'/babel'    => [Module\Debug\Babel::class,  [R::GET, R::POST]],
	'/debug/ap' => [Module\Debug\ActivityPubConversion::class,  [R::GET, R::POST]],

	'/blocklist/domain/download' => [Module\Blocklist\Domain\Download::class, [R::GET]],

	'/bookmarklet' => [Module\Bookmarklet::class,  [R::GET]],
	'/share'       => [Module\Bookmarklet::class,  [R::GET]],

	'/calendar' => [
		'[/]'                                           => [Module\Calendar\Show::class,       [R::GET         ]],
		'/show/{nickname}'                              => [Module\Calendar\Show::class,       [R::GET         ]],
		'/export/{nickname}[/{format:csv|ical}]'        => [Module\Calendar\Export::class,     [R::GET         ]],
		'/api/{action:ignore|unignore|delete}/{id:\d+}' => [Module\Calendar\Event\API::class,  [         R::POST]],
		'/api/{action:create}'                          => [Module\Calendar\Event\API::class,  [        R::POST]],
		'/api/get[/{nickname}]'                         => [Module\Calendar\Event\Get::class,  [R::GET         ]],
		'/api/view'                                     => [Module\Calendar\View::class,       [        R::POST]],
		'/event/show/{id:\d+}'                          => [Module\Calendar\Event\Show::class, [R::GET         ]],
		'/event/show/{nickname}/{id:\d+}'               => [Module\Calendar\Event\Show::class, [R::GET         ]],
		'/event/{mode:new}'                             => [Module\Calendar\Event\Form::class, [R::GET         ]],
		'/event/{mode:edit|copy}/{id:\d+}'              => [Module\Calendar\Event\Form::class, [R::GET         ]],
	],

	'/channel[/{content}]'   => [Module\Conversation\Channel::class,   [R::GET]],
	'/community[/{content}]' => [Module\Conversation\Community::class, [R::GET]],

	'/compose[/{type}]' => [Module\Item\Compose::class, [R::GET, R::POST]],

	'/contact' => [
		'[/]'          => [Module\Contact::class,                [R::GET]],
		'/{id:\d+}[/]' => [Module\Contact\Profile::class,        [R::GET, R::POST]],

		'/{id:\d+}/{action:block|ignore|collapse|update|updateprofile|fetchoutbox|fetchallposts}' => [Module\Contact\Profile::class,        [R::GET]],

		'/{id:\d+}/activities'        => [Module\Contact\Activities::class,     [R::GET]],
		'/{id:\d+}/advanced'          => [Module\Contact\Advanced::class,       [R::GET, R::POST]],
		'/{id:\d+}/conversations'     => [Module\Contact\Conversations::class,  [R::GET]],
		'/{id:\d+}/contacts[/{type}]' => [Module\Contact\Contacts::class,       [R::GET]],
		'/{id:\d+}/listens'           => [Module\Contact\Listens::class,        [R::GET]],
		'/{id:\d+}/media'             => [Module\Contact\Media::class,          [R::GET]],
		'/{id:\d+}/original'          => [Module\Contact\Original::class,       [R::GET]],
		'/{id:\d+}/posts'             => [Module\Contact\Posts::class,          [R::GET]],
		'/{id:\d+}/quotes'            => [Module\Contact\Quotes::class,         [R::GET]],
		'/{id:\d+}/reshares'          => [Module\Contact\Reshares::class,       [R::GET]],
		'/{id:\d+}/revoke'            => [Module\Contact\Revoke::class,         [R::GET, R::POST]],
		'/archived'                   => [Module\Contact::class,                [R::GET]],
		'/batch'                      => [Module\Contact::class,                [R::GET, R::POST]],
		'/blocked'                    => [Module\Contact::class,                [R::GET]],
		'/follow'                     => [Module\Contact\Follow::class,         [R::GET, R::POST]],
		'/hidden'                     => [Module\Contact::class,                [R::GET]],
		'/hovercard'                  => [Module\Contact\Hovercard::class,      [R::GET]],
		'/ignored'                    => [Module\Contact::class,                [R::GET]],
		'/collapsed'                  => [Module\Contact::class,                [R::GET]],
		'/match'                      => [Module\Contact\MatchInterests::class, [R::GET]],
		'/pending'                    => [Module\Contact::class,                [R::GET]],
		'/redir/{id:\d+}'             => [Module\Contact\Redir::class,          [R::GET]],
		'/suggestions'                => [Module\Contact\Suggestions::class,    [R::GET]],
		'/unfollow'                   => [Module\Contact\Unfollow::class,       [R::GET, R::POST]],
	],

	'/credits'                  => [Module\Credits::class,          [R::GET]],
	'/deck'                     => [Module\Deck::class,             [R::GET]],
	'/delegation'               => [Module\User\Delegation::class,  [R::GET, R::POST]],
	'/dfrn_notify[/{nickname}]' => [Module\DFRN\Notify::class,      [        R::POST]],
	'/dfrn_poll/{nickname}'     => [Module\Feed::class,            [R::GET]],
	'/dirfind'                  => [Module\Search\Directory::class, [R::GET]],
	'/directory'                => [Module\Directory::class,        [R::GET]],

	'/display/{guid}'                                                 => [Module\Item\Display::class, [R::GET]],
	'/display/{guid}/{type:reshares|quotes|likes|dislikes|reactions}' => [Module\Item\Interactions::class, [R::GET]],
	'/display/feed-item/{uri-id}[.atom]'                              => [Module\Item\Feed::class,    [R::GET]],
	'/display/feed-item/{uri-id}/{mode:conversation}[.atom]'          => [Module\Item\Feed::class,    [R::GET]],

	'/featured/{nickname}' => [Module\ActivityPub\Featured::class, [R::GET]],

	'/feed/{nickname}[/{type:posts|comments|replies|activity}]' => [Module\Feed::class, [R::GET]],

	'/feeds'               => [Module\Feeds::class,      [R::GET, R::POST]],
	'/feeds/feed/{id:\d+}' => [Module\Feeds\Feed::class, [R::GET, R::POST]],
	'/feeds/seen/{id:\d+}' => [Module\Feeds\Seen::class, [R::POST]],
	'/feeds/{host}'        => [Module\Feeds::class,      [R::GET, R::POST]],

	'/feedtest' => [Module\Debug\Feed::class, [R::GET]],

	'/fetch' => [
		'/post/{guid}'           => [Module\Diaspora\Fetch::class, [R::GET]],
		'/status_message/{guid}' => [Module\Diaspora\Fetch::class, [R::GET]],
		'/reshare/{guid}'        => [Module\Diaspora\Fetch::class, [R::GET]],
	],
	'/filed'                     => [Module\Search\Filed::class,          [R::GET]],
	'/filer[/{id:\d+}]'          => [Module\Filer\SaveTag::class,         [R::GET, R::POST]],
	'/filerm/{id:\d+}'           => [Module\Filer\RemoveTag::class,       [        R::POST]],
	'/follow_confirm'            => [Module\FollowConfirm::class,         [R::POST]],
	'/followers/{nickname}'      => [Module\ActivityPub\Followers::class, [R::GET]],
	'/following/{nickname}'      => [Module\ActivityPub\Following::class, [R::GET]],
	'/friendica[/{format:json}]' => [Module\Friendica::class,        [R::GET]],
	'/friendica/inbox'           => [Module\ActivityPub\Inbox::class,     [R::GET, R::POST]],
	'/friendica/outbox'          => [Module\ActivityPub\Outbox::class,    [R::GET]],

	'/fsuggest/{contact:\d+}' => [Module\FriendSuggest::class,  [R::GET, R::POST]],

	'/circle' => [
		'[/]'                                              => [Module\Circle::class, [R::GET, R::POST]],
		'/{circle:\d+}'                                    => [Module\Circle::class, [R::GET, R::POST]],
		'/none'                                            => [Module\Circle::class, [R::GET, R::POST]],
		'/new'                                             => [Module\Circle::class, [R::GET, R::POST]],
		'/drop/{circle:\d+}'                               => [Module\Circle::class, [R::GET, R::POST]],
		'/markread/{circle:\d+}'                           => [Module\Circle::class, [R::GET, R::POST]],
		'/{circle:\d+}/{contact:\d+}'                      => [Module\Circle::class, [R::GET, R::POST]],
		'/{circle:\d+}/{command:add|remove}/{contact:\d+}' => [Module\Circle::class, [R::GET, R::POST]],
	],
	'/circles'  => [Module\Circles::class,         [R::GET]],
	'/channels' => [Module\Channels::class,        [R::GET]],
	'/folders'  => [
		'[/]'     => [Module\Folders::class,         [R::GET]],
		'/remove' => [Module\Folders\Remove::class, [R::GET]],
		'/rename' => [Module\Folders\Rename::class, [R::GET, R::POST]],
	],
	'/group/{id}'                   => [Module\Group::class,            [R::GET, R::POST]],
	'/groups'                       => [Module\Groups::class,           [R::GET, R::POST]],
	'/groups/discover[/{gsid:\d+}]' => [Module\Groups\Discover::class, [R::GET]],
	'/groups/{host}'                => [Module\Groups::class,           [R::GET, R::POST]],

	'/hashtag'                    => [Module\Hashtag::class,           [R::GET]],
	'/help[/{doc:.+}]'            => [Module\Help::class,              [R::GET]],
	'/home'                       => [Module\Home::class,              [R::GET]],
	'/hcard/{profile}[/{action}]' => [Module\HCard::class,             [R::GET]],
	'/inbox[/{nickname}]'         => [Module\ActivityPub\Inbox::class, [R::GET, R::POST]],
	'/invite'                     => [Module\Invite::class,            [R::GET, R::POST]],

	'/install' => [
		'[/]'          => [Module\Install::class, [R::GET, R::POST]],
		'/testrewrite' => [Module\Install::class, [R::GET]],
	],

	'/item/language' => [Module\Item\Language::class, [R::POST]],
	'/item/seen'     => [Module\Item\Seen::class,     [R::POST]],

	'/item/{id:\d+}' => [
		'/activity/{verb}' => [Module\Item\Activity::class,    [        R::POST]],
		'/comment'         => [Module\Item\Comment::class,     [R::GET         ]],
		'/comments'        => [Module\Item\Comments::class,    [R::GET         ]],
		'/follow'          => [Module\Item\Follow::class,      [        R::POST]],
		'/complete'        => [Module\Item\Complete::class,    [        R::POST]],
		'/ignore'          => [Module\Item\Ignore::class,      [        R::POST]],
		'/language'        => [Module\Item\Language::class,    [R::GET]],
		'/node'            => [Module\Item\Node::class,        [R::GET         ]],
		'/pin'             => [Module\Item\Pin::class,         [        R::POST]],
		'/searchtext'      => [Module\Item\Searchtext::class,  [R::GET]],
		'/star'            => [Module\Item\Star::class,        [        R::POST]],
		'/vote'            => [Module\Item\Vote::class,        [        R::POST]],
	],

	'/localtime'             => [Module\Debug\Localtime::class, [R::GET, R::POST]],
	'/login'                 => [Module\Security\Login::class,  [R::GET, R::POST]],
	'/login/code'            => [Module\Security\LoginCode::class, [R::GET, R::POST]],
	'/logout'                => [Module\Security\Logout::class, [R::GET, R::POST]],
	'/lostpass'              => [Module\LostPass::class, [R::GET, R::POST]],
	'/lostpass/{token}'      => [Module\Security\ResetPassword::class, [R::GET, R::POST]],
	'/magic'                 => [Module\Magic::class,           [R::GET]],
	'/manifest'              => [Module\Manifest::class,        [R::GET]],
	'/manifest.json'         => [Module\Manifest::class,        [R::GET]],
	'/friendica.webmanifest' => [Module\Manifest::class,     [R::GET]],

	'/media' => [
		'/attachment/browser'      => [Module\Media\Attachment\Browser::class, [R::GET]],
		'/attachment/upload'       => [Module\Media\Attachment\Upload::class,  [       R::POST]],
		'/photo/browser[/{album}]' => [Module\Media\Photo\Browser::class,      [R::GET]],
		'/photo/upload'            => [Module\Media\Photo\Upload::class,       [       R::POST]],
		'/player/{id:\d+}'         => [Module\Media\Player::class,             [R::GET]],
		'/stream/{id:\d+}'         => [Module\Media\Stream::class,             [R::GET]],
	],

	'/moderation' => [
		'[/]' => [Module\Moderation\Summary::class, [R::GET]],

		'/blocklist/contact'        => [Module\Moderation\Blocklist\Contact::class,         [R::GET, R::POST]],
		'/blocklist/contact/export' => [Module\Moderation\Blocklist\Contact\Export::class,  [R::GET]],
		'/blocklist/contact/import' => [Module\Moderation\Blocklist\Contact\Import::class,  [R::GET, R::POST]],
		'/blocklist/server'         => [Module\Moderation\Blocklist\Server\Index::class,    [R::GET, R::POST]],
		'/blocklist/server/add'     => [Module\Moderation\Blocklist\Server\Add::class,      [R::GET, R::POST]],
		'/blocklist/server/import'  => [Module\Moderation\Blocklist\Server\Import::class,   [R::GET, R::POST]],

		'/item/delete'          => [Module\Moderation\Item\Delete::class, [R::GET, R::POST]],
		'/item/source[/{guid}]' => [Module\Moderation\Item\Source::class, [R::GET, R::POST]],

		'/report/create' => [Module\Moderation\Report\Create::class, [R::GET, R::POST]],
		'/reports'       => [Module\Moderation\Reports::class, [R::GET, R::POST]],

		'/users[/{action}/{uid}]'         => [Module\Moderation\Users\Index::class,   [R::GET, R::POST]],
		'/users/active[/{action}/{uid}]'  => [Module\Moderation\Users\Active::class,  [R::GET, R::POST]],
		'/users/pending[/{action}/{uid}]' => [Module\Moderation\Users\Pending::class, [R::GET, R::POST]],
		'/users/blocked[/{action}/{uid}]' => [Module\Moderation\Users\Blocked::class, [R::GET, R::POST]],
		'/users/deleted'                  => [Module\Moderation\Users\Deleted::class, [R::GET         ]],
		'/users/create'                   => [Module\Moderation\Users\Create::class,  [R::GET, R::POST]],
	],
	'/newmember'         => [Module\Welcome::class,         [R::GET]],
	'/nodeinfo/1.0'      => [Module\NodeInfo110::class,     [R::GET]],
	'/nodeinfo/2.0'      => [Module\NodeInfo120::class,     [R::GET]],
	'/nodeinfo/2.0.json' => [Module\NodeInfo120::class,     [R::GET]],
	'/nodeinfo/2.1'      => [Module\NodeInfo121::class,     [R::GET]],
	'/nodeinfo/2.2'      => [Module\NodeInfo122::class,     [R::GET]],
	'/nocircle'          => [Module\Circle::class,          [R::GET]],

	'/noscrape' => [
		'/{nick}'         => [Module\NoScrape::class, [R::GET]],
		'/{profile}/view' => [Module\NoScrape::class, [R::GET]],
	],

	'/notes' => [Module\Profile\Notes::class,         [R::GET, R::POST]],

	'/notifications' => [
		'/network[/json]'              => [Module\Notifications\Notifications::class, [R::GET, R::POST]],
		'/system[/json]'               => [Module\Notifications\Notifications::class, [R::GET, R::POST]],
		'/personal[/json]'             => [Module\Notifications\Notifications::class, [R::GET, R::POST]],
		'/home[/json]'                 => [Module\Notifications\Notifications::class, [R::GET, R::POST]],
		'/stream'                      => [Module\Notifications\Stream::class,        [R::GET]],
		'/intros[/json]'               => [Module\Notifications\Introductions::class, [R::GET, R::POST]],
		'/intros/all[/json]'           => [Module\Notifications\Introductions::class, [R::GET, R::POST]],
		'/intros/{contact:\d+}[/json]' => [Module\Notifications\Introductions::class, [R::GET, R::POST]],
	],

	'/notification' => [
		'[/]'       => [Module\Notifications\Notification::class, [R::GET]],
		'/mark/all' => [Module\Notifications\Notification::class, [R::POST]],
		'/{id:\d+}' => [Module\Notifications\Notification::class, [R::GET, R::POST]],
	],

	'/notify/{notify_id:\d+}' => [Module\Notifications\Notification::class, [R::GET]],

	'/oauth' => [
		'/acknowledge' => [Module\OAuth\Acknowledge::class, [R::GET, R::POST]],
		'/authorize'   => [Module\OAuth\Authorize::class,   [R::GET]],
		'/revoke'      => [Module\OAuth\Revoke::class,      [R::POST]],
		'/token'       => [Module\OAuth\Token::class,       [R::POST]],
		'/userinfo'    => [Module\Api\Mastodon\Unimplemented::class, [R::GET]], // not supported
	],

	'/objects/{guid}' => [
		'[/]'                           => [Module\ActivityPub\Objects::class,            [R::GET]],
		'/quote_authorization/{remote}' => [Module\ActivityPub\QuoteAuthorization::class, [R::GET]],
		'/{activity}'                   => [Module\ActivityPub\Objects::class,            [R::GET]],
	],

	'/outbox/{nickname}' => [Module\ActivityPub\Outbox::class, [R::GET, R::POST]],
	'/owa'               => [Module\Owa::class,                [R::GET]],
	'/openid'            => [Module\Security\OpenID::class,    [R::GET]],
	'/opensearch'        => [Module\OpenSearch::class,         [R::GET]],

	'/parseurl'                           => [Module\ParseUrl::class,          [R::GET]],
	'/permission/tooltip/{type}/{id:\d+}' => [Module\Privacy\PermissionTooltip::class, [R::GET]],

	'/photo' => [
		'/{size:thumb_small|scaled_full}_{name}'                   => [Module\Photo::class, [R::GET]],
		'/{name}'                                                  => [Module\Photo::class, [R::GET]],
		'/{type}/{id:\d+}'                                         => [Module\Photo::class, [R::GET]],
		'/{type:contact|header}/{guid}'                            => [Module\Photo::class, [R::GET]],
		'/{type}/{nickname_ext}'                                   => [Module\Photo::class, [R::GET]],
		'/{type:contact|header}/{customsize:\d+}/{contact_id:\d+}' => [Module\Photo::class, [R::GET]],
		'/{type:contact|header}/{customsize:\d+}/{guid}'           => [Module\Photo::class, [R::GET]],
		'/{type}/{customsize:\d+}/{id:\d+}'                        => [Module\Photo::class, [R::GET]],
		'/{type}/{customsize:\d+}/{nickname_ext}'                  => [Module\Photo::class, [R::GET]],
	],

	'/photos/{nickname}' => [
		'/album/{album}/download' => [Module\Photo\AlbumDownload::class, [R::GET]],
	],

	'/ping' => [Module\Notifications\Ping::class, [R::GET]],

	'/post' => [
		'/{post_id}/edit'                    => [Module\Post\Edit::class,       [R::GET         ]],
		'/{post_id}/share'                   => [Module\Post\Share::class,      [R::GET         ]],
		'/{item_id}/tag/add'                 => [Module\Post\Tag\Add::class,    [        R::POST]],
		'/{item_id}/tag/remove[/{tag_name}]' => [Module\Post\Tag\Remove::class, [R::GET, R::POST]],
	],

	'/pretheme' => [Module\ThemeDetails::class, [R::GET]],
	'/probe'    => [Module\Debug\Probe::class,  [R::GET]],

	'/profile/{nickname}' => $profileRoutes,
	'/u/{nickname}'       => $profileRoutes,
	'/~{nickname}'        => $themeRoutes + $profileRoutes,

	'/poco' => [Module\User\PortableContacts::class,    [R::GET         ]],

	'/search' => [
		'[/]'           => [Module\Search\Index::class,     [R::GET         ]],
		'/acl'          => [Module\Search\Acl::class,       [R::GET, R::POST]],
		'/saved'        => [Module\Search\SavedList::class, [R::GET         ]],
		'/saved/add'    => [Module\Search\Saved::class,     [        R::POST]],
		'/saved/remove' => [Module\Search\Saved::class,     [        R::POST]],
		'/user/tags'    => [Module\Search\Tags::class,      [        R::POST]],
	],

	'/receive' => [
		'/{type:public}'       => [Module\Diaspora\Receive::class, [        R::POST]],
		'/{type:users}/{guid}' => [Module\Diaspora\Receive::class, [        R::POST]],
	],

	'/remote_follow/{nickname}' => [Module\Profile\RemoteFollow::class,  [R::GET, R::POST]],

	'/security' => [
		'/password_too_long' => [Module\Security\PasswordTooLong::class, [R::GET, R::POST]],
	],

	'/settings' => [
		'/server' => [
			'[/]'                  => [Module\Settings\Server\Index::class,  [R::GET, R::POST]],
			'/{gsid:\d+}/{action}' => [Module\Settings\Server\Action::class, [R::GET, R::POST]],
		],
		'[/]'      => [Module\Settings\Account::class,               [R::GET, R::POST]],
		'/account' => [
			'[/]'     => [Module\Settings\Account::class,               [R::GET, R::POST]],
			'/{open}' => [Module\Settings\Account::class,               [R::GET, R::POST]],
		],
		'/addons[/{addon}]'                => [Module\Settings\Addons::class,           [R::GET, R::POST]],
		'/attachments'                     => [Module\Settings\Attachments::class,      [R::GET, R::POST]],
		'/channels'                        => [Module\Settings\Channels::class,         [R::GET, R::POST]],
		'/connectors[/{connector}]'        => [Module\Settings\Connectors::class,       [R::GET, R::POST]],
		'/delegation[/{action}/{user_id}]' => [Module\Settings\Delegation::class,       [R::GET, R::POST]],
		'/display'                         => [Module\Settings\Display::class,          [R::GET, R::POST]],
		'/features'                        => [Module\Settings\Features::class,         [R::GET, R::POST]],
		'/importcontacts'                  => [Module\Settings\ContactImport::class,    [R::GET, R::POST]],
		'/oauth'                           => [Module\Settings\OAuth::class,            [R::GET, R::POST]],
		'/profile'                         => [
			'[/]'                => [Module\Settings\Profile\Index::class,       [R::GET, R::POST]],
			'/photo[/new]'       => [Module\Settings\Profile\Photo\Index::class, [R::GET, R::POST]],
			'/photo/crop/{guid}' => [Module\Settings\Profile\Photo\Crop::class,  [R::GET, R::POST]],
			'/theme'             => [Module\Settings\Profile\Theme::class,       [R::GET, R::POST]],
		],
		'/removeme'     => [Module\Settings\RemoveMe::class,              [R::GET, R::POST]],
		'/trustedhosts' => [
			'[/]'  => [Module\Settings\TrustedHosts\Index::class, [R::GET, R::POST]],
			'/add' => [Module\Settings\TrustedHosts\Add::class,   [        R::POST]],
		],
		'/userexport[/{action}]' => [Module\Settings\UserExport::class,            [R::GET         ]],
		'/2fa'                   => [
			'[/]'           => [Module\Settings\TwoFactor\Index::class,       [R::GET, R::POST]],
			'/recovery'     => [Module\Settings\TwoFactor\Recovery::class,    [R::GET, R::POST]],
			'/app_specific' => [Module\Settings\TwoFactor\AppSpecific::class, [R::GET, R::POST]],
			'/verify'       => [Module\Settings\TwoFactor\Verify::class,      [R::GET, R::POST]],
			'/trusted'      => [Module\Settings\TwoFactor\Trusted::class,     [R::GET, R::POST]],
		],
	],

	'/stats'         => [Module\Stats::class, [R::GET]],
	'/stats/caching' => [Module\StatsCaching::class, [R::GET]],

	'/network' => [
		'[/{content}]'                                                     => [Module\Conversation\Network::class, [R::GET]],
		'/archive/{from:\d\d\d\d\-\d\d\-\d\d}[/{to:\d\d\d\d\-\d\d\-\d\d}]' => [Module\Conversation\Network::class, [R::GET]],
		'/circle/{circle_id:\d+}'                                          => [Module\Conversation\Network::class, [R::GET]],
	],

	'/randprof'        => [Module\RandomProfile::class,         [R::GET]],
	'/register'        => [Module\Register::class,              [R::GET, R::POST]],
	'/robots.txt'      => [Module\RobotsTxt::class,             [R::GET]],
	'/rsd.xml'         => [Module\ReallySimpleDiscovery::class, [R::GET]],
	'/smilies[/json]'  => [Module\Smilies::class,               [R::GET]],
	'/statistics.json' => [Module\Statistics::class,            [R::GET]],
	'/toggle_mobile'   => [Module\ToggleMobile::class,          [R::GET]],
	'/tos'             => [Module\Tos::class,                   [R::GET]],

	'/ping_network' => [
		'[/]'                                                              => [Module\Ping\Network::class, [R::GET]],
		'/archive/{from:\d\d\d\d\-\d\d\-\d\d}[/{to:\d\d\d\d\-\d\d\-\d\d}]' => [Module\Ping\Network::class, [R::GET]],
		'/group/{contact_id:\d+}'                                          => [Module\Ping\Network::class, [R::GET]],
		'/circle/{circle_id:\d+}'                                          => [Module\Ping\Network::class, [R::GET]],
	],

	'/ping_contact/{id:\d+}/conversations' => [Module\Ping\Contact::class,       [R::GET]],
	'/ping_notifications[/]'               => [Module\Ping\Notifications::class, [R::GET]],
	'/ping_search[/]'                      => [Module\Ping\Search::class,        [R::GET]],

	'/update_channel[/{content}]'   => [Module\Update\Channel::class,        [R::GET]],
	'/update_community[/{content}]' => [Module\Update\Community::class,      [R::GET]],

	'/update_contact/{id:\d+}/conversations' => [Module\Update\Contact::class, [R::GET]],

	'/update_display' => [Module\Update\Display::class, [R::GET]],

	'/update_network' => [
		'[/]'                                                              => [Module\Update\Network::class, [R::GET]],
		'/archive/{from:\d\d\d\d\-\d\d\-\d\d}[/{to:\d\d\d\d\-\d\d\-\d\d}]' => [Module\Update\Network::class, [R::GET]],
		'/group/{contact_id:\d+}'                                          => [Module\Update\Network::class, [R::GET]],
		'/circle/{circle_id:\d+}'                                          => [Module\Update\Network::class, [R::GET]],
	],

	'/update_notes'            => [Module\Update\Notes::class,         [R::GET]],
	'/update_notifications[/]' => [Module\Update\Notifications::class, [R::GET]],
	'/update_profile'          => [Module\Update\Profile::class,       [R::GET]],
	'/update_search[/]'        => [Module\Update\Search::class,        [R::GET]],

	'/user/import' => [Module\User\Import::class,           [R::GET, R::POST]],

	'/videos'                       => [Module\Videos::class,           [R::GET, R::POST]],
	'/videos/channel/{id}'          => [Module\Videos\Channel::class,  [R::GET, R::POST]],
	'/videos/discover[/{gsid:\d+}]' => [Module\Videos\Discover::class, [R::GET]],
	'/videos/{host}'                => [Module\Videos::class,           [R::GET, R::POST]],

	'/view/theme/{theme}/style.pcss' => [Module\Theme::class,                 [R::GET]],
	'/viewsrc/{item:\d+}'            => [Module\Debug\ItemBody::class,        [R::GET]],
	'/webfinger'                     => [Module\Debug\WebFinger::class,       [R::GET]],
	'/xrd'                           => [Module\Xrd::class,                   [R::GET]],
];
