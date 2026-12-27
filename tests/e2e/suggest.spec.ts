import { test, expect, type Browser, type Page, type Route } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

const envDir = join(__dirname, '..', 'env');
const wp = (...args: string[]): string =>
  execFileSync('docker', ['compose', 'run', '--rm', '-T', 'cli', 'wp', ...args], {
    cwd: envDir,
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'ignore'],
  }).trim();

/** Every nonce issued before this call stops verifying. */
const expireNonces = () => wp('option', 'update', 'ts_test_nonce_life', '43200');

const isSuggest = (url: URL) => url.searchParams.get('action') === 'get_search_suggestions';
const isRefresh = (url: URL) => url.searchParams.get('action') === 'get_search_suggest_tokens';
const isSelect = (body: string | null) => !!body && body.includes('action=get_suggestion_url');

interface Traffic { suggest: number[]; select: number[]; refresh: number; errors: string[] }

function watch(page: Page): Traffic {
  const t: Traffic = { suggest: [], select: [], refresh: 0, errors: [] };
  page.on('pageerror', (e) => t.errors.push(e.message));
  page.on('response', (r) => {
    const url = new URL(r.url());
    if (isSuggest(url)) t.suggest.push(r.status());
    if (isRefresh(url)) t.refresh++;
    if (isSelect(r.request().postData())) t.select.push(r.status());
  });
  return t;
}

const input = (page: Page, n = 0) => page.locator('input[name="s"]').nth(n);
const options = (page: Page) => page.locator('.ac_results li:visible');
const type = (page: Page, text: string, n = 0) => input(page, n).pressSequentially(text, { delay: 20 });

async function pick(page: Page, title: string) {
  await options(page).filter({ hasText: title }).first().click();
  await page.waitForLoadState('load');
}

async function login(page: Page, user: string) {
  await page.context().clearCookies();
  await page.goto('/wp-login.php');
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(user);
  await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
}

/** Captures the HTML for the current session and serves those exact bytes at /cached. */
async function capture(page: Page): Promise<string> {
  const html = await (await page.request.get('/')).text();
  await serve(page, html);
  return html;
}
const serve = (page: Page, html: string) =>
  page.route('**/cached', (route) => route.fulfill({ contentType: 'text/html', body: html }));

const tokens = (html: string) => html.match(/"(?:selectId)":"([a-f0-9]+)"/)?.[1];

test.beforeEach(() => {
  wp('eval-file', '/opt/seed.php');
});

