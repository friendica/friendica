{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<form class="video-search" action="{{$action}}" method="get" role="search">
	<div class="input-group">
		<input type="search" name="search" class="form-control" value="{{$search}}" placeholder="{{$search_desc}}" aria-label="{{$search_desc}}">
		<span class="input-group-btn">
			<button type="submit" class="btn btn-default"><i class="ri ri-search-line" aria-hidden="true"></i> {{$find}}</button>
		</span>
	</div>
</form>
