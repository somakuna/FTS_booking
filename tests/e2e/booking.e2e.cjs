/*
 * TEMPORARY end-to-end check of the public booking in a real browser
 * (user request 03.12.2026.; remove together with DemoSeeder).
 *
 * Needs: a test DB seeded with DemoSeeder and a server started like
 *   cd public && DB_DATABASE=fts_booking_e2e QUEUE_CONNECTION=sync MAIL_MAILER=log \
 *     MAIL_LOG_CHANNEL=daily TURNSTILE_SITE_KEY=1x00000000000000000000AA \
 *     TURNSTILE_SECRET_KEY=1x0000000000000000000000000000000AA SESSION_DRIVER=file \
 *     CACHE_STORE=file php -S 127.0.0.1:8123 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
 * and env: PW_CORE (path to playwright-core), BROWSER (chromium executable), SHOTS (screenshot dir).
 * Before every run clear the rate limit (5 bookings/h per IP):
 *   DB_DATABASE=fts_booking_e2e CACHE_STORE=file php artisan cache:clear
 *
 *   node tests/e2e/booking.e2e.cjs
 */
const fs = require('fs');
const path = require('path');
const { chromium } = require(process.env.PW_CORE || 'playwright-core');

const BASE = process.env.BASE_URL || 'http://127.0.0.1:8123';
const SHOTS = process.env.SHOTS || path.join(__dirname, 'shots');
const ROOT = path.resolve(__dirname, '../..');
const ADMIN = { email: 'demo@example.test', password: 'demo-lozinka-2026' };

fs.mkdirSync(SHOTS, { recursive: true });

const results = [];
const problems = [];

function mailLog() {
    const d = new Date();
    const day = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    return path.join(ROOT, 'storage/logs', `laravel-${day}.log`);
}

function lastLink(kind) {
    const file = mailLog();
    if (!fs.existsSync(file)) return null;
    const re = new RegExp(`${BASE.replace(/[.:/]/g, (c) => '\\' + c)}/${kind}/[0-9a-f]{64}`, 'g');
    const all = fs.readFileSync(file, 'utf8').match(re) || [];
    return all.length ? all[all.length - 1] : null;
}

function watch(page, label) {
    page.on('console', (msg) => {
        if (msg.type() === 'error' || /Content Security Policy|Refused to/.test(msg.text())) {
            problems.push(`[${label}] console ${msg.type()}: ${msg.text().slice(0, 300)}`);
        }
    });
    page.on('pageerror', (err) => problems.push(`[${label}] JS error: ${String(err).slice(0, 300)}`));
    page.on('response', (res) => {
        if (res.status() >= 400 && !res.url().includes('favicon')) {
            const calls = ((res.request().postData() || '').match(/"calls":\[.*?\]/) || [''])[0].slice(0, 200);
            problems.push(`[${label}] HTTP ${res.status()} ${res.request().method()} ${res.url().slice(0, 150)} ${calls}`);
        }
    });
    page.on('dialog', (d) => d.accept());
}

async function step(name, fn) {
    try {
        await fn();
        results.push(`OK   ${name}`);
    } catch (e) {
        results.push(`FAIL ${name}: ${String(e.message || e).split('\n')[0].slice(0, 250)}`);
    }
}

/** Elements by their wire:click / wire:model (CSS cannot select attribute names with ":"). */
function wire(page, attr, value, prefix = false) {
    const test = prefix ? `starts-with(@*[name()="wire:${attr}"], "${value}")` : `@*[name()="wire:${attr}"]="${value}"`;
    return page.locator(`xpath=//*[${test}]`);
}

async function wireIdle(page) {
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.waitForTimeout(150);
}

/** Click and wait for the Livewire round trip to finish. */
async function clickWire(page, locator) {
    await Promise.all([
        page.waitForResponse((r) => r.url().includes('/update'), { timeout: 15000 }),
        locator.click(),
    ]);
    await page.waitForTimeout(100);
}

async function toDetails(page, location = 'Centar', service = 'Savjetovanje') {
    await page.goto(BASE + '/');
    await clickWire(page, page.getByRole('button', { name: new RegExp(location) }));
    await clickWire(page, page.getByRole('button', { name: new RegExp(service) }));
    for (let i = 0; i < 3 && (await wire(page, 'click', 'chooseDate', true).count()) === 0; i++) {
        await clickWire(page, wire(page, 'click', 'nextMonth'));
    }
    const day = wire(page, 'click', 'chooseDate', true).first();
    const date = (await day.getAttribute('wire:click')).match(/'(.+)'/)[1];
    await clickWire(page, day);
    const slot = wire(page, 'click', 'chooseTime', true).first();
    const time = (await slot.getAttribute('wire:click')).match(/'(.+)'/)[1];
    await clickWire(page, slot);
    return { date, time };
}

