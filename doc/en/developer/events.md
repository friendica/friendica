# Events

Friendica uses the PSR-14 EventDispatcher for extensibility. Addons and themes can subscribe to events to modify data or react to application state changes.

> **Note:** All events are currently marked `@internal` and are not part of the public API yet. Addons cannot register PSR-14 listeners until a registration mechanism exists. Until then, addons keep using legacy hooks, which are still called through the `HookEventBridge`. This page documents the events so that they can be used once registration is possible.

## Migrating from Hooks

Legacy hooks registered via `\Friendica\Base\Hooks\Hook::register()` are still supported through the `HookEventBridge`. In the future, addons will be able to use PSR-14 events directly.

| Legacy Hook | Event Class |
|-------------|-------------|
| `init_1` | `\Friendica\Base\Event\InitEvent` |
| `home_init` | `\Friendica\Base\Event\HomeInitEvent` |
| `logging_out` | `\Friendica\Base\Event\LoggingOutEvent` |
| `display_item` | `\Friendica\Base\Event\DisplayItemEvent` |
| `post_local` | `\Friendica\Base\Event\InsertPostLocalEvent` |
| `post_local_start` | `\Friendica\Base\Event\InsertPostLocalStartEvent` |
| `post_local_end` | `\Friendica\Base\Event\InsertPostLocalEndEvent` |
| `post_remote` | `\Friendica\Base\Event\InsertPostRemoteEvent` |
| `post_remote_end` | `\Friendica\Base\Event\InsertPostRemoteEndEvent` |
| `prepare_body_init` | `\Friendica\Base\Event\PreparePostStartEvent` |
| `prepare_body_content_filter` | `\Friendica\Base\Event\PreparePostFilterContentEvent` |
| `prepare_body` | `\Friendica\Base\Event\PreparePostEvent` |
| `prepare_body_final` | `\Friendica\Base\Event\PreparePostEndEvent` |
| `put_item_in_cache` | `\Friendica\Base\Event\CacheItemEvent` |
| `check_item_notification` | `\Friendica\Base\Event\CheckItemNotificationEvent` |
| `conversation_start` | `\Friendica\Base\Event\ConversationStartEvent` |
| `item_by_link` | `\Friendica\Base\Event\FetchItemByLinkEvent` |
| `tagged` | `\Friendica\Base\Event\ItemTaggedEvent` |
| `item_photo_menu` | `\Friendica\Base\Event\ItemPhotoMenuEvent` |
| `directory_item` | `\Friendica\Base\Event\DirectoryItemEvent` |
| `notifier_end` | `\Friendica\Base\Event\NotifierEndEvent` |
| `login_hook` | `\Friendica\Base\Event\LoginFormEvent` |
| `logged_in` | `\Friendica\Base\Event\LoggedInEvent` |
| `authenticate` | `\Friendica\Base\Event\AccountAuthenticateEvent` |
| `register_form` | `\Friendica\Base\Event\AccountRegisterFormEvent` |
| `register_post` | `\Friendica\Base\Event\AccountRegisterPostEvent` |
| `register_account` | `\Friendica\Base\Event\AccountRegisterEvent` |
| `remove_user` | `\Friendica\Base\Event\AccountRemoveEvent` |
| `magic_auth_success` | `\Friendica\Base\Event\MagicAuthSuccessEvent` |
| `zrl_init` | `\Friendica\Base\Event\ZrlInitEvent` |
| `load_config` | `\Friendica\Base\Event\ConfigLoadedEvent` |
| `route_collection` | `\Friendica\Base\Event\CollectRoutesEvent` |
| `<module>_mod_init` | `\Friendica\Base\Event\ModuleInitEvent` |
| `<module>_mod_post` | `\Friendica\Base\Event\ModulePostEvent` |
| `<Module class>_mod_content` | `\Friendica\Base\Event\ModuleContentEvent` |
| `<module>_post_recipient` | `\Friendica\Base\Event\ModulePostRecipientEvent` |

See the individual event documentation below for the full list.

## Current Events

### `\Friendica\Base\Event\InitEvent`

Fired when Friendica is initialized.

**Contained data:** None (notification-only event).

### `\Friendica\Base\Event\HomeInitEvent`

Fired once the home page is visited.

**Contained data:** None (notification-only event).

### `\Friendica\Base\Event\LoggingOutEvent`

Fired when a user is logging out.

**Contained data:** None (notification-only event).

### `\Friendica\Base\Event\WorkerJobStartEvent`

Fired when the worker is about to execute a queue entry. Long running workers use it to drop per-request caches. There is no legacy hook for this event.

**Contained data:** None (notification-only event).

### `\Friendica\Base\Event\AccountAuthenticateEvent`

Fired when a user attempts to login.

**Contained data:**
- `getUsername(): string` — the supplied username
- `getPassword(): string` — the supplied password
- `isAuthenticated(): bool` — set to true to authenticate the user
- `getUserRecordArray(): ?array` — successful authentication must also return a valid user record