test.describe('cached pages and sessions', () => {
  test('fresh page: suggestions and selection', async ({ page }) => {
    const t = watch(page);
    await page.goto('/');
    await type(page, 'light');
    await pick(page, 'Lighthouse walking tour');
    await expect(page).toHaveURL(/\/lighthouse-walking-tour\/$/);
    expect(t).toMatchObject({ suggest: [200], select: [200], refresh: 0, errors: [] });
  });

  test('aged page: suggestions recover with one refresh', async ({ page }) => {
    await capture(page);
    expireNonces();
    const t = watch(page);
    await page.goto('/cached');
    await type(page, 'light');
    await pick(page, 'Lighthouse walking tour');
    await expect(page).toHaveURL(/\/lighthouse-walking-tour\/$/);
    expect(t).toMatchObject({ suggest: [403, 200], select: [200], refresh: 1, errors: [] });
  });

  test('nonce expires between suggestions and selection', async ({ page }) => {
    const t = watch(page);
    await page.goto('/');
    await type(page, 'light');
    await expect(options(page)).toHaveCount(1);
    expireNonces();
    await pick(page, 'Lighthouse walking tour');
    await expect(page).toHaveURL(/\/lighthouse-walking-tour\/$/);
    expect(t).toMatchObject({ select: [403, 200], refresh: 1 });
  });

  test('anonymous page reused after login', async ({ page }) => {
    const html = await capture(page);
    await login(page, 'author_a');
    await serve(page, html);
    const t = watch(page);
    await page.goto('/cached');
    await type(page, 'light');
    await pick(page, 'Lighthouse walking tour');
    await expect(page).toHaveURL(/\/lighthouse-walking-tour\/$/);
    expect(t.refresh).toBe(1);
  });

  test('page of one user reused by another', async ({ page }) => {
    await login(page, 'author_a');
    const htmlA = await capture(page);
    await login(page, 'author_b');
    const htmlB = await (await page.request.get('/')).text();
    expect(tokens(htmlA)).not.toBe(tokens(htmlB));
    const t = watch(page);
    await page.goto('/cached');
    await type(page, 'light');
    await pick(page, 'Lighthouse walking tour');
    await expect(page).toHaveURL(/\/lighthouse-walking-tour\/$/);
    expect(t.refresh).toBe(1);
  });

  test('a refresh that finishes after leaving the field opens nothing', async ({ page }) => {
    await capture(page);
    expireNonces();
    await page.route((url) => isRefresh(url), async (route) => {
      await new Promise((r) => setTimeout(r, 1500));
      await route.continue();
    });
    const t = watch(page);
    await page.goto('/cached');
    await type(page, 'light');
    await expect.poll(() => t.suggest.length).toBe(1);
    await input(page).blur();
    await expect.poll(() => t.suggest.length).toBe(2);
    await page.waitForTimeout(500);
    await expect(options(page)).toHaveCount(0);
  });

  test('two forms failing together share one refresh', async ({ page }) => {
    await capture(page);
    expireNonces();
    const t = watch(page);
    await page.goto('/cached');
    await page.evaluate(() => {
      for (const el of document.querySelectorAll<HTMLInputElement>('input[name="s"]')) {
        el.value = 'light';
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new KeyboardEvent('keydown', { bubbles: true, key: 't' }));
      }
    });
    await expect.poll(() => t.suggest.filter((s) => s === 200).length).toBe(2);
    expect(t.refresh).toBe(1);
  });

  test('a nonce that never verifies is retried once only', async ({ page }) => {
    let suggests = 0;
    await page.route((url) => isSuggest(url), (route) => {
      suggests++;
      return route.fulfill({ status: 403, body: '-1' });
    });
    const t = watch(page);
    await page.goto('/');
    await type(page, 'light');
    await page.waitForTimeout(2000);
    expect(suggests).toBe(2);
    expect(t.refresh).toBe(1);
  });
});

const failures: Record<string, (route: Route) => Promise<void> | void> = {
  'HTML 403': (r) => r.fulfill({ status: 403, contentType: 'text/html', body: '<h1>Forbidden</h1>' }),
  '429': (r) => r.fulfill({ status: 429, body: 'Too many requests' }),
  'HTML 200 challenge': (r) => r.fulfill({ status: 200, contentType: 'text/html', body: '<html><body>Checking</body></html>' }),
  timeout: () => new Promise<void>(() => {}),
};

for (const [kind, url] of [['root-relative', '/lagoon-swimming-guide/'], ['other-domain', 'https://other.example/guide/']]) {
  test(`a ${kind} permalink is followed`, async ({ page }) => {
    await page.route('https://other.example/**', (r) => r.fulfill({ body: 'ok' }));
    await page.route('**/admin-ajax.php', (r) => r.fulfill({ body: url }));
    await page.goto('/');
    await type(page, 'light');
    await options(page).first().click();
    await expect(page).toHaveURL(new RegExp(`${url}$`));
  });
}

test.describe('failures never block ordinary search', () => {
  for (const [name, fail] of Object.entries(failures)) {
    test(`suggestions: ${name}`, async ({ page }) => {
      let attempts = 0;
      await page.route((url) => isSuggest(url), (route) => { attempts++; return fail(route); });
      const t = watch(page);
      await page.goto('/');
      await type(page, 'light');
      await page.waitForTimeout(1500);
      await expect(options(page)).toHaveCount(0);
      await input(page).press('Enter');
      await expect(page).toHaveURL(/\?s=light$/);
      expect(attempts).toBe(1);
      expect(t.refresh).toBe(0);
    });

    test(`selection: ${name}`, async ({ page }) => {
      let attempts = 0;
      await page.route('**/admin-ajax.php', (route) => { attempts++; return fail(route); });
      const t = watch(page);
      await page.goto('/');
      await type(page, 'light');
      await options(page).first().click();
      await expect(page).toHaveURL(/\?s=Lighthouse\+walking\+tour$/, { timeout: 15_000 });
      expect(attempts).toBe(1);
      expect(t.refresh).toBe(0);
    });
  }

  test('without JavaScript', async ({ browser, baseURL }) => {
    const page = await (await browser.newContext({ javaScriptEnabled: false, baseURL })).newPage();
    await page.goto('/');
    await input(page).fill('light');
    await input(page).press('Enter');
    await expect(page.getByRole('heading', { name: 'Lighthouse walking tour' })).toBeVisible();
  });
});

