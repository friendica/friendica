{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div id="adminpage">
	<h1>{{$title}} - {{$page}}</h1>
	<p><a href="{{$back}}">{{$overview}}</a></p>

	{{include file="common_tabs.tpl" tabs=$tabs}}

	{{if $rows}}
	{{include file="admin/federation/platforms.tpl"}}
	{{else}}
	<p>{{$empty}}</p>
	{{/if}}
</div>