**Modifiable:**
- `setAuthenticated(bool $authenticated): void` — set to true to authenticate
- `setUserRecordArray(?array $userRecord): void` — set the user record on success

### `\Friendica\Base\Event\AccountRegisterFormEvent`

Fired when the registration form is displayed.

**Contained data:**
- `getMarkupTemplate(): string` — the template markup (before macro replacement)

**Modifiable:**
- `setMarkupTemplate(string $template): void` — change the template markup

### `\Friendica\Base\Event\AccountRegisterPostEvent`

Fired when the registration form is submitted.

**Contained data:**
- `getPostArray(): array` — the submitted POST data

**Modifiable:**
- `setPostArray(array $post): void` — change the POST data

### `\Friendica\Base\Event\AccountRegisterEvent`

Fired when a new user account has been registered.

**Contained data:**
- `getUserId(): int` — the user ID

**Modifiable:**
- `setUserId(int $uid): void` — change the user ID

### `\Friendica\Base\Event\AccountRemoveEvent`

Fired when a user account is being removed.

**Contained data:**
- `getUserArray(): array` — the user record array

**Modifiable:**
- `setUserArray(array $user): void` — change the user record

### `\Friendica\Base\Event\LoggedInEvent`

Fired when a user has logged in.

**Contained data:**
- `getRecordArray(): array` — the user record array

**Modifiable:**
- `setRecordArray(array $record): void` — change the user record

### `\Friendica\Base\Event\LoginFormEvent`

Fired when the login form is displayed.

**Contained data:**
- `getHtml(): string` — the login form HTML

**Modifiable:**
- `setHtml(string $html): void` — change the login form HTML

### `\Friendica\Base\Event\MagicAuthSuccessEvent`

Fired when a magic-auth (OpenWebAuth) was successful.

**Contained data:**
- `getVisitorArray(): array` — the visitor contact array
- `getUrl(): string` — the query string of the request

**Modifiable:**
- `setVisitorArray(array $visitor): void` — change the visitor array

### `\Friendica\Base\Event\ZrlInitEvent`

Fired when a ZRL init is triggered.

**Contained data:**
- `getZrlUrl(): string` — the ZRL URL
- `getUrl(): string` — the command URL

### `\Friendica\Base\Event\InsertPostLocalEvent`

Fired when a local post is being inserted.

**Contained data:**
- `getItemArray(): array` — the item record array

**Modifiable:**
- `setItemArray(array $item): void` — change the item record

### `\Friendica\Base\Event\InsertPostLocalStartEvent`

Fired when a local post is being created, before any processing.

**Contained data:**
- `getRequestArray(): array` — the request data

**Modifiable:**
- `setRequestArray(array $request): void` — change the request data

### `\Friendica\Base\Event\InsertPostLocalEndEvent`

Fired after a local post has been inserted.

**Contained data:**
- `getItemArray(): array` — the item record array

**Modifiable:**
- `setItemArray(array $item): void` — change the item record

### `\Friendica\Base\Event\InsertPostRemoteEvent`

Fired when a remote post is being inserted locally.

**Contained data:**
- `getItemArray(): array` — the item record array

**Modifiable:**
- `setItemArray(array $item): void` — change the item record

### `\Friendica\Base\Event\InsertPostRemoteEndEvent`

Fired after a remote post has been inserted locally.

**Contained data:**
- `getItemArray(): array` — the item record array

**Modifiable:**
- `setItemArray(array $item): void` — change the item record

### `\Friendica\Base\Event\PreparePostStartEvent`

Fired before a post is being prepared for display.

**Contained data:**
- `getItemArray(): array` — the item record array

**Modifiable:**
- `setItemArray(array $item): void` — change the item record

### `\Friendica\Base\Event\PreparePostFilterContentEvent`

Fired before content filtering is applied to a post.

**Contained data:**
- `getItemArray(): array` — the item record array (read-only)
- `getUserId(): int` — the user ID (read-only)
- `getFilterReasons(): array` — the filter reasons array

**Modifiable:**
- `setFilterReasons(array $filterReasons): void` — change the filter reasons

The legacy hook `prepare_body_content_filter` has the same data. The key `uid` is the ID of the local user, `0` for anonymous visitors. It was previously only set by the Mastodon API status factory and is now set by all callers.

### `\Friendica\Base\Event\PreparePostEvent`

Fired when a post is being prepared for display.

**Contained data:**
- `getItemArray(): array` — the item record array (read-only)
- `getHtml(): string` — the rendered HTML
- `isPreview(): bool` — whether this is a preview
- `getFilterReasons(): array` — the filter reasons array (read-only)

**Modifiable:**
- `setHtml(string $html): void` — change the rendered HTML

### `\Friendica\Base\Event\PreparePostEndEvent`

Fired after a post has been prepared for display.

**Contained data:**
- `getItemArray(): array` — the item record array (read-only)
- `getHtml(): string` — the rendered HTML

**Modifiable:**
- `setHtml(string $html): void` — change the rendered HTML

### `\Friendica\Base\Event\DisplayItemEvent`

Fired when formatting a post for display.

