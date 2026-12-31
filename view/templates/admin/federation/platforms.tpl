{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="federation-table">
	<table class="table">
		<thead>
			<tr>
				<th scope="col">{{$platform}}</th>
				{{foreach $columns as $column}}
				<th scope="col" class="number"{{if $column.sorted}} aria-sort="descending"{{/if}}>{{if $column.url}}<a href="{{$column.url}}">{{$column.label}}</a>{{else}}{{$column.label}}{{/if}}</th>
				{{/foreach}}
				<th scope="col" class="number">{{$share}}</th>
			</tr>
		</thead>
		<tbody>
			{{foreach $rows as $row}}
			<tr>
				<td>
					{{if $row.svg}}<img class="network-svg" src="{{$row.svg}}" loading="lazy" alt="" aria-hidden="true">{{/if}}
					{{if $row.url}}<a href="{{$row.url}}">{{$row.name}}</a>{{else}}{{$row.name}}{{/if}}
				</td>
				<td class="number">{{$row.total}}</td>
				<td class="number">{{$row.users}}</td>
				<td class="number">{{$row.month}}</td>
				<td class="number">{{$row.posts}}</td>
				<td class="number">{{$row.share}} %</td>
			</tr>
			{{/foreach}}
		</tbody>
	</table>
</div>
