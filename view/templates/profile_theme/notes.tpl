{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<ol class="notes">
	{{foreach $notes as $note}}
	<li class="note {{$note.type}}">
		<a class="avatar_frame" href="{{$note.url}}" title="{{$note.name}}"><img class="avatar" src="{{$note.avatar}}" alt="" width="24" height="24" loading="lazy"></a>
		<span class="action">
			{{$note.before}}<a href="{{$note.url}}">{{$note.name}}</a>{{$note.after}}
			{{if $note.type == 'reply'}}
			<time>{{$note.created}}</time>
			{{if $note.warning}}
			<details>
				<summary>{{$note.warning}}</summary>
				<div class="answer_content">{{$note.html nofilter}}</div>
			</details>
			{{else}}
			<div class="answer_content">{{$note.html nofilter}}</div>
			{{/if}}
			{{/if}}
		</span>
	</li>
	{{/foreach}}
	{{if $more}}
	<li class="note more_notes_link_container"><a class="more_notes_link" href="{{$more}}">{{$l10n_more}}</a></li>
	{{/if}}
</ol>