**Contained data:**
- `getItemArray(): array` — the item record array (read-only)
- `getTemplateDataArray(): array` — the template data array

**Modifiable:**
- `setTemplateDataArray(array $output): void` — change the template data

### `\Friendica\Base\Event\CacheItemEvent`

Fired when an item's rendered HTML is being stored in the cache.

**Contained data:**
- `getItemArray(): array` — the item record array (read-only)
- `getRenderedHtml(): string` — the rendered HTML of the item
- `getRenderedHash(): string` — the hash of the rendered HTML

**Modifiable:**
- `setRenderedHtml(string $renderedHtml): void` — change the cached HTML
- `setRenderedHash(string $renderedHash): void` — change the cached hash

### `\Friendica\Base\Event\CheckItemNotificationEvent`

Fired when checking item notifications for a user.

**Contained data:**
- `getUserId(): int` — the user ID (read-only)
- `getProfilesArray(): array` — the list of profiles to check

**Modifiable:**
- `setProfilesArray(array $profiles): void` — change the list of profiles

### `\Friendica\Base\Event\ConversationStartEvent`

Fired when rendering a conversation timeline starts.

**Contained data:**
- `getItemsArray(): array` — the items of the conversation timeline
- `getMode(): string` — the rendering mode (read-only)
- `isUpdate(): bool` — whether this is an AJAX update (read-only)
- `isPreview(): bool` — whether to render in preview mode (read-only)

**Modifiable:**
- `setItemsArray(array $items): void` — change the items of the conversation timeline

### `\Friendica\Base\Event\FetchItemByLinkEvent`

Fired when trying to probe an item from a given URI.

**Contained data:**
- `getUri(): string` — the item URI (read-only)
- `getUserId(): int` — the user to return the item data for (read-only)
- `getItemId(): ?int` — the created item ID if the probe was successful, null otherwise

**Modifiable:**
- `setItemId(?int $itemId): void` — set the fetched item ID

### `\Friendica\Base\Event\ItemTaggedEvent`

Fired when an item is tagged (e.g. mentioned) by a community owner.

**Contained data:**
- `getItemArray(): array` — the tagged item record (read-only)
- `getUserArray(): array` — the tagging user record (read-only)

### `\Friendica\Base\Event\ItemPhotoMenuEvent`

Fired when building the photo menu of an item.

**Contained data:**
- `getItemArray(): array` — the item record (read-only)
- `getMenuArray(): array` — the menu entries as `label => link`

**Modifiable:**
- `setMenuArray(array $menu): void` — change the menu entries

### `\Friendica\Base\Event\DirectoryItemEvent`

Fired when formatting an item for display on the directory page.

**Contained data:**
- `getContactArray(): array` — the contact record (read-only)
- `getEntryArray(): array` — the directory entry

**Modifiable:**
- `setEntryArray(array $entry): void` — change the directory entry

### `\Friendica\Base\Event\NotifierEndEvent`

Fired after the notifier has processed an item.

**Contained data:**
- `getItemArray(): array` — the processed item record (read-only)

### `\Friendica\Base\Event\ConfigLoadedEvent`

Fired after the configuration files have been loaded.

**Contained data:**
- `getConfig(): ConfigFileManager` — the config file manager (read-only)

### `\Friendica\Base\Event\CollectRoutesEvent`

Fired while the router is built. Addons can add their own routes.

**Contained data:**
- `getRouteCollector(): RouteCollector` — the FastRoute collector to add routes to

**Modifiable:**
- `setRouteCollector(RouteCollector $routeCollector): void` — replace the route collector

### `\Friendica\Base\Event\ModuleInitEvent`

Fired before a module initializes and handles the request. The legacy hook name is `<module>_mod_init`.

**Contained data:**
- `getModuleName(): string` — the short name of the module, e.g. `profile`
- `getModuleClass(): string` — the module class name

### `\Friendica\Base\Event\ModulePostEvent`

Fired before a module handles a POST request. The legacy hook name is `<module>_mod_post`.

**Contained data:**
- `getModuleName(): string` — the short name of the module
- `getModuleClass(): string` — the module class name
- `getPost(): array` — the POST data

**Modifiable:**
- `setPost(array $post): void` — change the POST data the module receives

### `\Friendica\Base\Event\ModuleContentEvent`

Fired before the content of a module is rendered. The content of the event is output in front of the module content. The legacy hook name is `<Module class>_mod_content`, with the fully qualified class name of the module.

**Contained data:**
- `getModuleName(): string` — the short name of the module
- `getModuleClass(): string` — the module class name
- `getContent(): string` — the content added so far

**Modifiable:**
- `setContent(string $content): void` — change the content

### `\Friendica\Base\Event\ModulePostRecipientEvent`

Fired when the recipient selection (ACL) of the post form is rendered. The legacy hook name is `<module>_post_recipient`.

**Contained data:**
- `getModuleName(): string` — the short name of the module
- `getModuleClass(): string` — the module class name
- `getHtml(): string` — the rendered recipient selection

**Modifiable:**
- `setHtml(string $html): void` — change the HTML
