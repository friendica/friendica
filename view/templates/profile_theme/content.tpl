{{*
  * Copyright (C) 2010-2027, the Friendica project
  * SPDX-FileCopyrightText: 2010-2027 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
{{if $warning}}
<details>
	<summary>{{$warning}}</summary>
{{/if}}
{{$html nofilter}}
{{foreach $players as $player}}
{{$player nofilter}}
{{/foreach}}
{{foreach $photos as $photo}}
<p><img src="{{$photo->url}}" alt="{{$photo->alt}}" loading="lazy" style="max-width: 100%"></p>
{{/foreach}}
{{foreach $links as $link}}
<p><a href="{{$link->url}}">{{if $link->name}}{{$link->name}}{{else}}{{$link->url}}{{/if}}</a></p>
{{/foreach}}
{{if $hint}}
<p><em>{{$hint nofilter}}</em></p>
{{/if}}
{{if $warning}}
</details>
{{/if}}
