{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="generic-page-wrapper">
	<h1>{{$title}}</h1>

	{{if $single && $single.info && !$all}}<p>{{$single.info}}</p>{{/if}}

	<form method="post" action="{{$action}}" class="group-toolbar" up-submit>
		<input type="hidden" name="form_security_token" value="{{$form_token}}">
		<span class="group-toolbar-start">
			{{if $all}}<a href="{{$action}}" class="btn btn-default" data-spa-back><i class="ri ri-arrow-left-line" aria-hidden="true"></i> {{$back}}</a>{{elseif $single}}<a href="feeds" class="btn btn-default" data-spa-back><i class="ri ri-arrow-left-line" aria-hidden="true"></i> {{$back}}</a>{{/if}}
			{{if $follow}}{{include file="follow/button.tpl" follow=$follow icon="rss-line"}}{{/if}}
		</span>
		{{if $servers || $posts}}<button type="submit" class="btn btn-default"><i class="ri ri-check-double-line" aria-hidden="true"></i> {{$mark_seen}}</button>{{/if}}
	</form>

	{{if $follow}}{{include file="follow/dialog.tpl" follow=$follow}}{{/if}}

	{{if $all}}
		{{if $posts}}
			{{include file="feeds/posts.tpl" posts=$posts}}
		{{else}}
			<p>{{$no_posts}}</p>
		{{/if}}
		{{$paginate nofilter}}
	{{elseif !$servers}}
		<p>{{$no_feeds}}</p>
	{{else}}
		<div class="video-section-header">
			<h2>{{$latest_title}}</h2>
			{{if $show_all}}<a href="{{$action}}?all=1">{{$show_all}}</a>{{/if}}
		</div>
		{{if $posts}}
			{{include file="feeds/posts.tpl" posts=$posts}}
		{{else}}
			<p>{{$no_unseen}}</p>
		{{/if}}

		<h2>{{$feeds_title}}</h2>
		<input type="search" class="form-control overview-filter" placeholder="{{$filter}}" aria-label="{{$filter}}">
		{{foreach $servers as $server}}
		{{if !$single && $server.name}}
		<div class="group-list-server">
			<h3>{{if $server.host}}<a href="feeds/{{$server.host}}" title="{{$server.host}}">{{$server.name}}</a>{{else}}{{$server.name}}{{/if}}</h3>
			{{if $server.info}}<p>{{$server.info}}</p>{{/if}}
		</div>
		{{/if}}
		<ul class="group-list">
			{{foreach $server.feeds as $feed}}
			<li class="group-list-entry" data-filter-item>
				<a href="{{$feed.link}}" class="group-list-avatar"><img src="{{$feed.thumb}}" alt="{{$feed.name}}"></a>
				<div class="group-list-title">
					<a href="{{$feed.link}}" class="group-list-name">{{$feed.name}}</a>
					<div class="group-list-about group-list-description">{{$feed.about}}</div>
				</div>
				<div class="group-list-stats">
					<div class="group-list-stat"><span class="group-list-count">{{$feed.posts}}</span> {{$posts_label}}</div>
					<div class="group-list-stat{{if $feed.new}} group-list-stat-unread{{/if}}"><span class="group-list-count">{{$feed.new}}</span> {{$new_label}}</div>
				</div>
				{{include file="feeds/latest.tpl" latest=$feed.latest empty=$no_latest}}
			</li>
			{{/foreach}}
		</ul>
		{{/foreach}}
	{{/if}}
</div>
