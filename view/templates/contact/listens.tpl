{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div id="contact-listens" class="generic-page-wrapper">
	<h2>{{$title}}</h2>

	{{if !$tracks}}
		<p>{{$no_tracks}}</p>
	{{else}}
		<table class="table">
			<thead>
				<tr>
					<th>{{$artist}}</th>
					<th>{{$track}}</th>
					<th>{{$album}}</th>
					<th>{{$length}}</th>
					<th>{{$played}}</th>
				</tr>
			</thead>
			<tbody>
				{{foreach $tracks as $listen}}
				<tr>
					<td>{{$listen.artist}}</td>
					<td>{{$listen.title}}</td>
					<td>{{$listen.album}}</td>
					<td>{{$listen.length}}</td>
					<td><time datetime="{{$listen.utc}}" title="{{$listen.date}}">{{$listen.ago}}</time></td>
				</tr>
				{{/foreach}}
			</tbody>
		</table>
	{{/if}}

	{{$paginate nofilter}}
</div>
