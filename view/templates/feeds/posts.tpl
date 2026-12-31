{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<ul class="feed-post-list">
	{{foreach $posts as $post}}
	<li class="feed-post{{if $post.unseen}} unseen{{/if}}" data-feed-post="{{$post.uri_id}}">
		{{if $post.player}}
			<a href="{{$post.media}}" class="feed-post-image feed-post-play" data-fancybox data-type="ajax" data-src="{{$post.player}}" data-touch="false" aria-haspopup="dialog" title="{{$post.play}}">
				<img src="{{$post.image}}" alt="" loading="lazy">
				<span class="feed-post-play-icon" aria-hidden="true"></span>
				<span class="sr-only">{{$post.play}}</span>
				{{if $post.duration}}<span class="feed-post-duration">{{$post.duration}}</span>{{/if}}
			</a>
		{{elseif $post.image}}
			<div class="feed-post-image"><img src="{{$post.image}}" alt="" loading="lazy"></div>
		{{/if}}
		<div class="feed-post-body">
			<a href="{{$post.link}}" class="feed-post-title"{{if $post.external}} target="_blank" rel="noopener noreferrer"{{/if}}>{{$post.title}}</a>
			{{if $post.text}}<p class="feed-post-text">{{$post.text}}</p>{{/if}}
			<div class="feed-post-meta">
				{{if $post.author}}<span class="feed-post-author">{{$post.author}}</span>{{/if}}
				<a href="{{$post.display}}" class="feed-post-time" title="{{$post.date}}">{{$post.received}}{{if $post.updated}} · <span title="{{$post.updated_date}}">{{$post.updated}}</span>{{/if}}</a>
			</div>
		</div>
	</li>
	{{/foreach}}
</ul>
