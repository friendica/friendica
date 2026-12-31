# Themes

The default Theme in Friendica is called [frio](https://github.com/friendica/friendica/tree/stable/view/theme/frio).

Open `Settings > Display > Custom Theme Settings` adjust the Theme to your liking. Select your preferred Appearance - light, dark or black - and your favorite Accent color. Click `Submit` to save your changes.

The `Custom` Appearance allows to tweak the themes CSS and set colors for UI elements. So called `schemestrings` can be shared between users.

In the `General Theme Settings` you can also find the [vier](https://github.com/friendica/friendica/tree/stable/view/theme/vier) Theme, which precedes frio and is no longer officially maintained.

## Themes for your blog

Friendica can display your public posts as a blog at `https://your.domain/~nickname`.
The blog has its own pages for single posts, for hashtags and for each day.
Your regular profile at `https://your.domain/profile/nickname` doesn't change.

Open `Settings > Blog Theme` to select one of the themes that the administration of your node provides.
You can also upload the HTML file of a theme that was made for Tumblr.
The file can have a size of up to 512 KB, and you can store one uploaded theme at a time.

Most themes have options for texts, links, images, colors and the layout.
They are listed below the selection once you have saved the theme.
You can choose images from your photo albums, upload new ones there or enter the address of an image.
Uploaded images become public when you save the options.
Friendica only stores the values that differ from the theme, and it keeps them when you upload a new version of your theme.
Use `Reset all options to the values of the theme` when you upload a different one.

Scripts, forms and embedded frames are blocked, so that a theme can't access the session of your visitors.
Themes that need JavaScript to display their content don't work.
The like and reblog buttons of a theme lead to the page where visitors can interact with the post.
Friendica has nothing that corresponds to the questions, submissions, chat and quote posts, related posts and play counts of Tumblr, so these parts of a theme stay empty.
Links to the pages for questions, submissions, liked posts, the archive and random posts are removed.
The same applies to search fields, embedded frames and links to follow a blog on Tumblr.
Images, fonts and stylesheets can be loaded from other servers, which then see the IP address of your visitors.
