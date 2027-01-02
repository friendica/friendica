{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<ul class="video-grid">
	{{foreach $videos as $video}}
	<li class="video-grid-entry{{if $video.unseen}} unseen{{/if}}" data-video="{{$video.id}}">
		<a href="{{$video.display}}" class="video-grid-thumb"{{if $video.player}} data-fancybox data-type="ajax" data-src="{{$video.player}}" data-touch="false" aria-haspopup="dialog" title="{{$video.play}}"{{/if}}>
			{{if $video.player}}<span class="sr-only">{{$video.play}}</span>{{/if}}
			{{if $video.thumb}}<img src="{{$video.thumb}}" alt="" loading="lazy">{{else}}<i class="ri ri-play-circle-line" aria-hidden="true"></i>{{/if}}
			{{if $video.unseen}}<span class="video-grid-new">{{$new_label}}</span>{{/if}}
			{{if $video.duration}}<span class="video-grid-duration"><span class="sr-only">{{$duration}}</span> {{$video.duration}}</span>{{/if}}
		</a>
		<a href="{{$video.display}}" class="video-grid-title" title="{{$video.title}}">{{$video.title}}</a>
		{{if $show_channel}}<a href="{{$video.channel_link}}" class="video-grid-channel">{{$video.channel}}</a>{{/if}}
		<div class="video-grid-meta">
			<span title="{{$video.date}}">{{$video.created}}</span>
			{{if $video.views}}<span><i class="ri ri-eye-line" aria-hidden="true"></i> {{$video.views}} <span class="sr-only">{{$views}}</span></span>{{/if}}
			{{if $video.comments}}<span><i class="ri ri-chat-3-line" aria-hidden="true"></i> {{$video.comments}} <span class="sr-only">{{$comments}}</span></span>{{/if}}
			{{if $video.likes}}<span><i class="ri ri-thumb-up-line" aria-hidden="true"></i> {{$video.likes}} <span class="sr-only">{{$likes}}</span></span>{{/if}}
		</div>
	</li>
	{{/foreach}}
</ul>
