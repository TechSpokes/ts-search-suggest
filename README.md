# Search Suggest by TechSpokes

WordPress plugin that adds auto-suggest to the website search form.

Version 2 needs WordPress 7.1 and PHP 8.3. Version 1.0.4 supports WordPress 6.0 and PHP 8.0.

It attaches to forms printed by `get_search_form()`. The block editor's Search block is not covered.

## How it works

Suggestions start at three characters, after the delay set under Settings, Search Suggest. Choosing one opens the post. If anything fails, or two posts share a title, the ordinary search runs.

Pages kept in a full-page cache can outlive the WordPress nonces printed into them. When a nonce is rejected, the script fetches new ones for the current session and repeats the request once. See [docs/security.md](docs/security.md).

## Filters

- `search_suggest_allowed_post_types` sets which post types can appear.
- `search_suggest_query_args` adjusts the `WP_Query` arguments. It applies to suggestions and to selection.

## Development

Needs Docker and Node 22 or later.

```bash
npm ci
```

```bash
npx playwright install chromium
```

```bash
npm run build
```

```bash
npm run test:up
```

```bash
npm test
```

Set `TS_SCRIPT_DEBUG=1` before `test:up` and `test` to check the unminified assets. `WP_IMAGE`, `CLI_IMAGE` and `TS_PORT` choose the environment.

Releases follow [docs/release.md](docs/release.md). After deployment, use [docs/operator-checklist.md](docs/operator-checklist.md).
