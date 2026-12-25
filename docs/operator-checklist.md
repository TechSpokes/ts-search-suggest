# Checks after deployment

Run on staging first. Note the time of the deployment.

- [ ] Plugin version shows the new number and settings are unchanged.
- [ ] Page cache purged, and the old unversioned `search-suggest.min.js` and `.min.css` URLs purged from the CDN.
- [ ] Page source loads the assets with `?ver=` and no `jquery/suggest`.
- [ ] Fresh page, logged out: three characters show suggestions; choosing one opens the post.
- [ ] Aged page (cached more than 24 hours): the same works. In the network panel, at most one 403 with body `-1`, then one token request and one retry.
- [ ] Same page while logged in: the same works.
- [ ] Keyboard: arrows, Enter, Tab, Escape. Every search form on the page.
- [ ] Enter without a choice gives the ordinary results page, also with JavaScript off.
- [ ] `admin-ajax.php` is not cached by the CDN.
- [ ] A firewall rule does not block `action=get_search_suggest_tokens`.

## Comparing refusals

Compare totals for equal periods before and after. Do not collect queries, nonces or addresses.

| Count | How to read it |
| --- | --- |
| Origin 403, body `-1` | Nonce rejected. Expect one per affected page view, followed by success. |
| Origin 403, other body | Host or application rule. This change does not affect it. |
| Edge challenge | Stopped before WordPress. This change does not affect it. |
| Token requests | Roughly the number of views of stale pages that used search. |

A 403 with a matching token request and a 200 is the expected recovery. Server logs may need correlation to tell the body types apart.
