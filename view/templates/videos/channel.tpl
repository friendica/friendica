{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
{{* While the latest videos are fetched, the page is reloaded regularly to show the progress and finally the fetched videos *}}
<div id="video-channel" class="generic-page-wrapper"{{if $fetch_state}} up-poll up-interval="5000"{{/if}}>
	{{include file="group/header.tpl" header=$header}}

	<form method="post" action="videos/channel/{{$id}}" class="group-toolbar" up-submit>
		<input type="hidden" name="form_security_token" value="{{$form_token}}">
		<span class="group-toolbar-start">
			<a href="{{$back_link}}" class="btn btn-default" data-spa-back><i class="ri ri-arrow-left-line" aria-hidden="true"></i> {{$back}}</a>
			{{if $readonly}}
				{{if $follow}}<a href="{{$follow}}" class="btn btn-primary"><i class="ri ri-user-add-line" aria-hidden="true"></i> {{$subscribe}}</a>{{/if}}
				{{if $fetch_state}}
					<button type="button" class="btn btn-default" disabled><i class="ri ri-loader-4-line" aria-hidden="true"></i> {{$fetch_state}}</button>
				{{elseif $fetch}}
					<button type="submit" name="fetch" value="1" class="btn btn-default"><i class="ri ri-download-line" aria-hidden="true"></i> {{$fetch}}</button>
				{{/if}}
			{{/if}}
			{{include file="group/unfollow.tpl" unfollow=$unfollow}}
		</span>
		{{if !$readonly}}<button type="submit" class="btn btn-default"><i class="ri ri-check-double-line" aria-hidden="true"></i> {{$mark_seen}}</button>{{/if}}
	</form>

	{{include file="videos/search.tpl" action="videos/channel/`$id`"}}

	{{if $results}}<h2>{{$results}}</h2>{{/if}}

	{{if !$videos}}
		<p>{{$no_videos}}</p>
	{{else}}
		{{include file="videos/grid.tpl" videos=$videos show_channel=false}}
	{{/if}}

	{{$paginate nofilter}}
</div>
