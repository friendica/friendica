# Account types: Groups and pages

Friendica also lets you create accounts that can function as discussion groups, celebrity accounts, announcement channels, news reflectors, or organization pages, depending on how you want to interact with others.
Management of these accounts can be delegated to other accounts, or a parent account can be designated to easily toggle multiple identities.

Every account in Friendica has a username and these must all be unique.
This applies to all accounts, whether they are individual profiles or group profiles.

## Managing Accounts

To create a new linked account that can be used as a group, log in to your normal account and go to Settings > Manage Accounts.
Here you can register additional accounts with new usernames that will be linked to your primary account.

You may appoint a delegate to manage your new account.
The "Delegates" section of Manage Accounts page will provide you with a list of contacts on this instance under "Potential Delegates".
Selecting one or more persons will give them access to manage your newly created account.
They will be able to edit contacts, profiles, and all content for this account.
Please use this facility wisely.
Delegated managers will not be able to alter basic account settings, such as passwords or account types, or remove the account.

Additionally, this page is also where you can choose to designate an account as a parent user.
If your primary account is designated as the parent user, you will be able to easily toggle identities and manage your groups or other types of accounts.

## Types of Accounts

On the new account, visit the Settings > Account page.
Towards the end of the page is a section called "Advanced Account/Page Type Settings".
Typically, you would use "Personal Page" with "Normal Account Page" for a normal personal account with manual approval of "friends" and "followers".
This is the default selection.
On this page you can change the type of account if desired.

The other subtypes of a Personal Page are "Soapbox Page" and "Automatic Friend Page".
A Soapbox account is an announcement channel that automatically approves follower requests.
Everything posted by the account will go out to the followers, but there will be no opportunity for interaction.
This setting would typically be used for announcements or corporate communications.
"Automatic Friend Page" automatically approves contacts as friends.

In addition to Personal Page, there are options for Organisation Page, News Page, and Community Group.
Organisation and News Pages automatically approve contact requests as followers.
Community Groups are described in the next section.

## Groups

A group is an account that passes on posts to all of its members.
The closest match in other networks is a Facebook group or a Lemmy community.

Before version 2023.12, groups were called "forums" and circles were called "groups".
Older texts may still use these names.
Today a group is a shared place to discuss a topic, and a [circle](help/user/circles-and-privacy) sorts your own contacts.

### Group types

The owner selects the type in the settings of the group account, see "Types of Accounts" above.

| Group type | Who can join | Who can read the posts |
|---|---|---|
| Public Group | Everybody, requests are approved automatically | Everybody |
| Public Group - Restricted | Everybody whose request is approved by the group owner | Everybody |
| Private Group | Everybody whose request is approved by the group owner | Only the group members |

Private groups are still marked as experimental.
Members can miss posts and comments, especially when their account is on a different server than the group.

### Joining a group

Follow the group like any other account.
You are a member as soon as your request is approved.
The group doesn't have to follow you back.
To leave the group, unfollow it.

### Posting to a group

Join the group first, then mention it in a new post.
There are two ways to mention the group "bicycle":

* `!bicycle` sends the post only to the group. This is the recommended way.
* `@bicycle` sends the post to the group and to your followers.

If the group is on a different server, add the server name, for example `!bicycle@forum.example`.
The "Post to group" button on the profile of the group adds the `!` mention for you.

The table shows who receives your post:

| Group type | Mention | Your post permissions | Group members | Your followers | Everybody else |
|---|---|---|---|---|---|
| Public, also restricted | `!` | Any, changed to unlisted | Yes | No | Can read it |
| Public, also restricted | `@` | Public | Yes | Yes | Can read it |
| Public, also restricted | `@` | Limited | No | Only those you selected | No |
| Private | `!` or `@` | Any, changed to group members only | Yes | No | No |

Friendica overwrites the permissions you selected when you mention a private group, or a public group with `!`.
A post to a private group is always limited to the group members.
A `!` post to a public group is always unlisted, even if you selected limited permissions.
It isn't enough to select the group in the permissions, the mention is always needed.

A `!` post to a public group is not a secret.
Your followers don't get it, but everybody can read it on your profile and on the page of the group.

Use `!` for only one group per post, because a post can only belong to one group.

### Comments

The group passes on comments to its posts as well, you don't have to mention the group again.
Only a mention in the first post counts.
Mentioning a Friendica group in a later comment doesn't bring the conversation to that group.

### Using a private group as a group chat

A private group is similar to a group chat, because only the members can see the posts and comments.
But there is no live chat, and the posts are not end-to-end encrypted.
For real live chats see [Chats](help/user/chats).

### Groups and other networks

Groups use the ActivityPub protocol, so they also work between different networks.

People on other networks can use a Friendica group without a Friendica account:

* **Mastodon**: Follow the group and mention it with `@bicycle@forum.example` in a public post. Mastodon doesn't know the `!` mention. The posts of the group appear as boosts.
* **Diaspora**: Not possible, Friendica groups don't support the Diaspora protocol.

You can use groups on other networks with your Friendica account:

* **Lemmy**: Follow the community like any other account and mention it with `!` in a new post.
