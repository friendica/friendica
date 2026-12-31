{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="generic-page-wrapper">
	{{include file="group/header.tpl" header=$header}}

	<form method="post" action="{{$action}}" class="group-toolbar" up-submit>
		<input type="hidden" name="form_security_token" value="{{$form_token}}">
		<span class="group-toolbar-start">
			<a href="feeds" class="btn btn-default" data-spa-back><i class="ri ri-arrow-left-line" aria-hidden="true"></i> {{$back}}</a>
			{{include file="group/unfollow.tpl" unfollow=$unfollow}}
		</span>
		<button type="submit" class="btn btn-default"><i class="ri ri-check-double-line" aria-hidden="true"></i> {{$mark_seen}}</button>
	</form>

	{{if $posts}}
		{{include file="feeds/posts.tpl" posts=$posts}}
	{{else}}
		<p>{{$no_posts}}</p>
	{{/if}}

	{{$paginate nofilter}}
</div>
