{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="generic-page-wrapper">
	<p>
		<a href="{{$back_link}}" class="btn btn-default" data-spa-back><i class="ri ri-arrow-left-line" aria-hidden="true"></i> {{$back}}</a>
	</p>
	<h1>{{$title}}</h1>
	{{if $info}}<p>{{$info}}</p>{{/if}}

	<form id="group-discover-search" action="{{$action}}" method="get">
		<div class="input-group">
			<input type="text" name="search" class="form-control" value="{{$search}}" placeholder="{{$find_desc}}" aria-label="{{$find_desc}}">
			<span class="input-group-btn">
				<button type="submit" class="btn btn-default"><i class="ri ri-search-line" aria-hidden="true"></i> {{$find}}</button>
			</span>
		</div>
	</form>

	{{if !$channels}}
		<p>{{$no_channels}}</p>
	{{else}}
		<table id="group-discover" class="table">
			<thead>
				<tr>
					<th colspan="2">{{$channel}}</th>
					<th>{{$latest}}</th>
					<th><span class="sr-only">{{$subscribe}}</span></th>
				</tr>
			</thead>
			<tbody>
				{{foreach $channels as $entry}}
				<tr>
					<td class="group-overview-avatar">
						<a href="{{$entry.link}}"><img src="{{$entry.thumb}}" alt="{{$entry.name}}"></a>
					</td>
					<td class="group-overview-title">
						<a href="{{$entry.link}}"><strong>{{$entry.name}}</strong></a>
						{{if $entry.server}}<div class="group-discover-server" title="{{$entry.host}}">{{if $entry.server_link}}<a href="{{$entry.server_link}}">{{$entry.server}}</a>{{else}}{{$entry.server}}{{/if}}</div>{{/if}}
						<div>{{$entry.about}}</div>
					</td>
					<td class="group-overview-latest">{{$entry.latest}}</td>
					<td class="group-discover-join">
						<a href="{{$entry.follow}}" class="btn btn-default"><i class="ri ri-user-add-line" aria-hidden="true"></i> {{$subscribe}}</a>
					</td>
				</tr>
				{{/foreach}}
			</tbody>
		</table>
	{{/if}}

	{{$paginate nofilter}}
</div>
