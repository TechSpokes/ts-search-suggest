import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

// Run by bin/rehearse-upgrade.sh, which saves a page printed by the previous version.
const file = process.env.CACHED_HTML;

test('a page cached before the upgrade works after it', async ({ page }) => {
  test.skip(!file, 'only runs during the upgrade rehearsal');
  const errors: string[] = [];
  page.on('pageerror', (e) => errors.push(e.message));
  const html = readFileSync(file!, 'utf8');
  expect(html).toContain('jquery/suggest'); // really the old markup
  await page.route('**/cached', (r) => r.fulfill({ contentType: 'text/html', body: html }));
  await page.goto('/cached');
  await page.locator('input[name="s"]').first().pressSequentially('light', { delay: 20 });
  await page.locator('.ac_results li:visible').filter({ hasText: 'Lighthouse walking tour' }).click();
  await expect(page).toHaveURL(/\/lighthouse-walking-tour\/$/);
  expect(errors).toEqual([]);
});
