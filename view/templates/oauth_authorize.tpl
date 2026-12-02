{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}

<h2>{{$title}}</h2>

<div class="oauthapp">
{{if $app.icon}}<img src="{{$app.icon}}" alt="">{{/if}}
	<h3>{{$app.name}}</h3>
</div>
<p>{{$authorize}}</p>
<ul class="oauth-scopes">
{{foreach $scopes as $scope}}
	<li>{{$scope}}</li>
{{/foreach}}
</ul>
<p>{{$redirect}}</p>
<form method="POST">
<input type="hidden" name="form_security_token" value="{{$form_security_token}}">
<div class="settings-submit-wrapper">
	<button class="settings-submit" type="submit" name="action" value="authorize">{{$yes}}</button>
	<button class="settings-submit" type="submit" name="action" value="deny">{{$no}}</button>
</div>
</form>
