{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div id="adminpage">
	<h1>{{$title}} - {{$page}}</h1>
	<p>{{$intro}}</p>

	{{include file="common_tabs.tpl" tabs=$tabs}}

	{{if $rows}}
	{{include file="admin/federation/facts.tpl"}}
	{{include file="admin/federation/charts.tpl"}}
	{{include file="admin/federation/platforms.tpl"}}
	{{if $others}}<p><a href="{{$othersurl}}">{{$others}}</a></p>{{/if}}
	{{else}}
	<p>{{$empty}}</p>
	{{/if}}
</div>
