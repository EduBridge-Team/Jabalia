import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { chromium } from 'playwright';

// Browser UI checks use synthetic in-memory API responses only.
// No real credentials, external API calls, or persistent database writes.
const origin = 'http://127.0.0.1:4173';
const screenshots = 'test-artifacts/react-ui';
const unexpectedApi = [];
const schoolA = { id: 8301, name: 'QA School A', address: 'Synthetic address A' };
const schoolB = { id: 8302, name: 'QA School B', address: 'Synthetic address B' };

function catalog(id) {
  return {
    school_id: id,
    academic_years: [],
    academic_terms: [],
    grades: [],
    sections: [],
    subjects: [],
  };
}

async function routeRequest(route) {
  const url = new URL(route.request().url());
  if (url.origin !== origin) {
    await route.abort('blockedbyclient');
    return;
  }
  const path = url.pathname;
  if (!path.startsWith('/api/')) {
    await route.continue();
    return;
  }

  let status = 200;
  let data = {};
  if (path === '/api/auth/login' && route.request().method() === 'POST') {
    const input = route.request().postDataJSON();
    assert.equal(input.email, 'synthetic-ui@example.test');
    data = {
      user: {
        id: 8101,
        name: 'QA Institution Owner',
        email: 'synthetic-ui@example.test',
        role: 'institution',
        verification_status: 'verified',
      },
    };
  } else if (path === '/api/settings') {
    data = { settings: {} };
  } else if (path === '/api/notifications/unread/count') {
    data = { count: 0 };
  } else if (path === '/api/conversations') {
    data = { conversations: [] };
  } else if (path === '/api/institutions/my-organization') {
    data = {
      organization: {
        id: 8201,
        slug: 'qa-institution',
        name: 'QA Institution',
        is_active: true,
        settings: { display_name: 'QA Institution' },
      },
    };
  } else if (path === '/api/institutions/qa-institution/management-report') {
    data = { summary: { schools: 2, active_teachers: 3, student_files: 12, active_enrollments: 10, attendance_sessions: 4 }, schools: [schoolA, schoolB] };
  } else if (path === '/api/institutions/qa-institution/schools') {
    data = { schools: [schoolA, schoolB] };
  } else if (/^\/api\/institutions\/qa-institution\/schools\/830[12]\/academic$/.test(path)) {
    data = catalog(path.includes('/8301/') ? 8301 : 8302);
  } else if (/^\/api\/institutions\/qa-institution\/schools\/830[12]\/attendance$/.test(path)) {
    data = { attendance_sessions: [] };
  } else if (/^\/api\/institutions\/qa-institution\/schools\/830[12]\/timetable$/.test(path)) {
    data = { timetable: [] };
  } else if (/^\/api\/institutions\/qa-institution\/schools\/830[12]\/curriculum$/.test(path)) {
    data = { books: [] };
  } else if (path === '/api/admin/schools/8301/director') {
    data = { director: { name: 'QA Director A', email: 'director-a@example.test' } };
  } else if (path === '/api/admin/schools/8302/director') {
    data = { director: null };
  } else if (/^\/api\/admin\/schools\/830[12]\/management-history$/.test(path)) {
    data = { assignments: [] };
  } else if (/^\/api\/admin\/schools\/830[12]\/director-invitations$/.test(path)) {
    data = { invitations: [] };
  } else {
    unexpectedApi.push(path);
    status = 404;
    data = { error: 'Unexpected synthetic QA request' };
  }
  await route.fulfill({
    status,
    contentType: 'application/json',
    body: JSON.stringify(data),
  });
}

