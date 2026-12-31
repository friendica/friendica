{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
{{if $latest}}
	<div class="group-list-latest{{if $latest.unseen}} unseen{{/if}}" data-feed-post="{{$latest.uri_id}}">
		<a href="{{$latest.link}}" class="feed-post-title"{{if $latest.external}} target="_blank" rel="noopener noreferrer"{{/if}}>{{$latest.title}}</a>
		<div class="feed-post-meta"><a href="{{$latest.display}}" title="{{$latest.date}}">{{$latest.received}}</a></div>
	</div>
{{else}}
	<div class="group-list-latest">{{$empty}}</div>
{{/if}}
