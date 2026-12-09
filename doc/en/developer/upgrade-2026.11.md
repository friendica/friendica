Upgrade from 2026.08 to 2026.11
===============================

All notable changes to **Friendica** will be documented in this file.
As an *Addon or Theme maintainer* you can inform yourself about all breaking changes and deprecations.

This project [promises Backward Compatibility](help/developer/index#backward-compatibility).

Mandatory (Breaking changes)
----------------------------

This section contains backward compatibility breaks, make sure your code is compatible with these entries before upgrading.

- Old class names don't work everywhere, see the deprecation of the old class names below.

   - Type checks (`instanceof`, `is_a()`, parameter and return types) with the old name of a class only match after that old name was used once, e.g. `function f(\Friendica\Model\Item $item)` throws a `TypeError`.
     Old names of interfaces and exceptions work, also in `catch`.
   - Comparisons of class name strings never match, e.g. `$event->getModuleClass() === \Friendica\Module\Home::class` or `get_class($object)`.
   - A rule's `substitutions` don't apply to a constructor parameter typed with an old name, it gets the instance of the new name's rule.

- Removed `\Friendica\Security\ExAuth`, `\Friendica\Util\PidFile` and `\Friendica\App::processEjabberd()`.

   The ejabberd external auth now runs as `bin/console.php auth_ejabberd` (`\Friendica\Delivery\Console\EJabberdAuthDaemon` with `\Friendica\Feature\Auth\EJabberdAuth`).
   The config key `jabber.lockpath` is no longer used.

- Removed `\Friendica\Content\Conversation\ActivityFormatter` and `\Friendica\DI::activityFormatter()` without replacement.

   The interactions with a post are shown by the module `\Friendica\Delivery\Module\Item\Interactions` now.

- Removed the module `\Friendica\Module\Profile\Media`.

   The media of a profile are shown by `\Friendica\Delivery\Module\Profile\Posts` with the filter `media`.

- `\Friendica\Content\Post\Repository\PostMedia::getAudioAttachment()` requires the user id as second argument.

   ```php
   // Before
   $html = $postMediaRepository->getAudioAttachment($postMedia);
   // After
   $html = $postMediaRepository->getAudioAttachment($postMedia, $uid);
   ```

- `\Friendica\BaseModule::getContactFilterTabs()` is no longer static.

   ```php
   // Before
   $tabs = static::getContactFilterTabs($baseUrl, $current, $displayCommonTab);
   // After
   $tabs = $this->getContactFilterTabs($baseUrl, $current, $displayCommonTab);
   ```

- The parameter `$notifyNewPosts` of `\Friendica\Contact\LocalRelationship\Entity\LocalRelationship::__construct()` is an `int` now.

   Pass one of the `\Friendica\Model\Contact::NOTIFY_NEW_POSTS_*` constants instead of a `bool`.

- The constructors of `\Friendica\Object\Api\Mastodon\Account` and `\Friendica\Object\Api\Mastodon\Status` have new required parameters.

   `Account` requires `string $note` as fifth argument.
   `Status` requires `string $content` after `$friendica`, which moves `$quote`, `$poll` and `$emojis` one position back.
   Create these objects with the factories in `\Friendica\Factory\Api\Mastodon` instead.

- The values of these constants changed. Use the constant, not its value:

   - `\Friendica\Protocol\ActivityPub::CONTEXT`
   - `\Friendica\App\Mode::BACKEND_CONTENT_TYPES`
   - `\Friendica\App\Router::ALLOWED_METHODS`
   - `\Friendica\Database\PostUpdate::VERSION`
   - `\Friendica\App::VERSION` (deprecated, see below)

- Modules that inherited the constructor of `\Friendica\BaseModule`, `\Friendica\Module\BaseApi` or `\Friendica\Module\BaseSettings` have their own constructor now, e.g. with a new `\Friendica\Delivery\Content\Widget\SidebarMenu`.

   The constructors of the base classes are unchanged. Modules are loaded via DI, don't instantiate them with `new`.

- Removed `\Friendica\Security\OAuth::existsTokenForUser()`. Use `\Friendica\Security\OAuth::getTokenForUser()` and check the result instead.

   ```php
   // Before
   if (OAuth::existsTokenForUser($application, $uid)) { … }
   // After
   if (OAuth::getTokenForUser($application, $uid)) { … }
   ```

- `\Friendica\Core\System::externalRedirect()`, `\Friendica\App\BaseURL::redirect()` and `\Friendica\AppHelper::redirect()` have the return type `never`.

   Overriding methods must declare it.

- The parameter `$gsid` of `\Friendica\Moderation\Factory\Report::createFromReportsRequest()` accepts `null` now.

- New optional parameters on methods that can be overridden.

   Callers need no change, but overriding methods must add the new parameter:

   - `\Friendica\Content\Item::expandTags()` and `finalizePost()`: `$groupPost`
   - `\Friendica\Model\Contact::getPostsFromId()`: `$only_quotes`
   - `\Friendica\Model\Contact::getThreadsFromId()`: `$only_original`
   - `\Friendica\Model\Item::performActivity()`: `$reaction`
   - `\Friendica\Model\Post\Content::getURIIdListBySearch()` and `\Friendica\Model\Tag::getURIIdListByTag()`: `$first_uriid`
   - `\Friendica\Module\Item\Display::getDisplayData()`: `$highlightUriId`
   - `\Friendica\Protocol\ActivityPub::fetchOutbox()`: `$latest`

- `\Friendica\Database\Database::__construct()` takes an `IDatabasePlatform` as fourth parameter.

   Get `Database` from the DI container instead of creating it yourself.

- Removed the file `view/theme/frio/config.php`.

   The theme `frio` is a bootstrap theme now (`view/theme/frio/bootstrap.php`, class `\FriendicaThemes\Frio\FrioTheme`) and listens to events instead of registering hooks.
   Its hook functions are deprecated, see below. Listen to the events `ContactPhotoMenuEvent`, `DisplayItemEvent`, `ItemPhotoMenuEvent`, `NavInfoEvent` and `PreparePostEndEvent` to change what `frio` changes.
   The schemes in `view/theme/frio/scheme/` and the constants `FRIO_*` in `view/theme/frio/theme.php` are unchanged.

   With `config.php` its functions `theme_content()`, `theme_post()`, `theme_admin()`, `theme_admin_post()` and `frio_form()` are gone too.
   A child theme that loads this file or calls one of the functions above ends in a fatal error.
   A child theme without settings of its own still gets the user settings of `frio`.
   `\Friendica\Core\Theme::getConfigFile()` returns `null` for `frio` and its child themes without a `config.php`.

- Hook rows registered by a theme with a `bootstrap.php` are ignored.

   A theme with a `bootstrap.php` returns a `\Friendica\Delivery\Theme\ThemeBootstrap` and is started by the `\Friendica\Delivery\Theme\ThemeManager`.
   Themes with only a `theme.php` (like `vier`) work as before.

Optional (Deprecations)
-----------------------

This section contains deprecation notices. This changes will become mandatory in a future release.

- Deprecated the functions `frio_init()`, `frio_install()`, `frio_item_photo_links()`, `frio_item_photo_menu()`, `frio_contact_photo_menu()`, `frio_remote_nav()` and `frio_display_item()` in `view/theme/frio/theme.php`, they will be removed in a future release.

   A child theme with only a `theme.php` can keep calling them from its own hooks, it has to load `view/theme/frio/theme.php` as before.
   All but `frio_install()` still do what they did, `frio_install()` does nothing because `frio` registers no hooks anymore.
   A theme with a `bootstrap.php` listens to the events `ContactPhotoMenuEvent`, `DisplayItemEvent`, `ItemPhotoMenuEvent`, `NavInfoEvent` and `PreparePostEndEvent` instead.

- Deprecated `\Friendica\Core\Hook::delete()`, it will be removed in a future release. Use `\Friendica\Base\Hooks\Hook::unregister()` to remove a hook, there is no replacement for other conditions.

- Deprecated `\Friendica\App::VERSION` will be removed in a future release. Use `\Friendica\App::version()` instead.

   The `VERSION` file is the only source of the version now.
   `App::VERSION` is no longer updated and keeps the value `2026.11-dev`.
   In templates use `{{$VERSION}}` instead of `{{constant('\Friendica\App::VERSION')}}`.

- Deprecated `bin/auth_ejabberd.php` will be removed in a future release. Use `bin/console.php auth_ejabberd` instead.

- Deprecated the MySQLi database driver and the config key `database.disable_pdo`, both will be removed in a future release. Use the PDO MySQL extension (`pdo_mysql`).

- Deprecated the old class names below `\Friendica\`, they will be removed in a future release. Use the new names in the tier namespaces `Base`, `Domain`, `Feature` and `Delivery`.

   Every class moved, except `\Friendica\App` and `\Friendica\DI`, e.g. `\Friendica\Model\Item` is `\Friendica\Domain\Post\Item` and `\Friendica\Core\Hook` is `\Friendica\Base\Hooks\Hook`.
   The full list is in `static/legacy-class-map.php`.
   The dependency injection translates old names, also in an addon's `dependencies.config.php` or `strategies.config.php`; those files trigger a deprecation notice.
   Old names of interfaces and exceptions don't trigger a deprecation notice, they are aliased on every request.
   The scripts in `bin/dev/tier-namespaces/` rename them in an addon:

   ```sh
   TIERNS_MAP=/tmp/map.json python3 bin/dev/tier-namespaces/map.py <checkout of the last release>
   php bin/dev/tier-namespaces/rewrite.php . /tmp/map.json addon/<name>
   ```

- Deprecated the legacy hooks `<old module class>_mod_content`, they will be removed together with the old class names.

   `Friendica\Module\Home_mod_content` is called right after `Friendica\Delivery\Module\Home_mod_content`; register the new name.
