<html lang="{block:Chinese}zh{/block:Chinese}{block:Dutch}nl{/block:Dutch}{block:English}en{/block:English}{block:French}fr{/block:French}{block:German}de{/block:German}{block:Hindi}hi{/block:Hindi}{block:Indonesian}id{/block:Indonesian}{block:Italian}it{/block:Italian}{block:Japanese}ja{/block:Japanese}{block:Korean}ko{/block:Korean}{block:Polish}pl{/block:Polish}{block:Portuguese}pt{/block:Portuguese}{block:Russian}ru{/block:Russian}{block:Spanish}es{/block:Spanish}{block:Turkish}tr{/block:Turkish}">
<head>
    <title>{Title}{block:PostSummary} - {PostSummary}{/block:PostSummary}</title>
    <link rel="shortcut icon" href="{Favicon}">
    <link rel="apple-touch-icon" href="{Favicon}">
    <link rel="alternate" type="application/rss+xml" href="{RSS}">
    {block:Description}<meta name="description" content="{MetaDescription}"/>{/block:Description}
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {block:Hidden}
    <!-- Theme options -->
    <meta name="font:Body" content="Helvetica">
    <meta name="color:Background" content="#181818">
    <meta name="color:Border" content="#d3d3d3">
    <meta name="color:Text" content="#ffffff">
    <meta name="color:Link" content="#3ebfff">
    <meta name="color:Meta link" content="#aaaaaa">
    {/block:Hidden}
    <style>
        body {
            font-family: {font:Body};
            color: {color:Text};
            background-color: {color:Background};
            margin: 0; padding: 0;
        }
        #blog {
            font-size: 14px; line-height: 1.5em;
            word-wrap: break-word;
            max-width: 500px;
            margin: 0 auto; padding: 20px;
        }
        #blog > * { margin-bottom: 5em; }
        #blog > footer { margin-bottom: 2em; }

        a { color: {color:Link}; }
        nav a {
            text-decoration: none;
            text-transform: lowercase;
            display: inline-block;
            padding: 10px;
            margin-right: 5px;
            margin-bottom: 5px;
            border: solid 1px {color:Link};
        }
        nav ul { margin: 0; padding: 0; }
        nav ul li { display: inline; }

        article header {
            margin-bottom: 10px;
        }
        article header a,
        a.tag,
        .high-res-url a {
            text-decoration: none;
            color: {color:Meta link};
            border-bottom: dotted 1px;
        }
        article .source { text-transform: lowercase; }
        article footer { margin-top: 10px; }
        article iframe {
            max-width: 100%;
        }
        article img {
            max-width: 100%; height: auto;
            vertical-align: bottom;
        }
        article img.photo, img.album-art {
            -webkit-box-shadow: 2px 2px 2px 0px rgba(0,0,0,0.75);
            -moz-box-shadow: 2px 2px 2px 0px rgba(0,0,0,0.75);
            box-shadow: 2px 2px 2px 0px rgba(0,0,0,0.75);
            background-color: #ccc;
        }

        .high-res-url { font-size: 80%; margin-right: 0.5em; }
        figure { margin: 0; }
        figure.photoset figure figcaption { margin: 5px 0 15px 0; }
        figure.photoset { counter-reset: high-res-url; }
        figure.photoset .high-res-url { display: inline-block; }
        figure.photoset .high-res-url::before {
            counter-increment: high-res-url;
            content: counter(high-res-url) ".";
        }
        blockquote {
            margin: 5px 0; padding-left: 10px;
            border-left: 4px solid {color:Border};
        }
        blockquote footer:before {
            float: left;
            content: '\2014\a0'; /* &mdash;&nbsp; */
        }
        pre { white-space: pre-wrap; }

        a.tag {
            margin-right: 0.5em;
        }
        a.tag:before {
            display: inline-block;
            content: '#';
        }

        #prev:after { content: '\a0\ab'; } /* &nbsp;&laquo; */
        #next:after { content: '\a0\bb'; } /* &nbsp;&raquo; */

        img.album-art { float: left; margin: 0 10px 10px 0; }
        .audio ul.info { list-style: none; padding: 0; }
        .clearfix { overflow: auto; }

        .notes { margin-top: 50px; font-size: 85%; }
        img.avatar {
            -webkit-box-shadow: none;
            -moz-box-shadow: none;
            box-shadow: none;
            vertical-align: text-bottom;
        }
        li.note a.avatar_frame { vertical-align: middle; margin-right: 5px; }
        li.more_notes_link_container { list-style-type: none; }
        .tumblr_video_container {
            width: auto !important;
        }
    </style>
    <style>{CustomCSS}</style>
</head>
<body>
<div id="blog">
<header>
    <h1><a href="{BlogURL}">{Title}</a></h1>
    <p>{Description}</p>
    <nav>
        <ul>
            <li><a href="/archive">{lang:Archive}</a></li>
            {block:AskEnabled}<li><a href="/ask">{AskLabel}</a></li>{/block:AskEnabled}
            {block:HasPages}{block:Pages}
            <li><a href="{URL}">{Label}</a></li>
            {/block:Pages}{/block:HasPages}
        </ul>
    </nav>
</header>

{block:TagPage}<section>{lang:TagResultCount posts tagged Tag 3}</section>{/block:TagPage}
{block:DayPage}<section>{lang:Posted on DayOfWeek Month DayOfMonth Year 3}</section>{/block:DayPage}
{block:SearchPage}
<section>
    {lang:SearchResultCount results}{block:NoSearchResults}{lang:No results found}{/block:NoSearchResults}:
    <a href="/search/{URLSafeSearchQuery}">{SearchQuery}</a>
