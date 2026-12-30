<!DOCTYPE html>
<html lang="{block:Chinese}zh{/block:Chinese}{block:Dutch}nl{/block:Dutch}{block:English}en{/block:English}{block:French}fr{/block:French}{block:German}de{/block:German}{block:Hindi}hi{/block:Hindi}{block:Indonesian}id{/block:Indonesian}{block:Italian}it{/block:Italian}{block:Japanese}ja{/block:Japanese}{block:Korean}ko{/block:Korean}{block:Polish}pl{/block:Polish}{block:Portuguese}pt{/block:Portuguese}{block:Russian}ru{/block:Russian}{block:Spanish}es{/block:Spanish}{block:Turkish}tr{/block:Turkish}">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="select:Color scheme" content="(prefers-color-scheme: dark)" title="Automatic">
	<meta name="select:Color scheme" content="not all" title="Light">
	<meta name="select:Color scheme" content="all" title="Dark">
	<meta name="color:Accent" content="#1872a2">
	<meta name="color:Accent in dark mode" content="#7cc0e6">
	<meta name="font:Body" content="Georgia, serif">
	<meta name="if:Show avatar" content="1">
	<meta name="if:Show header image" content="1">
	<meta name="if:Show tags" content="1">
	<title>{Title}{block:TagPage} - #{Tag}{/block:TagPage}{block:PostSummary} - {PostSummary}{/block:PostSummary}</title>
	{block:Description}<meta name="description" content="{MetaDescription}">{/block:Description}
	<link rel="icon" href="{Favicon}">
	<link rel="alternate" type="application/atom+xml" title="{Title}" href="{RSS}">
	<style>
		:root { color-scheme: light; --page: #f5f5f3; --card: #fff; --text: #2b2b2b; --muted: #666; --line: #ddd; --accent: {color:Accent}; }
		@media {select:Color scheme} {
			:root { color-scheme: dark; --page: #1b1c1e; --card: #26282b; --text: #e4e4e4; --muted: #a0a0a0; --line: #3c3f43; --accent: {color:Accent in dark mode}; }
		}
		* { box-sizing: border-box; }
		body { margin: 0; background: var(--page); color: var(--text); font: 18px/1.6 {font:Body}; overflow-wrap: break-word; }
		a { color: var(--accent); }
		img, video { max-width: 100%; height: auto; }
		audio { width: 100%; }
		pre { overflow-x: auto; }
		blockquote { margin: 1em 0; padding-left: 1em; border-left: 3px solid var(--line); }
		summary { cursor: pointer; }
		.page { max-width: 700px; margin: 0 auto; padding: 0 16px 32px; }
		.banner { display: block; width: 100%; max-height: 280px; object-fit: cover; }
		.blog { padding: 32px 0; text-align: center; }
		.blog h1 { margin: 8px 0; font-size: 2em; line-height: 1.2; }
		.blog h1 a { color: inherit; text-decoration: none; }
		.avatar { width: 96px; height: 96px; border-radius: 50%; }
		.post { margin-bottom: 24px; padding: 24px; background: var(--card); border: 1px solid var(--line); border-radius: 6px; }
		.post h2 { margin-top: 0; line-height: 1.3; }
		.post > a > img, .photoset img { display: block; margin: 0 auto 12px; }
		.meta, .notes time { color: var(--muted); font-size: .8em; }
		.post > .meta { margin-top: 16px; }
		.tags a { margin-right: 8px; }
		.notes { margin: 24px 0 0; padding: 0; list-style: none; }
		.notes .avatar { width: 24px; height: 24px; vertical-align: middle; }
		.note { padding: 12px 0; border-top: 1px solid var(--line); }
		.pagination { display: flex; justify-content: space-between; gap: 16px; }
		.pagination .older { margin-left: auto; }
	</style>
</head>
<body>
	{block:IfShowHeaderImage}{block:ShowHeaderImage}<img class="banner" src="{HeaderImage}" alt="">{/block:ShowHeaderImage}{/block:IfShowHeaderImage}
	<div class="page">
		<header class="blog">
			{block:IfShowAvatar}<a href="{BlogURL}"><img class="avatar" src="{PortraitURL-128}" alt="{Title}"></a>{/block:IfShowAvatar}
			<h1><a href="{BlogURL}">{Title}</a></h1>
			{block:Description}<div>{Description}</div>{/block:Description}
			{block:HasPages}<nav>{block:Pages}<a href="{URL}">{Label}</a> {/block:Pages}</nav>{/block:HasPages}
		</header>
		<main>
			{block:TagPage}<h2>#{Tag}</h2>{/block:TagPage}
			{block:DayPage}<h2>{Year}-{MonthNumberWithZero}-{DayOfMonthWithZero}</h2>{/block:DayPage}
			{block:Posts}
			<article class="post {PostType}">
				{block:RebloggedFrom}<p class="meta">&#8634; <a href="{ReblogParentURL}">{ReblogParentTitle}</a></p>{/block:RebloggedFrom}
				{block:Text}{block:Title}<h2><a href="{Permalink}">{Title}</a></h2>{/block:Title}{Body}{/block:Text}
				{block:Photo}<a href="{Permalink}"><img src="{PhotoURL-1280}" width="{PhotoWidth-1280}" height="{PhotoHeight-1280}" alt="{PhotoAlt}"></a>{block:Caption}{Caption}{/block:Caption}{/block:Photo}
				{block:Photoset}<div class="photoset">{block:Photos}<img src="{PhotoURL-1280}" alt="{PhotoAlt}" loading="lazy">{/block:Photos}</div>{block:Caption}{Caption}{/block:Caption}{/block:Photoset}
				{block:Link}<h2><a href="{URL}">{Name}</a></h2>{block:Host}<p class="meta">{Host}</p>{/block:Host}{block:Description}{Description}{/block:Description}{/block:Link}
				{block:Video}{Video-700}{block:Caption}{Caption}{/block:Caption}{/block:Video}
				{block:Audio}{AudioEmbed}{block:Caption}{Caption}{/block:Caption}{/block:Audio}
				<p class="meta">
					{block:Date}<a href="{Permalink}">{Year}-{MonthNumberWithZero}-{DayOfMonthWithZero}</a>{/block:Date}
					&middot; {LikeButton} {block:NoteCount}{NoteCount}{/block:NoteCount} {ReblogButton}
				</p>
				{block:IfShowTags}{block:HasTags}<p class="meta tags">{block:Tags}<a href="{TagURL}">#{Tag}</a>{/block:Tags}</p>{/block:HasTags}{/block:IfShowTags}
				{block:PostNotes}{PostNotes}{/block:PostNotes}
			</article>
			{/block:Posts}
		</main>
		{block:Pagination}
		<nav class="pagination">
			{block:PreviousPage}<a href="{PreviousPage}" rel="prev">&larr; {lang:Newer posts}</a>{/block:PreviousPage}
			{block:NextPage}<a class="older" href="{NextPage}" rel="next">{lang:Older posts} &rarr;</a>{/block:NextPage}
		</nav>
		{/block:Pagination}
		{block:DayPagination}
		<nav class="pagination">
			{block:NextDayPage}<a href="{NextDayPage}">&larr; {lang:Next day}</a>{/block:NextDayPage}
			{block:PreviousDayPage}<a class="older" href="{PreviousDayPage}">{lang:Previous day} &rarr;</a>{/block:PreviousDayPage}
		</nav>
		{/block:DayPagination}
		{block:PermalinkPagination}
		<nav class="pagination">
			{block:PreviousPost}<a href="{PreviousPost}">&larr; {lang:Newer post}</a>{/block:PreviousPost}
			{block:NextPost}<a class="older" href="{NextPost}">{lang:Older post} &rarr;</a>{/block:NextPost}
		</nav>
		{/block:PermalinkPagination}
	</div>
</body>
</html>