async function fillDetails(page, overrides = {}) {
    const p = { first_name: 'Testna', last_name: 'Osoba', email: `e2e+${Date.now()}@example.test`, phone: '091 555 1234', date_of_birth: '04.05.1970', ...overrides };
    for (const [k, v] of Object.entries(p)) await wire(page, 'model', `person.${k}`).fill(v);
    await page.getByLabel(/Pristajem da me ljekarnik/).check();
    await page.locator('select').first().selectOption('5–9');
    await page.getByLabel('Pacijent', { exact: true }).check();
    await page.locator('textarea').first().fill('Alergija na penicilin; uzimam Andol 100.');
    await wire(page, 'model', 'consent').check();
    return p;
}

async function waitToken(page) {
    // Cloudflare test key: the widget solves itself and calls back.
    await page.waitForFunction(() => {
        const el = document.querySelector('[x-init^="bookingTurnstile"]');
        return el && el.querySelector('iframe, input[name="cf-turnstile-response"]');
    }, null, { timeout: 15000 });
    await page.waitForFunction(() => {
        const input = document.querySelector('input[name="cf-turnstile-response"]');
        return input && input.value.length > 10;
    }, null, { timeout: 20000 });
}

(async () => {
    const browser = await chromium.launch({ executablePath: process.env.BROWSER, headless: true });
    const ctx = await browser.newContext({ locale: 'hr-HR', viewport: { width: 1280, height: 900 } });
    const page = await ctx.newPage();
    watch(page, 'booking');

    await step('početna: lokacije, zatvorena Dubrava s porukom', async () => {
        await page.goto(BASE + '/');
        await page.getByRole('button', { name: /Centar/ }).waitFor();
        await page.getByText('Za Dubravu se naručite telefonom').waitFor();
        if (await page.getByRole('button', { name: /Dubrava/ }).count()) throw new Error('Dubrava je klikabilna');
        await page.screenshot({ path: path.join(SHOTS, '01-lokacije.png'), fullPage: true });
    });

    let chosen;
    await step('koraci 1–4 do forme', async () => {
        chosen = await toDetails(page);
        await page.getByText('Vaši podaci', { exact: false }).first().waitFor();
    });

    await step('breadcrumb prikazuje odabire i vraća na datum', async () => {
        const [y, m, d] = chosen.date.split('-');
        await page.getByRole('button', { name: new RegExp(`${d}\\.${m}\\.${y}\\.`) }).waitFor();
        await page.screenshot({ path: path.join(SHOTS, '02-forma.png'), fullPage: true });
        await clickWire(page, page.getByRole('button', { name: new RegExp(`${d}\\.${m}\\.${y}\\.`) }));
        await wire(page, 'click', 'chooseDate', true).first().waitFor();
        await clickWire(page, wire(page, 'click', `chooseDate('${chosen.date}')`));
        await clickWire(page, wire(page, 'click', `chooseTime('${chosen.time}')`));
    });

    await step('prazna forma: poruke grešaka na hrvatskom', async () => {
        await clickWire(page, page.getByRole('button', { name: 'Rezerviraj' }));
        const errors = await page.locator('.text-red-600').allInnerTexts();
        if (errors.length < 5) throw new Error('premalo grešaka: ' + errors.join(' | '));
        if (errors.some((e) => /validation\.|required/.test(e))) throw new Error('neprevedeno: ' + errors.join(' | '));
        await page.screenshot({ path: path.join(SHOTS, '03-greske.png'), fullPage: true });
    });

    let person;
    await step('ispravak grešaka + Turnstile + slanje → "Provjerite email"', async () => {
        person = await fillDetails(page, { email: 'nije-email' });
        await waitToken(page);
        await clickWire(page, page.getByRole('button', { name: 'Rezerviraj' }));
        const emailError = await page.locator('.text-red-600').allInnerTexts();
        if (!emailError.some((e) => /email/i.test(e))) throw new Error('nema greške za email: ' + emailError.join(' | '));
        // Wrong email first, the Turnstile token must survive (checked only when the rest is valid).
        await wire(page, 'model', 'person.email').fill(`e2e+${Date.now()}@example.test`);
        await clickWire(page, page.getByRole('button', { name: 'Rezerviraj' }));
        await page.getByText('Provjerite email').first().waitFor({ timeout: 15000 });
        await page.screenshot({ path: path.join(SHOTS, '04-provjerite-email.png'), fullPage: true });
    });

    let manageUrl;
    await step('mail s linkom za potvrdu → gumb → upravljanje terminom', async () => {
        const link = lastLink('potvrda');
        if (!link) throw new Error('nema linka u mail logu ' + mailLog());
        await page.goto(link);
        await page.screenshot({ path: path.join(SHOTS, '05-potvrda.png'), fullPage: true });
        await page.getByRole('button', { name: /Potvrđujem rezervaciju/ }).click();
        await page.waitForURL(/\/termin\/[0-9a-f]{64}/);
        manageUrl = page.url();
        await page.getByText('Centar').first().waitFor();
        await page.screenshot({ path: path.join(SHOTS, '06-termin.png'), fullPage: true });
    });

    await step('potvrda dolaska', async () => {
        await page.getByRole('button', { name: /Potvrđujem dolazak/ }).click();
        await wireIdle(page);
        await page.screenshot({ path: path.join(SHOTS, '07-dolazak.png'), fullPage: true });
    });

    await step('otkazivanje', async () => {
        await page.goto(manageUrl);
        const cancel = page.getByRole('button', { name: /Otkaz/ });
        if (await cancel.count()) {
            await cancel.click();
            await wireIdle(page);
            await page.getByText(/otkazan/i).first().waitFor();
        } else {
            await page.getByText(/nazovite/i).first().waitFor();
        }
        await page.screenshot({ path: path.join(SHOTS, '08-otkazano.png'), fullPage: true });
    });

    await step('Pregled terapije (najava 48 h) nudi tek prekosutra', async () => {
        const { date } = await toDetails(page, 'Trnje', 'Pregled terapije');
        const min = new Date(Date.now() + 48 * 3600 * 1000).toISOString().slice(0, 10);
        if (date < min) throw new Error(`ponuđen ${date}, a najranije ${min}`);
    });

    await step('nevaljan token → 404', async () => {
        const res = await page.goto(BASE + '/termin/' + 'a'.repeat(64));
        if (res.status() !== 404) throw new Error('status ' + res.status());
    });

    await step('mobitel 390 px: forma bez vodoravnog skrolanja', async () => {
        const mobile = await browser.newPage({ viewport: { width: 390, height: 844 } });
        watch(mobile, 'mobile');
        await toDetails(mobile);
        const overflow = await mobile.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
        await mobile.screenshot({ path: path.join(SHOTS, '09-mobitel.png'), fullPage: true });
        if (overflow) throw new Error('stranica je šira od ekrana');
        await mobile.close();
    });

    // Admin pages: CSP / JS errors.
    const admin = await ctx.newPage();
    watch(admin, 'admin');
    await step('admin login', async () => {
        await admin.goto(BASE + '/admin/login');
        await admin.locator('input[type="email"]').fill(ADMIN.email);
        await admin.locator('input[type="password"]').fill(ADMIN.password);
        await admin.locator('button[type="submit"]').click();
        await admin.waitForURL(/\/admin(\/)?$/);
    });

    for (const [name, url] of [
        ['Moj dan', '/admin'],
        ['Kalendar', '/admin/kalendar'],
        ['Agenda', '/admin/agenda'],
        ['Termini', '/admin/termini'],
        ['Novi termin', '/admin/termini/novi'],
        ['Pacijenti', '/admin/pacijenti'],
        ['Raspored', '/admin/raspored'],
        ['Tjedni raspored', '/admin/raspored/tjedni'],
        ['Predlošci mailova', '/admin/predlosci-mailova'],
        ['Opće postavke', '/admin/opce-postavke'],
    ]) {
        await step(`admin: ${name}`, async () => {
            const res = await admin.goto(BASE + url);
            if (res.status() >= 400) throw new Error('status ' + res.status());
            await wireIdle(admin);
            await admin.screenshot({ path: path.join(SHOTS, `admin-${name.replace(/\W+/g, '-')}.png`), fullPage: true });
        });
    }

    await step('admin: klik na termin u kalendaru otvara /admin/termini/N', async () => {
        await admin.goto(BASE + '/admin/kalendar');
        const event = admin.locator('.ec-event').first();
        await event.waitFor({ timeout: 15000 });
        await wireIdle(admin);
        await admin.waitForTimeout(500); // Alpine must initialise the event first
        await event.click();
        await admin.waitForURL(/\/admin\/termini\/\d+$/, { timeout: 15000 });
    });

    await browser.close();

    console.log('\n' + results.join('\n'));
    console.log(`\nProblemi u pregledniku (${problems.length}):`);
    console.log([...new Set(problems)].join('\n') || '—');
    process.exit(results.some((r) => r.startsWith('FAIL')) ? 1 : 0);
})();
