/**
 * Lighthouse accessibility audit of the screens TEST_PLAN §5 names — S2 board,
 * S4 ticket detail, S7 dashboards — plus the two public ones a customer meets.
 *
 *   npm i --no-save playwright lighthouse && npx playwright install chromium
 *   node ops/a11y.mjs http://localhost:8001     # needs TRIAGEDESK_DEMO_MODE=true
 *
 * Exits non-zero if any page scores below the threshold, so this can gate a
 * release rather than being a number someone reads once.
 *
 * The three interesting screens are behind a login, and Lighthouse drives its
 * own browser. Rather than teach it to sign in, Playwright signs in through the
 * demo guest button — no password anywhere — and hands over the session cookie.
 * A guest sees the same markup minus the write controls, which is a slightly
 * *harder* a11y test on the dashboards and a slightly easier one on the ticket
 * page; the forms it cannot see are covered by the public contact form.
 */
import { chromium } from 'playwright';
import lighthouse from 'lighthouse';
import * as chromeLauncher from 'chrome-launcher';

const base = (process.argv[2] ?? 'http://localhost:8001').replace(/\/$/, '');
const threshold = Number(process.env.A11Y_MIN ?? 90);

// --- sign in and borrow the session ----------------------------------------
const browser = await chromium.launch();
const context = await browser.newContext();
const page = await context.newPage();

await page.goto(`${base}/`, { waitUntil: 'networkidle' });

const demoButton = page.locator('form[action$="/demo/login"] button');

if ((await demoButton.count()) === 0) {
    console.error('No demo button: start the app with TRIAGEDESK_DEMO_MODE=true.');
    await browser.close();
    process.exit(1);
}

await demoButton.click();
await page.waitForURL(/dashboard/, { timeout: 15000 });

await page.goto(`${base}/tickets`, { waitUntil: 'networkidle' });
const ticketHref = await page.locator('tbody a[href*="/tickets/"]').first().getAttribute('href');

const cookie = (await context.cookies())
    .map((c) => `${c.name}=${c.value}`)
    .join('; ');

await browser.close();

// --- audit ------------------------------------------------------------------
const targets = [
    ['S1 login', `${base}/login`],
    ['S9 contact form', `${base}/contact`],
    ['S2 kanban board', `${base}/board`],
    ['S4 ticket detail', ticketHref ?? `${base}/tickets`],
    ['S7 dashboards', `${base}/dashboard?tab=cost`],
];

const chrome = await chromeLauncher.launch({ chromeFlags: ['--headless=new', '--no-sandbox'] });
let worst = 100;

console.log(`[a11y] ${base} — threshold ${threshold}\n`);

for (const [name, url] of targets) {
    const run = await lighthouse(url, {
        port: chrome.port,
        onlyCategories: ['accessibility'],
        extraHeaders: { Cookie: cookie },
        output: 'json',
        logLevel: 'error',
        screenEmulation: { disabled: true },
    });

    const score = Math.round((run?.lhr.categories.accessibility.score ?? 0) * 100);
    worst = Math.min(worst, score);

    console.log(`  ${score >= threshold ? 'ok  ' : 'FAIL'} ${String(score).padStart(3)}  ${name}`);

    // Only the failures are worth printing: a passing audit's detail is noise.
    // The offending nodes come with it — "insufficient contrast" without a
    // selector is a bug report nobody can act on.
    if (score < threshold) {
        for (const audit of Object.values(run?.lhr.audits ?? {})) {
            if (audit.score !== 0 || audit.scoreDisplayMode !== 'binary') {
                continue;
            }

            console.log(`         ${audit.id}: ${audit.title}`);

            for (const item of audit.details?.items ?? []) {
                const node = item.node ?? {};
                console.log(`           ${node.selector ?? '?'}`);
                console.log(`             ${(node.explanation ?? node.snippet ?? '').slice(0, 160)}`);
            }
        }
    }
}

try {
    await chrome.kill();
} catch (error) {
    // chrome-launcher deletes its temp profile on kill, and Windows still holds
    // a handle on it for a moment. Letting that throw would fail the run after
    // every page had already passed — an exit code about a leftover directory,
    // read as an accessibility regression.
    console.log(`  (chrome profile not cleaned up: ${error.code ?? error.message})`);
}

console.log(`\n[a11y] worst score ${worst}`);
process.exit(worst >= threshold ? 0 : 1);
