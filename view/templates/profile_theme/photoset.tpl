{{*
  * Copyright (C) 2010-2027, the Friendica project
  * SPDX-FileCopyrightText: 2010-2027 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="html_photoset">{{foreach $photos as $photo}}<img src="{{$photo->url}}" alt="{{$photo->alt}}" style="max-width: 100%">{{/foreach}}</div>
