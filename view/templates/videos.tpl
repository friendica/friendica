{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="generic-page-wrapper">
	<h1>{{$title}}</h1>

	{{if $single && $single.info && !$list}}<p>{{$single.info}}</p>{{/if}}

	<form method="post" action="{{$action}}" class="group-toolbar" up-submit>
		<input type="hidden" name="form_security_token" value="{{$form_token}}">
		<span class="group-toolbar-start">
			{{if $list}}<a href="{{$action}}" class="btn btn-default" data-spa-back><i class="ri ri-arrow-left-line" aria-hidden="true"></i> {{$back}}</a>{{elseif $single}}<a href="videos" class="btn btn-default" data-spa-back><i class="ri ri-arrow-left-line" aria-hidden="true"></i> {{$back}}</a>{{/if}}
			{{if $follow}}{{include file="follow/button.tpl" follow=$follow icon="video-add-line"}}{{/if}}
			{{if $discover_link}}<a href="{{$discover_link}}" class="btn btn-default"><i class="ri ri-compass-3-line" aria-hidden="true"></i> {{$discover}}</a>{{/if}}
		</span>
		{{if $channels || $videos}}<button type="submit" class="btn btn-default"><i class="ri ri-check-double-line" aria-hidden="true"></i> {{$mark_seen}}</button>{{/if}}
	</form>

	{{if $follow}}{{include file="follow/dialog.tpl" follow=$follow}}{{/if}}

	{{if $list || $channels}}{{include file="videos/search.tpl" action=$action}}{{/if}}

	{{if $list}}
		{{if $videos}}
			{{include file="videos/grid.tpl" videos=$videos show_channel=true}}
		{{else}}
			<p>{{$no_videos}}</p>
		{{/if}}
		{{$paginate nofilter}}
	{{elseif !$channels}}
		<p>{{$no_channels}}</p>
	{{else}}
		<div class="video-section-header">
			<h2>{{$latest_title}}</h2>
			{{if $show_all}}<a href="{{$action}}?all=1">{{$show_all}}</a>{{/if}}
		</div>
		{{if $videos}}
			{{include file="videos/grid.tpl" videos=$videos show_channel=true}}
		{{else}}
			<p>{{$no_unseen}}</p>
		{{/if}}

		<h2>{{$channels_title}}</h2>
		<input type="search" class="form-control overview-filter" placeholder="{{$filter}}" aria-label="{{$filter}}">
		{{foreach $channels as $server}}
		{{if !$single}}
		<div class="group-list-server">
			<h3><a href="videos/{{$server.host}}" title="{{$server.host}}">{{$server.name}}</a></h3>
			{{if $server.info}}<p>{{$server.info}}</p>{{/if}}
		</div>
		{{/if}}
		<ul class="group-list">
			{{foreach $server.channels as $channel}}
			<li class="group-list-entry" data-filter-item>
				<a href="{{$channel.profile}}" class="group-list-avatar"><img src="{{$channel.thumb}}" alt="{{$channel.name}}"></a>
				<div class="group-list-title">
					<a href="{{$channel.link}}" class="group-list-name">{{$channel.name}}</a>
					<div class="group-list-about group-list-description">{{$channel.about}}</div>
				</div>
				<div class="group-list-stats">
					<div class="group-list-stat"><span class="group-list-count">{{$channel.videos}}</span> {{$videos_label}}</div>
					<div class="group-list-stat{{if $channel.new}} group-list-stat-unread{{/if}}"><span class="group-list-count">{{$channel.new}}</span> {{$new_label}}</div>
				</div>
				{{if $channel.latest}}
				<div class="group-list-latest video-list-latest{{if $channel.latest.unseen}} unseen{{/if}}" data-video="{{$channel.latest.id}}">
					<a href="{{$channel.latest.display}}" class="video-list-latest-thumb"{{if $channel.latest.player}} data-fancybox data-type="ajax" data-src="{{$channel.latest.player}}" data-touch="false" aria-haspopup="dialog" title="{{$channel.latest.play}}"{{/if}}>{{if $channel.latest.player}}<span class="sr-only">{{$channel.latest.play}}</span>{{/if}}{{if $channel.latest.thumb}}<img src="{{$channel.latest.thumb}}" alt="" loading="lazy">{{/if}}</a>
					<div>
						<a href="{{$channel.latest.display}}" class="group-list-excerpt">{{$channel.latest.title}}</a>
						<span title="{{$channel.latest.date}}">{{$channel.latest.created}}</span>
					</div>
				</div>
				{{else}}
				<div class="group-list-latest">{{$no_latest}}</div>
				{{/if}}
			</li>
			{{/foreach}}
		</ul>
		{{/foreach}}
	{{/if}}
</div>
