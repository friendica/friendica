{{*
  * Copyright (C) 2010-2027, the Friendica project
  * SPDX-FileCopyrightText: 2010-2027 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}


	<div class="field custom">
		<label for="{{$field.0}}">{{$field.1}}</label>
		{{$field.2 nofilter}}
		{{if $field.3}}
		<span class="field_help" role="tooltip" id="{{$field.0}}_tip">{{$field.3 nofilter}}</span>
		{{/if}}
	</div>
