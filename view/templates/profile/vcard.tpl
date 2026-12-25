{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="vcard h-card">

	<div class="tool">
		<div class="fn p-name" dir="auto">{{$profile.name}}</div>
	</div>
	{{if $profile.addr}}<div class="p-addr">{{$profile.addr}}</div>{{/if}}
	{{if $moved_to}}<p class="moved-to">{{$moved_to_label}} <a href="{{$moved_to}}" rel="noopener noreferrer">{{$moved_to}}</a></p>{{/if}}

	{{if $is_admin}}<div class="badge badge-admin"><i class="ri ri-medal-2-fill" aria-hidden="true"></i> {{$admin_title}}</div>{{/if}}
	{{if $is_mod}}<div class="badge badge-mod"><i class="ri ri-shield-user-line" aria-hidden="true"></i> {{$moderator_title}}</div>{{/if}}

	<div id="profile-photo-wrapper">
		<a class="vcard-anchor" href="{{$picture_dest_url}}" style="position: relative;">
			<img class="photo u-photo" src="{{$profile.photo}}" alt="{{$profile.name}}">
			{{if $change_profile_picture_text }}
				<div id="change-profile-picture">{{$change_profile_picture_text}}</div>
			{{/if}}
		</a>
	</div>

			{{if $account_type == 1 }}
				{{$acct_icon = "ri-building-4-line"}}
			{{else if $account_type == 2}}
				{{$acct_icon = "ri-newspaper-line"}}
			{{else if $account_type == 3 && $page_flags == 2}}
				{{$acct_icon = "ri-team-line"}}
			{{else if $account_type == 3 && $page_flags == 6}}
				{{$acct_icon = "ri-group-3-line"}}
			{{else if $account_type == 3 && $page_flags == 5}}
				{{$acct_icon = "ri-spy-line"}}
			{{else if $account_type == 4}}
				{{$acct_icon = "ri-broadcast-line"}}
			{{else}}
				{{$acct_icon = ''}}
			{{/if}}
			{{if $account_type_name}}<div class="account-type" data-acct="{{$account_type}}" data-flag="{{$page_flags}}">(<i class="ri {{$acct_icon}}" aria-hidden="true"></i> {{$account_type_name}})</div>{{/if}}

	{{if $profile.network_link}}<dl class="network"><dt class="network-label">{{$network}}</dt><dd class="x-network">{{$profile.network_link nofilter}}</dd></dl>{{/if}}
	{{if $is_owner }}
		<div class="edit-profile-link-wrapper">
			<a class="btn btn-primary edit-profile-link" href="{{$edit_profile_link.url}}">
				<i class="fa fa-pencil" aria-hidden="true"></i>
				{{$edit_profile_link.text}}
			</a>
		</div>
	{{/if}}
	{{if $location}}
		<dl class="location" dir="auto">
			<dt class="location-label">{{$location}}</dt>
			<dd class="adr h-adr">
				{{if $profile.address}}<p class="street-address p-street-address">{{$profile.address nofilter}}</p>{{/if}}
				{{if $profile.location}}<p class="p-location">{{$profile.location}}</p>{{/if}}
			</dd>
		</dl>
	{{/if}}

	{{if $member_since}}
			<p class="member-since">
				<strong>{{$member_since.0}}</strong>
				<span>{{$member_since.1}}</span>
			</p>
	{{/if}}

	{{if $profile.xmpp}}
		<dl class="xmpp">
			<dt class="xmpp-label">{{$xmpp}}</dt>
			<dd class="xmpp-data">{{$profile.xmpp}}</dd>
		</dl>
	{{/if}}

	{{if $profile.matrix}}
		<dl class="matrix">
			<dt class="matrix-label">{{$matrix}}</dt>
			<dd class="matrix-data">{{$profile.matrix}}</dd>
		</dl>
	{{/if}}

	{{if $profile.upubkey}}<div class="key u-key" style="display:none;">{{$profile.upubkey}}</div>{{/if}}

	{{if $contacts}}<div class="contacts" style="display:none;">{{$contacts}}</div>{{/if}}

	{{if $updated}}<div class="updated" style="display:none;">{{$updated}}</div>{{/if}}

	{{if $homepage}}<dl class="homepage"><dt class="homepage-label">{{$homepage}}</dt><dd class="homepage-url"><a href="{{$profile.homepage}}" class="u-url" rel="me" target="_blank" rel="noopener noreferrer">{{$profile.homepage}}</a>{{if $profile.homepage_verified}} <span title="{{$homepage_verified}}">✔</span>{{/if}}</dd></dl>{{/if}}

	{{if $about}}<dl class="about"><dt class="about-label">{{$about}}</dt><dd class="x-network" dir="auto">{{$profile.about nofilter}}</dd></dl>{{/if}}

	{{include file="diaspora_vcard.tpl"}}

	<div id="profile-extra-links">
		<ul>
			{{if $unfollow_link}}
				<li><a id="dfrn-request-link" href="{{$unfollow_link}}">{{$unfollow}}</a></li>
			{{/if}}
			{{if $follow_link}}
				<li><a id="dfrn-request-link" href="{{$follow_link}}">{{$follow}}</a></li>
			{{/if}}
			{{if $wallmessage_link}}
				<li><a id="wallmessage-link" href="{{$wallmessage_link}}">{{$wallmessage}}</a></li>
			{{/if}}
			{{if $subscribe_feed_link}}
				<li><a id="subscribe-feed-link" href="{{$subscribe_feed_link}}" up-follow="false">{{$subscribe_feed}}</a></li>
			{{/if}}
		</ul>
	</div>
</div>

{{$contact_block nofilter}}
