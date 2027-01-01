{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="generic-page-wrapper contact-follow-wrapper">
	<h2>{{$header}}</h2>

{{if !$myaddr}}
	<p id="dfrn-request-intro">
		{{$page_desc nofilter}}
	</p>
	<p>
		{{$invite_desc nofilter}}
	</p>
{{/if}}

	<form action="{{$action}}" method="post">
{{if $form_security_token}}
		<input type="hidden" name="form_security_token" value="{{$form_security_token}}">
{{/if}}
{{if $url}}
		<dl>
			<dt>{{$url_label}}</dt>
			<dd><a target="blank" href="{{$zrl}}">{{$url}}</a></dd>
		</dl>
{{/if}}
{{if $keywords}}
		<dl>
			<dt>{{$keywords_label}}</dt>
			<dd>{{$keywords}}</dd>
		</dl>
{{/if}}
		<div id="dfrn-request-url-wrapper">
			<label id="dfrn-url-label" for="dfrn-url">{{$your_address}}</label>
			{{if $myaddr}}
				{{$myaddr}}
				<input type="hidden" name="dfrn_url" id="dfrn-url" value="{{$myaddr}}" />
			{{else}}
				<input type="text" name="dfrn_url" id="dfrn-url" value="{{$myaddr}}">
			{{/if}}
			<input type="hidden" name="url" id="url" value="{{$contact_url}}">
			<div id="dfrn-request-url-end"></div>
		</div>

		<div id="dfrn-request-submit-wrapper">
{{if $submit}}
			<input class="btn btn-primary" type="submit" name="submit" id="dfrn-request-submit-button" value="{{$submit}}">
{{/if}}
			<input class="btn btn-default" type="submit" name="cancel" id="dfrn-request-cancel-button" value="{{$cancel}}">
		</div>
	</form>
</div>
