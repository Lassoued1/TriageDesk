/**
 * Captures the README screenshots (docs/screenshots/) from a running instance.
 *
 *   npm i --no-save playwright && npx playwright install chromium
 *   node ops/screenshots.mjs http://localhost:8000
 *
 * Playwright is deliberately NOT a project dependency: these images are a
 * documentation artifact regenerated once in a while, and making every
 * `npm install` pull a 115 MB browser would be a bad trade for that.
 *
 * Authentication, in order of preference:
 *
 *   1. Demo mode. With TRIAGEDESK_DEMO_MODE=true the landing page offers a
 *      one-click read-only guest sign-in, so no password is handled anywhere.
 *      This is the default and it needs nothing from you.
 *   2. SHOT_EMAIL / SHOT_PASSWORD. Set them to capture the agent's view
 *      instead — the draft editor's buttons are live rather than disabled,
 *      and the help-centre screen becomes reachable (a guest gets 403 there).
 *
 * The guest capture is honest but incomplete: read-only chrome is exactly what
 * a guest sees, which is not what an agent's day looks like.
 */
import { chromium } from 'playwright';
import { mkdir } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const base = (process.argv[2] ?? 'http://localhost:8000').replace(/\/$/, '');
// A plain string, not a URL: Playwright's screenshot path is parsed as text.
const outDir = join(dirname(fileURLToPath(import.meta.url)), '..', 'docs', 'screenshots');
const email = process.env.SHOT_EMAIL ?? '';
const password = process.env.SHOT_PASSWORD ?? '';

await mkdir(outDir, { recursive: true });

const browser = await chromium.launch();
const context = await browser.newContext({
    viewport: { width: 1360, height: 850 },
    // 2× so the images stay sharp when GitHub renders them at half width.
    deviceScaleFactor: 2,
    colorScheme: 'light',
});
const page = await context.newPage();

const shot = async (name, path, { fullPage = false } = {}) => {
    await page.goto(`${base}${path}`, { waitUntil: 'networkidle' });
    // Livewire hydrates after load; the SLA badges tick in on their own timer.
    await page.waitForTimeout(600);
    await page.screenshot({ path: join(outDir, `${name}.png`), fullPage });
    console.log(`  ${name}.png  <- ${path}`);
};

console.log(`[screenshots] ${base}`);

// --- signed out ------------------------------------------------------------
await shot('contact-form', '/contact');

// Only when the landing page is actually the landing page. With demo mode off
// `/` redirects to the login screen, and saving that as demo-landing.png would
// put a file in the repo that is not what its name says.
await page.goto(`${base}/`, { waitUntil: 'networkidle' });

if ((await page.locator('form[action$="/demo/login"]').count()) > 0) {
    await shot('demo-landing', '/');
} else {
    console.log('  demo-landing.png skipped — start the app with TRIAGEDESK_DEMO_MODE=true for it');
}

// --- sign in ---------------------------------------------------------------
if (email !== '') {
    await page.goto(`${base}/login`, { waitUntil: 'networkidle' });
    await page.fill('#email', email);
    await page.fill('#password', password);

    // Scoped to the form that owns the email field. The guest layout puts the
    // locale switch above it — also a form, also with a submit button, and
    // first in the DOM — so "the submit button" clicks "Français", posts
    // /locale/fr and lands back on /login.
    await page.locator('form:has(#email) button[type="submit"]').click();

    try {
        await page.waitForURL(/dashboard/, { timeout: 15000 });
    } catch {
        const error = (await page.locator('form:has(#email) .text-red-600').first().textContent())?.trim();
        console.error(`Sign-in as ${email} did not reach the dashboard.${error ? ` The form said: ${error}` : ''}`);
        await browser.close();
        process.exit(1);
    }
} else {
    await page.goto(`${base}/`, { waitUntil: 'networkidle' });
    const demoButton = page.locator('form[action$="/demo/login"] button');

    if ((await demoButton.count()) === 0) {
        console.error('No demo button and no SHOT_EMAIL: start the app with TRIAGEDESK_DEMO_MODE=true,');
        console.error('or set SHOT_EMAIL / SHOT_PASSWORD to capture the agent view.');
        await browser.close();
        process.exit(1);
    }

    await demoButton.click();
    await page.waitForURL(/dashboard/, { timeout: 15000 });
}

// Read back who is actually signed in rather than echoing the intent. A run
// where SHOT_EMAIL was silently empty produces guest screenshots that look
// almost right, and "signed in as sam@…" printed from the variable would have
// agreed with the mistake.
// The header holds several spans — the active locale is one of them. The
// identity is the one shaped "Name · Role"; matching on the separator picks it
// without depending on class names.
const identity = (await page.locator('header span').filter({ hasText: '·' }).first().textContent())?.trim();
console.log(`  signed in as: ${identity ?? 'UNKNOWN — check the header markup'}`);

// --- signed in -------------------------------------------------------------
await shot('dashboard-ops', '/dashboard?tab=ops&days=30');
await shot('dashboard-cost', '/dashboard?tab=cost&days=30');
await shot('tickets-list', '/tickets?language=fr');
await shot('triage-queue', '/triage-queue');
await shot('board', '/board');

if (email !== '') {
    await shot('articles', '/articles');
}

// The ticket detail needs an id, so it is reached the way a person reaches it.
// Not simply the first row: the newest ticket is the Sprint 3 walkthrough one,
// which has no reply, no triage and no activity — the emptiest page in the app
// and the worst possible advertisement for it. An answered ticket has all three.
await page.goto(`${base}/tickets`, { waitUntil: 'networkidle' });
const answered = page.locator('tbody tr', { hasText: 'Answered in time' }).first();
const target = (await answered.count()) > 0 ? answered : page.locator('tbody tr').first();
await target.locator('a[href*="/tickets/"]').first().click();
await page.waitForTimeout(800);
await page.screenshot({ path: join(outDir, 'ticket-detail.png') });
console.log('  ticket-detail.png  <- first ticket in the list');

await browser.close();
console.log('[screenshots] done — docs/screenshots/');
