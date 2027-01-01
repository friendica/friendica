{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<audio src="{{$audio.src}}" controls{{if $audio.streamed}} preload="none"{{/if}}>
	<a href="{{$audio.src}}">{{$audio.name}}</a>
</audio>
<br>
