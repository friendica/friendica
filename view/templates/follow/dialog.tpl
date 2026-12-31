{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div id="follow-dialog" class="follow-dialog">
	<h2 id="follow-dialog-title">{{$follow.title}}</h2>
	<form method="post" action="contact/follow" class="follow-dialog-form" aria-labelledby="follow-dialog-title" data-error="{{$follow.error}}">
		<input type="hidden" name="form_security_token" value="{{$follow.form_token}}">
		<input type="hidden" name="return" value="{{$follow.return}}">
		<input type="hidden" name="target" value="{{$follow.target}}">
		<label for="follow-dialog-url">{{$follow.label}}</label>
		<input type="text" inputmode="url" id="follow-dialog-url" name="follow-url" class="form-control" placeholder="{{$follow.placeholder}}" required>
		<p class="follow-dialog-error" role="alert"></p>
		<div class="follow-dialog-actions">
			<button type="submit" class="btn btn-primary">{{$follow.submit}}</button>
		</div>
	</form>
</div>
