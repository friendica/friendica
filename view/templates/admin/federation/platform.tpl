{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div id="adminpage">
	<h1>{{if $svg}}<img class="network-svg" src="{{$svg}}" alt="" aria-hidden="true"> {{/if}}{{$title}} - {{$page}}</h1>
	<p><a href="{{$back}}">{{$overview}}</a></p>

	{{include file="common_tabs.tpl" tabs=$tabs}}

	{{if $empty}}
	<p>{{$empty}}</p>
	{{else}}
	{{include file="admin/federation/facts.tpl"}}
	<p>{{$reporting}}</p>

	{{include file="admin/federation/charts.tpl"}}

	<h2>{{$servers_title}}</h2>
	<div class="federation-table">
		<table class="table">
			<thead>
				<tr>
					<th scope="col">{{$header.server}}</th>
					<th scope="col">{{$header.version}}</th>
					<th scope="col" class="number">{{$header.month}}</th>
					<th scope="col" class="number">{{$header.users}}</th>
					<th scope="col">{{$header.last_contact}}</th>
				</tr>
			</thead>
			<tbody>
				{{foreach $servers as $server}}
				<tr>
					<td><a href="{{$server.url}}" target="_blank" rel="noopener noreferrer">{{$server.host}}</a>{{if $server.name}}<br>{{$server.name}}{{/if}}</td>
					<td>{{$server.version}}</td>
					<td class="number">{{if $server.implausible}}<span role="img" title="{{$implausible}}" aria-label="{{$implausible}}">⚠</span> {{/if}}{{$server.month}}</td>
					<td class="number">{{$server.users}}</td>
					<td class="date">{{$server.last_contact}}</td>
				</tr>
				{{/foreach}}
			</tbody>
		</table>
	</div>

	<details>
		<summary>{{$versions_title}}</summary>
		<div class="federation-table">
			<table class="table">
				<thead>
					<tr>
						<th scope="col">{{$header.version}}</th>
						<th scope="col" class="number">{{$header.servers}}</th>
						<th scope="col" class="number">{{$header.month}}</th>
					</tr>
				</thead>
				<tbody>
					{{foreach $versions as $version}}
					<tr>
						<td{{if $friendica && $version.version === $VERSION}} class="version-match"{{/if}}>{{$version.version}}</td>
						<td class="number">{{$version.total}}</td>
						<td class="number">{{$version.month}}</td>
					</tr>
					{{/foreach}}
				</tbody>
			</table>
		</div>
	</details>
	{{/if}}
</div>
