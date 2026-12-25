# Security notes for the suggestion endpoints

All three actions run through `admin-ajax.php` for logged-in and logged-out visitors, and only read data.

| Action | Check | Returns |
| --- | --- | --- |
| `get_search_suggestions` | nonce | up to 7 titles |
| `get_suggestion_url` | nonce | one permalink, or nothing |
| `get_search_suggest_tokens` | none | the two nonces above, for the current session |

## Why the token endpoint needs no check

It hands out what any page with a search form already prints in its HTML. A nonce here is not access control: visibility is decided by the query. The endpoint adds no CORS headers, and WordPress allows only the site's own origins, so another site cannot read a visitor's tokens. The response is marked `no-store`.

A full-page cache or CDN must not cache `admin-ajax.php`.

## Visibility

Suggestions and selection build the same query: published posts of the allowed types. As in core search, password-protected posts are left out for logged-out visitors. Filters on `search_suggest_query_args` can widen this, so review any that change `post_status` or `post_type`.

## Retry rule

The script refreshes only on status 403 with body `-1`, the WordPress nonce failure, and repeats that operation once. Firewall pages, challenges, rate limits and timeouts are not retried.

## Output and logging

Titles are sent HTML-escaped and inserted as text. The plugin and script log nothing. Web servers usually record the query string, which includes what was typed and the nonce.

## Not covered

Neither endpoint is rate limited. Use the web server or firewall for that.
