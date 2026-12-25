{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="generic-page-wrapper">
	{{include file="section_title.tpl" title=$title}}
	<div class="settings-section">
		<form action="settings/move" method="post">
			<input type="hidden" name="form_security_token" value="{{$form_security_token}}">
			{{if $moved_to}}
				<p>{{$moved_to_label}} <a href="{{$moved_to}}" rel="noopener noreferrer">{{$moved_to}}</a></p>
				<p>{{$cancel_desc}}</p>
				<div class="settings-submit-wrapper">
					<button type="submit" name="cancel" value="1" class="settings-submit btn btn-primary">{{$cancel}}</button>
				</div>
			{{else}}
				<p>{{$desc}}</p>
				<p>{{$not_moved}}</p>
				<p>{{$alias_desc}} <strong>{{$alias}}</strong></p>
				{{include file="field_input.tpl" field=$address}}
				{{include file="field_password.tpl" field=$password}}
				<div class="settings-submit-wrapper">
					<button type="submit" name="move" value="1" class="settings-submit btn btn-primary">{{$submit}}</button>
				</div>
			{{/if}}
		</form>
	</div>
</div>
