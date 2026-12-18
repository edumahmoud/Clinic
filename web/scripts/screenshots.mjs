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

/**
 * Read the destination of the first card on the screen. Navigating by the href the
 * page itself rendered is steadier than clicking: it cannot race a re-render.
 */
async function firstHref(page, selector) {
  const href = await page.$eval(selector, (anchor) => anchor.getAttribute('href'));

  if (href === null) {
    throw new Error(`no href on the first match of ${selector} at ${page.url()}`);
  }

  return new URL(href, page.url()).toString();
}

async function explain(page, step) {
  const state = await page.evaluate(() => ({
    text: document.body.innerText.slice(0, 900),
    anchors: document.querySelectorAll('a').length,
    busy: document.querySelectorAll('[aria-busy=true]').length,
  }));
  console.error(
    `step ${step} failed at ${page.url()}\nanchors=${state.anchors} busy=${state.busy}\n--- page text ---\n${state.text}\n---`,
  );
}

const shots = [
  ['02-clinics', async (page, locale) => {
    await page.goto(`${BASE}/${locale}/sign-in`, { waitUntil: 'networkidle' });
    await settled(page, 'form button[type=submit]');
    await page.fill('input[name=email]', EMAIL);
    await page.fill('input[name=password]', PASSWORD);
    await Promise.all([
      page.waitForURL(`**/${locale}/providers`, { timeout: 45000 }),
      page.click('button[type=submit]'),
    ]);
    await settled(page, 'ul.grid li a');
  }],
  ['03-services', async (page) => {
    await page.goto(await firstHref(page, 'ul.grid li a'), { waitUntil: 'networkidle' });
    await settled(page, 'ul.grid li a');
  }],
  ['04-slots', async (page) => {
    await page.goto(await firstHref(page, 'ul.grid li a'), { waitUntil: 'networkidle' });
    await settled(page, 'ul.slot-list li a');
  }],
  ['05-confirm', async (page) => {
    await page.goto(await firstHref(page, 'ul.slot-list li a'), { waitUntil: 'networkidle' });
    await settled(page, 'button.button');
  }],
  ['06-confirmed', async (page) => {
    await Promise.all([
      page.waitForURL('**/confirmed/**', { timeout: 45000 }),
      page.click('button.button'),
    ]);
    await settled(page, '.reference');
  }],
];

function assert(condition, message) {
  if (!condition) {
    throw new Error(`guard check failed: ${message}`);
  }
  console.log(`guard ok: ${message}`);
}

/**
 * The session guard, checked against the running app rather than assumed: a visitor
 * without the cookie is sent to sign-in carrying the page they asked for, signing in
 * returns them there, and a signed-in visitor never sees the form again.
 */
async function guardChecks(browser, locale, browserLanguage) {
  const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, locale: browserLanguage });
  const page = await context.newPage();
  const wanted = `/${locale}/offerings/guard-check?from=2026-12-19`;
  const wantedPath = wanted.split('?')[0];

  await page.goto(`${BASE}${wanted}`, { waitUntil: 'domcontentloaded' });
  const landed = new URL(page.url());
  assert(landed.pathname === `/${locale}/sign-in`, `a visitor without a session lands on ${locale} sign-in (got ${landed.pathname})`);
  assert(
    landed.searchParams.get('returnTo') === wanted,
    `sign-in carries the page the visitor asked for (got ${landed.searchParams.get('returnTo')})`,
  );

  await settled(page, 'form button[type=submit]');
  await page.fill('input[name=email]', EMAIL);
  await page.fill('input[name=password]', PASSWORD);
  await Promise.all([page.waitForURL(`**${wantedPath}**`, { timeout: 45000 }), page.click('button[type=submit]')]);
  assert(new URL(page.url()).pathname === wantedPath, `signing in returns to ${wantedPath}`);

  await page.goto(`${BASE}/${locale}/sign-in`, { waitUntil: 'domcontentloaded' });
  assert(
    new URL(page.url()).pathname === `/${locale}/providers`,
    `a signed-in visitor asking for ${locale} sign-in is sent to the clinic list`,
  );

  await context.close();
}

async function run() {
  await mkdir(OUT, { recursive: true });

  for (const locale of locales) {
    const browserLanguage = locale === 'ar' ? 'ar-EG' : 'en-US';
    const browser = await chromium.launch({ args: [`--lang=${browserLanguage}`] });

    await guardChecks(browser, locale, browserLanguage);

    for (const width of widths) {
      const context = await browser.newContext({
        viewport: { width, height: 900 },
        locale: browserLanguage,
      });
      const page = await context.newPage();

      // The sign-in screen first, once its form is painted.
      await page.goto(`${BASE}/${locale}/sign-in`, { waitUntil: 'networkidle' });
      await settled(page, 'form button[type=submit]');
      await page.screenshot({ path: `${OUT}/01-sign-in-${locale}-${width}.png`, fullPage: true });
      console.log(`shot 01-sign-in-${locale}-${width}`);

      for (const [name, action] of shots) {
        try {
          await action(page, locale);
        } catch (error) {
          await explain(page, name);
          await page.screenshot({ path: `${OUT}/FAILED-${name}-${locale}-${width}.png`, fullPage: true });
          throw error;
        }
        await page.screenshot({ path: `${OUT}/${name}-${locale}-${width}.png`, fullPage: true });
        console.log(`shot ${name}-${locale}-${width}`);
      }

      await context.close();
    }

    await browser.close();
  }
  console.log(`Screenshots written to ${OUT}`);
}

run().catch((error) => {
  console.error(error);
  process.exit(1);
});
