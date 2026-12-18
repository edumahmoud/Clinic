import { chromium } from 'playwright';
import { mkdir } from 'node:fs/promises';

/**
 * Screenshots of the patient slice, at the two web widths and in both locales.
 *
 * It signs in through the real BFF, walks the real screens and books a real slot, so
 * every image is the product talking to the API - nothing is stubbed.
 */
const BASE = process.env.WEB_URL ?? 'http://127.0.0.1:3000';
const OUT = process.env.SCREENSHOT_DIR ?? 'screenshots';
const EMAIL = process.env.DEMO_EMAIL ?? 'patient@demo.clinicflow.test';
const PASSWORD = process.env.DEMO_PASSWORD ?? 'Demo!Passw0rd2026';

const widths = [1440, 1024];
const locales = ['ar', 'en'];

/**
 * Wait until the screen is actually painted: the data is in the DOM, no skeleton is
 * left, and the fonts have settled. A screenshot of a loading state is not evidence.
 */
async function settled(page, selector) {
  try {
    await page.waitForSelector(selector, { timeout: 45000 });
  } catch (error) {
    const body = await page.evaluate(() => document.body.innerText.slice(0, 800));
    console.error(`not settled on ${selector} at ${page.url()}\n--- page text ---\n${body}\n---`);
    throw error;
  }
  await page.waitForFunction(() => document.querySelectorAll('.skeleton').length === 0, { timeout: 30000 });
  await page.evaluate(async () => {
    await document.fonts.ready;
  });
  await page.waitForTimeout(250);
}

const shots = [
  ['02-clinics', async (page, locale) => {
    await page.goto(`${BASE}/${locale}/sign-in`, { waitUntil: 'networkidle' });
    await settled(page, 'form button[type=submit]');
    await page.fill('input[name=email]', EMAIL);
    await page.fill('input[name=password]', PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL(`**/${locale}/providers`, { timeout: 30000 });
    await settled(page, 'ul.grid li a');
  }],
  ['03-services', async (page) => {
    await page.click('ul.grid li a');
    await page.waitForLoadState('networkidle');
    await settled(page, 'ul.grid li a');
  }],
  ['04-slots', async (page) => {
    await page.click('ul.grid li a');
    await page.waitForLoadState('networkidle');
    await settled(page, 'ul.slot-list li a');
  }],
  ['05-confirm', async (page) => {
    await page.click('ul.slot-list li a');
    await page.waitForLoadState('networkidle');
    await settled(page, 'button.button');
  }],
  ['06-confirmed', async (page) => {
    await page.click('button.button');
    await page.waitForURL('**/confirmed/**', { timeout: 30000 });
    await settled(page, '.reference');
  }],
];

async function run() {
  await mkdir(OUT, { recursive: true });

  const browser = await chromium.launch();

  for (const width of widths) {
    for (const locale of locales) {
      const context = await browser.newContext({ viewport: { width, height: 900 }, locale });
      const page = await context.newPage();

      // The sign-in screen first, once its form is painted.
      await page.goto(`${BASE}/${locale}/sign-in`, { waitUntil: 'networkidle' });
      await settled(page, 'form button[type=submit]');
      await page.screenshot({ path: `${OUT}/01-sign-in-${locale}-${width}.png`, fullPage: true });

      for (const [name, action] of shots.slice(1)) {
        await action(page, locale);
        await page.screenshot({ path: `${OUT}/${name}-${locale}-${width}.png`, fullPage: true });
      }

      await context.close();
    }
  }

  await browser.close();
  console.log(`Screenshots written to ${OUT}`);
}

run().catch((error) => {
  console.error(error);
  process.exit(1);
});