test.describe('widget behaviour', () => {
  test('needs three characters', async ({ page }) => {
    const t = watch(page);
    await page.goto('/');
    await type(page, 'li');
    await page.waitForTimeout(800);
    expect(t.suggest).toEqual([]);
  });

  test('keyboard: arrows, escape, enter and tab', async ({ page }) => {
    await page.goto('/');
    await type(page, 'light');
    await expect(options(page)).toHaveCount(1);
    await input(page).press('Escape');
    await expect(options(page)).toHaveCount(0);
    await input(page).press('Enter');
    await expect(page).toHaveURL(/\?s=light$/);

    for (const key of ['Enter', 'Tab']) {
      await page.goto('/');
      await type(page, 'light');
      await expect(options(page)).toHaveCount(1);
      await input(page).press('ArrowDown');
      await input(page).press(key);
      await expect(page).toHaveURL(/\/lighthouse-walking-tour\/$/);
    }
  });

  test('second form selects its own suggestion', async ({ page }) => {
    await page.goto('/');
    await type(page, 'lagoon', 0);
    await options(page).first().hover(); // leaves a highlighted row behind in the first list
    await input(page, 1).focus();
    await type(page, 'light', 1);
    await pick(page, 'Lighthouse walking tour');
    await expect(page).toHaveURL(/\/lighthouse-walking-tour\/$/);
  });

  test('a slow earlier response cannot replace a later one', async ({ page }) => {
    await page.route((url) => isSuggest(url), async (route) => {
      if (new URL(route.request().url()).searchParams.get('q') === 'lag') {
        await new Promise((r) => setTimeout(r, 1500));
      }
      await route.continue().catch(() => {});
    });
    await page.goto('/');
    await type(page, 'lag');
    await page.waitForTimeout(400);
    await input(page).fill('');
    await type(page, 'light');
    await page.waitForTimeout(2000);
    await expect(options(page)).toHaveText(['Lighthouse walking tour']);
  });

  for (const [typed, title, slug] of [
    ['fisher', "Fisherman's wharf notes", 'fishermans-wharf-notes'],
    ['hidden', 'The "hidden" coves', 'the-hidden-coves'],
    ['slash', 'Back\\slash trails', 'backslash-trails'],
    ['turf', 'Surf & turf dinners', 'surf-turf-dinners'],
    ['(north', 'Kayak rentals (north)', 'kayak-rentals-north'],
    ['winter', 'Winter sale -50% off', 'winter-sale-50-off'],
    ['sale -50', 'Winter sale -50% off', 'winter-sale-50-off'],
  ]) {
    test(`title with special characters: ${title}, typing ${typed}`, async ({ page }) => {
      const t = watch(page);
      await page.goto('/');
      await type(page, typed);
      await expect(options(page)).toHaveText([title]);
      await pick(page, title);
      await expect(page).toHaveURL(new RegExp(`/${slug}/$`));
      expect(t.errors).toEqual([]);
    });
  }

  test('markup in a title is shown as text', async ({ page }) => {
    await page.goto('/');
    await type(page, 'banner');
    await expect(options(page)).toHaveCount(1);
    await expect(page.locator('.ac_results img')).toHaveCount(0);
    expect(await page.evaluate(() => (window as { pwned?: number }).pwned)).toBeUndefined();
  });

  test('duplicate titles appear once and lead to search results', async ({ page }) => {
    await page.goto('/');
    await type(page, 'sunset');
    await expect(options(page)).toHaveText(['Twin title sunset']);
    await pick(page, 'Twin title sunset');
    await expect(page).toHaveURL(/\?s=Twin\+title\+sunset$/);
  });
});