</section>
{/block:SearchPage}

{block:Posts}
<article class="{PostType}">
    {block:Date}
    <header>
        <a href="{Permalink}"
                title="{Year}-{MonthNumberWithZero}-{DayOfMonthWithZero} {24HourWithZero}:{Minutes}:{Seconds}.{Beats}">
            {ShortMonth} {DayOfMonth}, {ShortYear}</a>
        {block:NoteCount}&ndash; {NoteCountWithLabel}{/block:NoteCount}
        {block:ContentSource}
        <span class="source">
            &ndash; {lang:Source}
            <a href="{SourceURL}" title="{lang:Source}">{SourceTitle}</a>
        </span>
        {/block:ContentSource}
        {block:RebloggedFrom}
        <span class="source">
            &ndash; {lang:Via}
            <a href="{ReblogParentURL}" title="{lang:Reblogged from ReblogParentTitle}">{ReblogParentName}</a>
            /
            <a href="{ReblogRootURL}" title="{lang:Originally from ReblogRootTitle}">{ReblogRootName}</a>
        </span>
        {/block:RebloggedFrom}
    </header>
    {/block:Date}

    {block:Text}
    <section>
        {block:Title}<h3>{Title}</h3>{/block:Title}
        {Body}
    </section>
    {/block:Text}

    {block:Photo}
    <figure>
        {block:LinkURL}<a href="{LinkURL}">{/block:LinkURL}
        <img class="photo" src="{PhotoURL-500}" alt="{PhotoAlt}" width="{PhotoWidth-500}" height="{PhotoHeight-500}" />
        {block:LinkURL}</a>{/block:LinkURL}
        <br>
        <span class="high-res-url"><a target="_blank" href="{PhotoURL-HighRes}">{PhotoWidth-HighRes}x{PhotoHeight-HighRes}</a></span>
        {block:Caption}<figcaption>{Caption}</figcaption>{/block:Caption}
    </figure>
    {/block:Photo}

    {block:Photoset}
    <figure class="photoset" data-layout="{PhotosetLayout}">
        {Photoset-500}
        {block:Photos}
        <span class="high-res-url"><a target="_blank" href="{PhotoURL-HighRes}">{PhotoWidth-HighRes}x{PhotoHeight-HighRes}</a></span>
        {/block:Photos}
        {block:Caption}<figcaption>{Caption}</figcaption>{/block:Caption}
    </figure>
    {/block:Photoset}

    {block:Quote}
    <blockquote>
        {Quote}
        {block:Source}<footer>{Source}</footer>{/block:Source}
    </blockquote>
    {/block:Quote}

    {block:Link}
    <h3><a href="{URL}" {Target}>{Name}</a></h3>
    {block:Description}<section>{Description}</section>{/block:Description}
    {/block:Link}

    {block:Chat}
    {block:Title}<h3>{Title}</h3>{/block:Title}
    <ul>
        {block:Lines}<li>{block:Label}<strong>{Label}</strong>{/block:Label} {Line}</li>{/block:Lines}
    </ul>
    {/block:Chat}

    {block:Video}
    <figure>
        {Video-500}
        {block:Caption}<figcaption>{Caption}</figcaption>{/block:Caption}
    </figure>
    {/block:Video}

    {block:Audio}
    <figure>
        <div class="clearfix">
            {block:AlbumArt}
            <img class="album-art" width="100" height="100" src="{AlbumArtURL}" alt="{Album}">
            {/block:AlbumArt}
            {AudioPlayerBlack}
            <ul class="info">
                {block:TrackName}<li><strong>{TrackName}</strong></li>{/block:TrackName}
                {block:Artist}<li>{Artist}</li>{/block:Artist}
                {block:Album}<li>{Album}</li>{/block:Album}
            </ul>
        </div>
        {block:Caption}<figcaption>{Caption}</figcaption>{/block:Caption}
    </figure>
    {/block:Audio}

    {block:Date}
    <footer>
        {block:HasTags}
        {block:Tags}<a class="tag" href="{TagURL}">{Tag}</a> {/block:Tags}
        {/block:HasTags}
        {block:PostNotes}{PostNotes}{/block:PostNotes}
    </footer>
    {/block:Date}
</article>
{/block:Posts}

{block:Pagination}
<nav class="pagination">
    <ul>
        {block:PreviousPage}
        <li><a id="prev" href="{PreviousPage}">{lang:Newer}</a></li>
        {/block:PreviousPage}
        {block:NextPage}
        <li><a id="next" href="{NextPage}">{lang:Older}</a></li>
        {/block:NextPage}
    </ul>
    <ul>
        {block:JumpPagination length="10"}
        {block:CurrentPage}
        <li><a href=""><strong>{PageNumber}/{TotalPages}</strong></a></li>
        {/block:CurrentPage}
        {block:JumpPage}<li><a href="{URL}">{PageNumber}</a></li>{/block:JumpPage}
        {/block:JumpPagination}
    </ul>
</nav>
{/block:Pagination}

{block:DayPagination}
<nav class="pagination">
    <ul>
        {block:PreviousDayPage}
        <li><a id="prev" href="{PreviousDayPage}">{lang:Previous day}</a></li>
        {/block:PreviousDayPage}
        {block:NextDayPage}
        <li><a id="next" href="{NextDayPage}">{lang:Next day}</a></li>
        {/block:NextDayPage}
    </ul>
</nav>
{/block:DayPagination}

</div>
</body>
</html>