const browser = await chromium.launch({ headless: true });
try {
  await mkdir(screenshots, { recursive: true });
  const desktop = await browser.newContext({
    viewport: { width: 1280, height: 800 },
    locale: 'ar-PS',
  });
  await desktop.route('**/*', routeRequest);
  const page = await desktop.newPage();
  const pageErrors = [];
  page.on('pageerror', (error) => pageErrors.push(error.message));

  await page.goto(origin + '/login', { waitUntil: 'domcontentloaded' });
  await page.getByRole('heading', { name: 'تسجيل الدخول' }).waitFor();
  assert.equal(await page.locator('html').getAttribute('dir'), 'rtl');
  assert.equal(await page.locator('a[href="/register"], button:has-text("إنشاء حساب")').count(), 0, 'Login offers no registration');
  assert.equal(await page.locator('text=teacher01@').count(), 0, 'Login shows no sample identifier');
  await page.locator('#email').fill('synthetic-ui@example.test');
  await page.locator('#password').fill('SyntheticFakePass!');
  await page.locator('form.auth-login-form').getByRole('button', { name: 'تسجيل الدخول' }).click();

  await page.waitForURL('**/institution', { timeout: 15000 });
  await page.getByRole('heading', { name: 'ملخص المدرسة' }).waitFor();
  assert.equal(await page.getByRole('button', { name: 'إدارة المدارس' }).count(), 0, 'No multi-school menu');
  assert.equal(await page.getByRole('button', { name: /نور/ }).count(), 0, 'No Noor');
  const academicGroup = page.locator('.jabalia-nav-group-toggle', { hasText: 'الشؤون الأكاديمية' });
  await academicGroup.click();
  assert.equal(await academicGroup.getAttribute('aria-expanded'), 'true');
  await page.locator('#portal-navigation').getByRole('button', { name: 'الصفوف والشعب والمواد' }).click();
  await page.waitForURL('**/institution/academic', { timeout: 15000 });
  await page.getByRole('heading', { name: 'الصفوف والشعب والمواد' }).waitFor();
  await page.getByRole('heading', { name: 'إعداد الهيكل الأكاديمي' }).waitFor();
  console.log('PASS: React director login, grouped menu and academic structure page rendered');

  await page.goto(origin + '/institution/schools', { waitUntil: 'domcontentloaded' });
  await page.waitForURL('**/institution', { timeout: 15000 });
  await page.screenshot({ path: screenshots + '/institution-desktop.png', fullPage: true });
  console.log('PASS: removed multi-school page redirects to the director home');

  const mobile = await browser.newContext({
    viewport: { width: 390, height: 844 },
    deviceScaleFactor: 1,
    locale: 'ar-PS',
    isMobile: true,
    hasTouch: true,
  });
  await mobile.route('**/*', routeRequest);
  const mobilePage = await mobile.newPage();
  mobilePage.on('pageerror', (error) => pageErrors.push(error.message));
  await mobilePage.goto(origin + '/login', { waitUntil: 'domcontentloaded' });
  await mobilePage.getByRole('heading', { name: 'تسجيل الدخول' }).waitFor();
  await mobilePage.locator('#email').waitFor();
  const widths = await mobilePage.evaluate(() => ({
    page: document.documentElement.scrollWidth,
    viewport: window.innerWidth,
  }));
  assert.ok(widths.page <= widths.viewport + 8, 'Mobile login has horizontal overflow');
  await mobilePage.screenshot({ path: screenshots + '/login-mobile.png', fullPage: true });
  console.log('PASS: React RTL and 390px mobile login rendering');

  await mobilePage.locator('#email').fill('synthetic-ui@example.test');
  await mobilePage.locator('#password').fill('SyntheticFakePass!');
  await mobilePage.locator('form.auth-login-form').getByRole('button', { name: 'تسجيل الدخول' }).click();
  await mobilePage.waitForURL('**/institution', { timeout: 15000 });
  const menuButton = mobilePage.locator('button.pp-menu-button');
  await menuButton.waitFor();
  await menuButton.click();
  await mobilePage.locator('#portal-navigation.is-open').waitFor();
  await mobilePage.locator('#portal-navigation .pp-drawer-close').click();
  await mobilePage.locator('#portal-navigation.is-open').waitFor({ state: 'detached' });
  await mobilePage.waitForFunction(() => {
    const rect = document.querySelector('#portal-navigation').getBoundingClientRect();
    return rect.left >= window.innerWidth - 1 || rect.right <= 1;
  }, null, { timeout: 5000 });
  const portalWidths = await mobilePage.evaluate(() => ({ page: document.documentElement.scrollWidth, viewport: window.innerWidth }));
  assert.ok(portalWidths.page <= portalWidths.viewport + 1, 'Mobile portal has horizontal overflow');
  await mobilePage.screenshot({ path: screenshots + '/institution-mobile.png', fullPage: true });
  console.log('PASS: 390px director portal uses the drawer without horizontal overflow');

  assert.deepEqual(unexpectedApi, [], 'Unexpected API requests in mocked UI flow');
  assert.deepEqual(pageErrors, [], 'Uncaught browser exceptions');
  console.log('PASS: React isolated Chromium smoke completed (mocked API, no backend writes)');
  await mobile.close();
  await desktop.close();
} finally {
  await browser.close();
}
