# Moving an account between servers

! **This is an experimental feature**

* Go to "Settings" -> "[Export personal data](uexport)"
* Click on "Export account" to save your account data.
* **Save the file in a secure place!** It contains your details, your contacts, circles, and personal settings. It also contains your secret keys to authenticate yourself to your contacts.
* Go to your new server, and open *http://newserver.com/user/import* (there is not a direct link to this page at the moment). Please consider that this is only possible on servers with open registration. On other systems only the administrator can add accounts with an uploaded file.
* Do NOT create a new account prior to importing your old settings - user import should be used *instead* of register.
* Load your saved account file and click "Import".
* After the move, the account on the old server will not work reliably anymore, and should be not used.

## Friendica contacts

Friendica will recreate your account on the new server, with your contacts and circles.
A message is sent to Friendica contacts, to inform them about your move:
If your contacts are running on an updated server, your details on their side will be automatically updated.

## Diaspora contacts

Newer Diaspora servers are able to process "account migration" messages.

# Moving your followers to Mastodon or another server

If you leave Friendica, or you want to start with a fresh account elsewhere, you can take your followers with you.
This works with every server that supports the ActivityPub "Move" activity, like Mastodon.

* Create the new account.
* Add your Friendica address as an alias in the settings of the new account. On Mastodon this is "Preferences" -> "Account" -> "Moving from a different account".
* Go to "Settings" -> "[Move to a new account](../settings/move)" on Friendica.
* Enter the address of your new account and your password, then click on "Move followers".

The servers of your followers then let them follow the new account, and your Friendica profile links to it.
Your posts and the accounts you follow are not moved.
You can export the accounts you follow under "Settings" -> "[Export personal data](../settings/userexport)" and import the file on the new server.
Diaspora doesn't support this, so your followers there have to follow the new account themselves.

You can remove the redirect on the same page, but followers who already moved will not come back.
