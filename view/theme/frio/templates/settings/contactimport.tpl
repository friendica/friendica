{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="generic-page-wrapper">
	<h1>{{$title}}</h1>
	<div id="settings-form">
		{{* Import contacts CSV *}}
		<form action="settings/importcontacts" method="post" autocomplete="off" class="panel"
			enctype="multipart/form-data">
			<input type="hidden" name="form_security_token" value="{{$form_security_token}}">
			<div class="panel-body">
				{{include file="field_input.tpl" field=$legacy_contact}}
				<hr>
				<div id="importcontact-relocate-desc">{{$importcontact_text}}</div>
				<input type="hidden" name="MAX_FILE_SIZE" value="{{$importcontact_maxsize}}" />
				<input type="file" name="importcontact-filename" />
			</div>
			<div class="panel-footer">
				<button type="submit" name="importcontact-submit" class="btn btn-primary"
					value="{{$submit}}">{{$submit}}</button>
			</div>
		</form>

		<h2>{{$blocklist_title}}</h2>
		<form action="settings/importcontacts" method="post" autocomplete="off" class="panel"
			enctype="multipart/form-data">
			<input type="hidden" name="form_security_token" value="{{$form_security_token}}">
			<input type="hidden" name="MAX_FILE_SIZE" value="{{$importcontact_maxsize}}">
			<div class="panel-body">
				<p>{{$blocklist_text}}</p>
				{{include file="field_input.tpl" field=$blocklist_file}}
				{{include file="field_select.tpl" field=$blocklist_action}}
			</div>
			<div class="panel-footer">
				<button type="submit" name="importblocklist-submit" class="btn btn-primary" value="1">{{$blocklist_button}}</button>
			</div>
		</form>
	</div>
</div>