test.describe('what the endpoints expose', () => {
  async function api(page: Page) {
    const html = await (await page.request.get('/')).text();
    const config = JSON.parse(html.match(/var searchSuggest = (\{.*?\});/)![1]);
    return {
      suggest: async (q: string) => (await page.request.get(`${config.suggestionsUrl}&q=${encodeURIComponent(q)}`)).text(),
      resolve: async (title: string) =>
        (await page.request.post(config.selectUrl, { form: { action: config.selectAction, id: config.selectId, title } })).text(),
    };
  }

  test('drafts, private and password-protected posts stay hidden from visitors', async ({ page }) => {
    const a = await api(page);
    expect(await a.suggest('secret')).toBe('');
    for (const kind of ['draft', 'private', 'password']) {
      expect(await a.resolve(`Secret ${kind} harbor`)).toBe('');
    }
  });

  test('excluded types are neither suggested nor resolved', async ({ page }) => {
    const a = await api(page);
    expect(await a.resolve('Excludable volcano page')).toContain('/excludable-volcano-page/');
    wp('option', 'update', 'ts_search_suggest_excluded_post_types', '{"page":"page"}', '--format=json');
    expect(await a.suggest('volcano')).toBe('');
    expect(await a.resolve('Excludable volcano page')).toBe('');
  });

  test('excluding every type returns nothing', async ({ page }) => {
    const a = await api(page);
    wp('option', 'update', 'ts_search_suggest_excluded_post_types', '{"post":"post","page":"page","attachment":"attachment"}', '--format=json');
    expect(await a.suggest('light')).toBe('');
    expect(await a.resolve('Lighthouse walking tour')).toBe('');
  });

  test('short or malformed input returns nothing', async ({ page }) => {
    const a = await api(page);
    expect(await a.suggest('')).toBe('');
    expect(await a.suggest('li')).toBe('');
    expect(await a.resolve('')).toBe('');
    expect(await a.resolve('%%%')).toBe('');
  });

  test('works without a Referer header, and rejects a bad nonce', async ({ page, playwright, baseURL }) => {
    const html = await (await page.request.get('/')).text();
    const config = JSON.parse(html.match(/var searchSuggest = (\{.*?\});/)![1]);
    const bare = await playwright.request.newContext({ baseURL });
    const ok = await bare.get(`${config.suggestionsUrl}&q=light`);
    expect([ok.status(), await ok.text()]).toEqual([200, 'Lighthouse walking tour']);
    const bad = await bare.get(`${config.suggestionsUrl.replace(/id=\w+/, 'id=0000000000')}&q=light`);
    expect([bad.status(), await bad.text()]).toEqual([403, '-1']);
  });

  test('token response is private, uncached and closed to other origins', async ({ page }) => {
    const r = await page.request.get('/wp-admin/admin-ajax.php?action=get_search_suggest_tokens', {
      headers: { Origin: 'https://elsewhere.example' },
    });
    expect(r.status()).toBe(200);
    expect(r.headers()['cache-control']).toContain('no-store');
    expect(r.headers()['access-control-allow-origin']).toBeUndefined();
    expect(Object.keys((await r.json()).data).sort()).toEqual(['selectId', 'suggestionsId']);
  });
});

test('asset URLs carry the plugin version and follow SCRIPT_DEBUG', async ({ page }) => {
  const html = await (await page.request.get('/')).text();
  const header = readFileSync(join(__dirname, '..', '..', 'ts-search-suggest.php'), 'utf8');
  const version = header.match(/^ \* Version: *(\S+)$/m)![1];
  const min = process.env.TS_SCRIPT_DEBUG ? '' : '\\.min';
  for (const ext of ['js', 'css']) {
    expect(html).toMatch(new RegExp(`resources/${ext}/search-suggest${min}\\.${ext}\\?ver=${version.replaceAll('.', '\\.')}['"]`));
  }
  expect(html).not.toContain('jquery/suggest');
  expect(html.match(/var searchSuggest = /g)).toHaveLength(1);
});
