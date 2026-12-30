<!DOCTYPE html>
<!--
    Tumblr-Minimal-Avatar-Theme for Friendica
    Copyright (C) 2026 Michael / Friendica Community

    This program is free software: you can redistribute it and/or modify
    it under the terms of the GNU Affero General Public License as published by
    the Free Software Foundation, either version 3 of the License, or
    (at your option) any later version.

    This program is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
    GNU Affero General Public License for more details.

    You should have received a copy of the GNU Affero General Public License
    along with this program. If not, see <https://www.gnu.org/licenses/>.
-->
<html lang="{block:Chinese}zh{/block:Chinese}{block:Dutch}nl{/block:Dutch}{block:English}en{/block:English}{block:French}fr{/block:French}{block:German}de{/block:German}{block:Hindi}hi{/block:Hindi}{block:Indonesian}id{/block:Indonesian}{block:Italian}it{/block:Italian}{block:Japanese}ja{/block:Japanese}{block:Korean}ko{/block:Korean}{block:Polish}pl{/block:Polish}{block:Portuguese}pt{/block:Portuguese}{block:Russian}ru{/block:Russian}{block:Spanish}es{/block:Spanish}{block:Turkish}tr{/block:Turkish}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{Title}{block:PostSummary} &ndash; {PostSummary}{/block:PostSummary}</title>
    {block:Description}
    <meta name="description" content="{MetaDescription}">
    {/block:Description}

    <!-- Native Tumblr Appearance Options -->
    <meta name="select:Color scheme" content="(prefers-color-scheme: dark)" title="Automatic">
    <meta name="select:Color scheme" content="not all" title="Light">
    <meta name="select:Color scheme" content="all" title="Dark">
    <meta name="color:Background" content="#ffffff">
    <meta name="color:Text" content="#222222">
    <meta name="color:MutedText" content="#666666">
    <meta name="color:Accent" content="#001935">
    <meta name="color:Border" content="#e5e5e5">
    <meta name="color:Background in dark mode" content="#1b1c1e">
    <meta name="color:Text in dark mode" content="#e4e4e4">
    <meta name="color:MutedText in dark mode" content="#a0a0a0">
    <meta name="color:Accent in dark mode" content="#7cc0e6">
    <meta name="color:Border in dark mode" content="#3c3f43">
    <meta name="font:Body" content="Helvetica Neue">
    <meta name="if:Show Avatar" content="1">

    <style>
        :root {
            color-scheme: light;
            --bg: {color:Background};
            --text: {color:Text};
            --muted: {color:MutedText};
            --accent: {color:Accent};
            --border: {color:Border};
        }

        @media {select:Color scheme} {
            :root {
                color-scheme: dark;
                --bg: {color:Background in dark mode};
                --text: {color:Text in dark mode};
                --muted: {color:MutedText in dark mode};
                --accent: {color:Accent in dark mode};
                --border: {color:Border in dark mode};
            }
        }

        * {
            box-sizing: border-box;
        }

        body {
            background-color: var(--bg);
            color: var(--text);
            font-family: {font:Body}, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            line-height: 1.6;
            margin: 0;
            padding: 40px 20px;
        }

        .container {
            max-width: 680px;
            margin: 0 auto;
        }

        /* Header & Native Avatar */
        header {
            text-align: center;
            margin-bottom: 50px;
            padding-bottom: 30px;
            border-bottom: 1px solid var(--border);
        }

        .avatar-link {
            display: inline-block;
            margin-bottom: 16px;
        }

        .avatar {
            width: 96px;
            height: 96px;
            display: block;
            border: 1px solid var(--border);
        }

        .avatar.circle {
            border-radius: 50%;
        }

        .avatar.square {
            border-radius: 6px;
        }

        h1.blog-title {
            margin: 0 0 10px 0;
            font-size: 1.8rem;
            font-weight: 700;
        }

        h1.blog-title a {
            color: var(--text);
            text-decoration: none;
        }

        .description {
            color: var(--muted);
            font-size: 0.95rem;
            margin: 0 auto;
            max-width: 500px;
        }

        .description p {
            margin: 0 0 8px 0;
        }

        /* Title of tag and day pages */
        h2.page-title {
            margin: 0 0 40px 0;
            font-size: 1.4rem;
            text-align: center;
        }

        /* Reblog Attribution */
        .reblog-banner {
            font-size: 0.85rem;
            color: var(--muted);
            margin-bottom: 12px;
            padding: 6px 10px;
            background-color: rgba(128, 128, 128, 0.1);
            border-left: 3px solid var(--accent);
            border-radius: 2px;
        }

        .reblog-banner a {
            color: var(--text);
            font-weight: 600;
            text-decoration: none;
        }

        .reblog-banner a:hover {
            text-decoration: underline;
        }

        /* Posts */
        article.post {
            margin-bottom: 50px;
            padding-bottom: 30px;
            border-bottom: 1px solid var(--border);
        }

        article.post h2 {
            margin: 0 0 14px 0;
            font-size: 1.4rem;
        }

        article.post h2 a {
            color: var(--text);
            text-decoration: none;
        }

        article.post h2 a:hover {
            color: var(--accent);
            text-decoration: underline;
        }

        a {
            color: var(--accent);
        }

        img, video, iframe {
            max-width: 100%;
            height: auto;
        }

        .post-body img,
        .caption img,
        .photoset img,
        .photo-wrapper img {
            max-width: 100%;
            height: auto;
            display: block;
            margin: 12px 0;
            border-radius: 4px;
        }

        /* Quote Post */
        blockquote.quote-text {
            font-size: 1.25rem;
            font-style: italic;
            margin: 0 0 10px 0;
            padding-left: 18px;
            border-left: 3px solid var(--accent);
        }

        .quote-source {
            color: var(--muted);
            font-size: 0.9rem;
        }

        /* Link Post */
        .link-post-title {
            display: inline-block;
            font-size: 1.25rem;
            font-weight: 600;
            padding: 10px 16px;
            border: 1px solid var(--border);
            border-radius: 4px;
            text-decoration: none;
            margin-bottom: 12px;
        }

        .link-post-title:hover {
            border-color: var(--accent);
        }

        /* Chat Post */
        ul.chat-lines {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        ul.chat-lines li {
            padding: 6px 0;
            border-bottom: 1px dashed var(--border);
        }

        ul.chat-lines li:last-child {
            border-bottom: none;
        }

        .chat-label {
            font-weight: 700;
            margin-right: 6px;
        }

        /* Post Meta, Buttons & Tags */
        .post-meta {
            margin-top: 18px;
            font-size: 0.85rem;
            color: var(--muted);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 12px;
            align-items: center;
        }

        .meta-info {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: center;
        }

        .meta-info a {
            color: var(--muted);
            text-decoration: none;
        }

        .meta-info a:hover {
            text-decoration: underline;
        }

        .post-actions {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .tags {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 8px;
            font-size: 0.82rem;
        }

        .tags a {
            color: var(--muted);
            text-decoration: none;
        }

        .tags a::before {
            content: "#";
        }

        /* Notes / Likes / Reblogs / Replies (Comments) */
        section.notes-section {
            margin-top: 32px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
        }

        ol.notes {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        ol.notes li.note {
            padding: 10px 0;
            border-bottom: 1px dashed var(--border);
            font-size: 0.9rem;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }

        ol.notes li.note:last-child {
            border-bottom: none;
        }

        ol.notes li.note img.avatar {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            flex-shrink: 0;
            margin-top: 2px;
        }

        ol.notes li.note span.action {
            color: var(--muted);
        }

        ol.notes li.note span.action a {
            color: var(--text);
            font-weight: 600;
            text-decoration: none;
        }

        ol.notes li.note span.action a:hover {
            text-decoration: underline;
        }

        ol.notes li.note blockquote {
            margin: 6px 0 0 0;
            padding-left: 12px;
            border-left: 2px solid var(--border);
            color: var(--text);
        }

        ol.notes li.note blockquote a {
            color: var(--text);
            text-decoration: none;
        }

        .more_notes_link_container {
            margin-top: 14px;
            text-align: center;
        }

        .more_notes_link {
            font-size: 0.9rem;
            text-decoration: none;
            padding: 6px 12px;
            border: 1px solid var(--border);
            border-radius: 4px;
            display: inline-block;
        }

        /* Pagination */
        nav.pagination {
            display: flex;
            justify-content: space-between;
            margin-top: 40px;
            font-size: 0.95rem;
        }

        nav.pagination a {
            text-decoration: none;
            padding: 8px 14px;
            border: 1px solid var(--border);
            border-radius: 4px;
        }

        nav.pagination a:hover {
            border-color: var(--accent);
        }

        footer {
            text-align: center;
            margin-top: 60px;
            font-size: 0.8rem;
            color: var(--muted);
        }

        {CustomCSS}
    </style>
</head>
<body>
    <div class="container">
        <header>
            {block:IfShowAvatar}
            <a href="/" class="avatar-link">
                <img class="avatar {AvatarShape}" src="{PortraitURL-128}" alt="{Title}">
            </a>
            {/block:IfShowAvatar}

            <h1 class="blog-title"><a href="/">{Title}</a></h1>

            {block:Description}
            <div class="description">{Description}</div>
            {/block:Description}
        </header>

        <main>
            {block:TagPage}
            <h2 class="page-title">#{Tag}</h2>
            {/block:TagPage}
            {block:DayPage}
            <h2 class="page-title">{DayOfMonth}. {Month} {Year}</h2>
            {/block:DayPage}

            {block:Posts}
            <article class="post">
                {block:RebloggedFrom}
                <div class="reblog-banner">
                    &#8634; <a href="{ReblogParentURL}">{ReblogParentName}</a>
                </div>
                {/block:RebloggedFrom}
                {block:Text}
                    {block:Title}<h2><a href="{Permalink}">{Title}</a></h2>{/block:Title}
                    <div class="post-body">{Body}</div>
                {/block:Text}

                {block:Photo}
                    <div class="photo-wrapper">
                        {LinkOpenTag}<img src="{PhotoURL-500}" alt="{PhotoAlt}">{LinkCloseTag}
                    </div>
                    {block:Caption}<div class="caption">{Caption}</div>{/block:Caption}
                {/block:Photo}

                {block:Photoset}
                    <div class="photoset">
                        {block:Photos}
                        <img src="{PhotoURL-500}" alt="{PhotoAlt}">
                        {/block:Photos}
                    </div>
                    {block:Caption}<div class="caption">{Caption}</div>{/block:Caption}
                {/block:Photoset}

                {block:Quote}
                    <blockquote class="quote-text">&ldquo;{Quote}&rdquo;</blockquote>
                    {block:Source}<div class="quote-source">&mdash; {Source}</div>{/block:Source}
                {/block:Quote}

                {block:Link}
                    <a href="{URL}" class="link-post-title" {Target}>{Name} &rarr;</a>
                    {block:Description}<div class="caption">{Description}</div>{/block:Description}
                {/block:Link}

                {block:Chat}
                    {block:Title}<h2><a href="{Permalink}">{Title}</a></h2>{/block:Title}
                    <ul class="chat-lines">
                        {block:Lines}
                        <li>
                            {block:Label}<span class="chat-label">{Label}</span>{/block:Label}
                            {Line}
                        </li>
                        {/block:Lines}
                    </ul>
                {/block:Chat}

                {block:Video}
                    <div class="video-player">{Video-700}</div>
                    {block:Caption}<div class="caption">{Caption}</div>{/block:Caption}
                {/block:Video}

                {block:Audio}
                    <div class="audio-player">{AudioEmbed}</div>
                    {block:Caption}<div class="caption">{Caption}</div>{/block:Caption}
                {/block:Audio}

                <div class="post-meta">
                    <div class="meta-info">
                        {block:Date}
                        <a href="{Permalink}">{DayOfMonth}. {Month} {Year}</a>
                        {/block:Date}
                    </div>
                    <div class="post-actions">
                        {LikeButton color="grey" size="16"}
                        {block:NoteCount}
                        <a href="{Permalink}#notes">{NoteCount}</a>
                        {/block:NoteCount}
                        {ReblogButton color="grey" size="16"}
                    </div>
                </div>

                {block:HasTags}
                <div class="tags">
                    {block:Tags}<a href="{TagURL}">{Tag}</a>{/block:Tags}
                </div>
                {/block:HasTags}

                {block:PostNotes}
                <section id="notes" class="notes-section">
                    {PostNotes-64}
                </section>
                {/block:PostNotes}
            </article>
            {/block:Posts}
        </main>

        {block:Pagination}
        <nav class="pagination">
            <div>
                {block:PreviousPage}
                <a href="{PreviousPage}">&larr; {lang:Newer}</a>
                {/block:PreviousPage}
            </div>
            <div>
                {block:NextPage}
                <a href="{NextPage}">{lang:Older} &rarr;</a>
                {/block:NextPage}
            </div>
        </nav>
        {/block:Pagination}

        {block:PermalinkPagination}
        <nav class="pagination">
            <div>
                {block:PreviousPost}
                <a href="{PreviousPost}">&larr; {lang:Newer}</a>
                {/block:PreviousPost}
            </div>
            <div>
                {block:NextPost}
                <a href="{NextPost}">{lang:Older} &rarr;</a>
                {/block:NextPost}
            </div>
        </nav>
        {/block:PermalinkPagination}

        {block:DayPagination}
        <nav class="pagination">
            <div>
                {block:NextDayPage}
                <a href="{NextDayPage}">&larr; {lang:Newer}</a>
                {/block:NextDayPage}
            </div>
            <div>
                {block:PreviousDayPage}
                <a href="{PreviousDayPage}">{lang:Older} &rarr;</a>
                {/block:PreviousDayPage}
            </div>
        </nav>
        {/block:DayPagination}

        <footer>
            &copy; {CopyrightYears} {Title}
        </footer>
    </div>
</body>
</html>
