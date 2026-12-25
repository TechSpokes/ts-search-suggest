# Changelog

## 2.0.0 - unreleased

- **Breaking:** requires WordPress 7.1 and PHP 8.3.

Upgrade notes: check both versions first. WordPress refuses the update on an older site. If the files are replaced anyway, the plugin switches itself off and shows a notice, and ordinary search keeps working. Sites on PHP 8.2 or older should stay on 1.0.4. Settings carry over.

## 1.0.4 - unreleased

- Fixed: suggestions and selection stopped working on pages cached longer than a nonce lives, or served to a different session.
- Fixed: titles with quotes, backslashes or ampersands did not open their post.
- Fixed: password-protected posts could be resolved to a URL by title for logged-out visitors.
- Fixed: excluding every post type still returned posts.
- Fixed: typing characters such as `(` caused a script error; slow responses could replace newer ones; a second search form could corrupt the selection.
- Changed: the bundled jQuery `suggest` script is no longer used. Class names and keyboard behaviour are the same. The plugin no longer loads jQuery, so theme scripts that need it must declare it.
- Changed: duplicate titles are listed once and lead to the search results.
- Changed: assets carry the plugin version in their URL.
