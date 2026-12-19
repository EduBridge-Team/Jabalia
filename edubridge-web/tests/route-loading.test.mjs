import assert from 'node:assert/strict'
import { after, before, test } from 'node:test'
import { PassThrough } from 'node:stream'
import { createElement } from 'react'
import { renderToString, renderToPipeableStream } from 'react-dom/server'
import { MemoryRouter } from 'react-router-dom'
import { createServer } from './helpers/ssr-esbuild.mjs'

let server
let AppRoutes
let VerificationContext
const storage = new Map()
const previousStorage = globalThis.localStorage
const previousWindow = globalThis.window

before(async () => {
  globalThis.localStorage = {
    getItem: (key) => storage.get(key) ?? null,
    setItem: (key, value) => storage.set(key, String(value)),
    removeItem: (key) => storage.delete(key),
  }
  globalThis.window = { speechSynthesis: undefined }
  server = await createServer({ server: { middlewareMode: true }, appType: 'custom' })
  AppRoutes = (await server.ssrLoadModule('/src/AppRoutes.jsx')).default
  VerificationContext = (await server.ssrLoadModule('/src/verification.jsx')).VerificationContext
})

after(async () => {
  await server?.close()
  if (previousStorage === undefined) delete globalThis.localStorage
  else globalThis.localStorage = previousStorage
  if (previousWindow === undefined) delete globalThis.window
  else globalThis.window = previousWindow
})

function renderRoute(path, role, verified = true) {
  storage.clear()
  if (role) {
    storage.set('token', 'test-only-token')
    storage.set('user', JSON.stringify({ id: 1, name: 'مستخدم اختبار', role, email_verified_at: '2026-01-01' }))
  }
  return new Promise((resolve, reject) => {
    const output = new PassThrough()
    let html = ''
    output.on('data', (chunk) => { html += chunk.toString() })
    output.on('end', () => resolve(html))
    const stream = renderToPipeableStream(
      createElement(MemoryRouter, { initialEntries: [path] }, createElement(VerificationContext.Provider, { value: { verified, loading: false, verification: { verification_status: verified ? 'verified' : 'pending' }, refresh() {} } }, createElement(AppRoutes))),
      { onAllReady() { stream.pipe(output) }, onError: reject },
    )
  })
}

test('public and auth pages resolve lazy modules on direct entry', async () => {
  for (const path of ['/', '/login', '/forgot-password', '/reset-password']) {
    const html = await renderRoute(path)
    assert.ok(html.length > 100, `${path} renders content`)
    assert.ok(!html.includes('جارِ تحميل الصفحة'), `${path} resolves its loading state`)
    assert.ok(!html.includes('تعذّر تحميل الصفحة'), `${path} has no chunk error`)
  }
})

test('public registration and the EduBridge marketing page are not served', async () => {
  for (const path of ['/register', '/about']) {
    const html = await renderRoute(path)
    assert.ok(!html.includes('إنشاء حساب'), `${path} must not offer account creation`)
    assert.ok(!html.includes('auth-page-register'), `${path} must not render a registration form`)
  }
  const login = await renderRoute('/login')
  assert.ok(!login.includes('/register'), 'login must not link to registration')
  assert.ok(!login.includes('teacher01@'), 'login must not show sample identifiers')
  assert.ok(!login.includes('معرّف الدخول الداخلي'), 'login must not mention internal identifiers')
  assert.ok(!login.includes('للحساب الداخلي'), 'login must not show internal-account hints')
})

test('each role dashboard resolves inside its existing portal shell', async () => {
  for (const role of ['parent', 'teacher', 'specialist', 'admin', 'institution', 'ministry']) {
    const html = await renderRoute(`/${role}`, role)
    assert.match(html, /pp-sidebar/, `${role} keeps its sidebar`)
    assert.ok(!html.includes('جارِ تحميل الصفحة'), `${role} resolves its lazy page`)
  }
})

test('protected pages still reject guests before resolving their lazy content', async () => {
  const html = await renderRoute('/admin')
  assert.ok(!html.includes('pp-sidebar'))
  assert.ok(!html.includes('admin-users-panel'))
})

 test('unverified roles see identity instructions on every private route without portal content', async () => {
  for (const [role, paths] of [['specialist', ['/specialist', '/care-team', '/children/10/progress']], ['teacher', ['/teacher', '/children']]]) {
    for (const path of paths) {
      const html = await renderRoute(path, role, false)
      assert.match(html, /توثيق الهوية مطلوب/)
      assert.match(html, /href="\/verify"/)
      assert.ok(!html.includes('pp-sidebar'))
    }
  }
  const verifyHtml = await renderRoute('/verify', 'specialist', false)
  assert.ok(!verifyHtml.includes('توثيق الهوية مطلوب'))
})

 test('specialist can open parent guide authoring and text conversation', async () => {
  const html = await renderRoute('/parent-lessons', 'specialist')
  assert.match(html, /إضافة درس لأولياء الأمور/)
  const { default: ConversationPanel } = await server.ssrLoadModule('/src/pages/Communication/ConversationPanel.jsx')
  const { renderToStaticMarkup } = await import('react-dom/server')
  const chat = renderToStaticMarkup(createElement(MemoryRouter, { initialEntries: ['/conversations'] }, createElement(ConversationPanel, { active: { id: 1, other_user_name: 'ولي الأمر', other_user_role: 'parent' }, draft: '💧 أريد ماء', messages: [], onDraftChange() {}, onSend() {} })))
  assert.doesNotMatch(chat, /chat-aac-panel/)
  assert.match(chat, /أريد ماء/)
  assert.match(chat, /aria-label="إرسال"/)
  assert.doesNotMatch(chat, /تواصل بالصور/)
  const { parentLessonPayload } = await server.ssrLoadModule('/src/pages/Learning/ParentLessonForm.jsx')
  assert.deepEqual(parentLessonPayload(' درس ', ' إرشادات '), { title: 'درس', content: 'إرشادات', target_type: 'parents' })
})

 test('child adaptation pages stay specialist-only', async () => {
  for (const role of ['parent', 'teacher', 'admin']) {
    const html = await renderRoute('/children/10/accessibility', role)
    assert.ok(!html.includes('accessibility-page'), role)
  }
})

 test('specialist weekly progress is separate from read-only teacher reports', async () => {
  const { renderToStaticMarkup } = await import('react-dom/server')
  const { default: SpecialistWeeklyProgressForm, specialistProgressPayload } = await server.ssrLoadModule('/src/pages/Learning/SpecialistWeeklyProgressForm.jsx')
  const form = renderToStaticMarkup(createElement(SpecialistWeeklyProgressForm, { childId: 10, onSaved() {} }))
  assert.match(form, /ملاحظات المختص/)
  assert.ok(!form.includes('name="teacher_notes"'))
  assert.ok(!form.includes('placeholder="ملاحظات المعلم"'))
  assert.deepEqual(specialistProgressPayload('10', ' متابعة ', ' توصية '), { child_id: 10, specialist_notes: 'متابعة', recommendations: 'توصية' })
  const { WeeklyReportsGrid } = await server.ssrLoadModule('/src/pages/Learning/WeeklyReportSections.jsx')
  const grid = renderToStaticMarkup(createElement(WeeklyReportsGrid, { reports: [{ id: 1, week_start: '2026-09-28', week_end: '2026-10-04', teacher_notes: 'ملاحظة المعلم الأصلية', specialist_notes: 'متابعة المختص' }], progressView: true }))
  assert.match(grid, /تقرير المعلم/)
  assert.match(grid, /ملاحظة المعلم الأصلية/)
  assert.ok(!grid.includes('<textarea'))
  const page = await renderRoute('/weekly-reports', 'specialist')
  assert.match(page, /<h1>التقدم الأسبوعي<\/h1>/)
  assert.ok(!page.includes('weekly-report-form-card'))
})

 test('Jabalia menus link only to pages the role may open', async () => {
  const { jabaliaNavGroups } = await server.ssrLoadModule('/src/layouts/jabaliaNavigation.jsx')
  const { isPortalPathForRole } = await server.ssrLoadModule('/src/portalRoutes.js')
  for (const role of ['institution', 'teacher']) {
    const paths = jabaliaNavGroups(role).flatMap((group) => group.items.map((item) => item.to))
    assert.equal(new Set(paths).size, paths.length, `${role}: no duplicate links`)
    for (const path of paths) assert.ok(isPortalPathForRole(path, role), `${role}: ${path}`)
  }
  for (const role of ['parent', 'specialist', 'admin', 'ministry', 'student']) {
    assert.deepEqual(jabaliaNavGroups(role), [], `${role} has no Jabalia menu`)
  }
})

test('admin has institution and ministry creation inside account management', async () => {
  const Form = (await server.ssrLoadModule('/src/pages/Dashboards/Admin/AdminOrganizationAccountForm.jsx')).default
  const html = renderToString(createElement(Form, { onCreated() {} }))
  assert.ok(html.includes('إنشاء حساب مؤسسة أو وزارة'))
  assert.ok(html.includes('value="institution"'))
  assert.ok(html.includes('value="ministry"'))
  assert.ok(html.includes('تأكيد كلمة المرور'))
  for (const role of ['parent', 'teacher', 'specialist', 'ministry', 'institution']) {
    const html = await renderRoute('/admin', role)
    assert.ok(!html.includes('إنشاء حساب مؤسسة أو وزارة'))
  }
})

 test('parent portal works without general identity approval', async () => {
  for (const path of ['/parent', '/children', '/parent-lessons', '/conversations', '/lessons']) {
    const html = await renderRoute(path, 'parent', false)
    assert.ok(!html.includes('توثيق الهوية مطلوب'), path)
    assert.match(html, /pp-sidebar/)
  }
})

 test('lesson authoring is a standalone page for specialists and closed to Jabalia teachers', async () => {
  const teacher = await renderRoute('/lessons/new?audience=parents', 'teacher')
  assert.doesNotMatch(teacher, /lesson-editor-page/)
  for (const role of ['specialist']) {
    const html = await renderRoute('/lessons/new?audience=parents', role)
    assert.match(html, /lesson-editor-page/)
    assert.match(html, /فيديو الدرس/)
    assert.ok(!html.includes('modal-overlay'))
    assert.ok(!html.includes('aria-modal="true"'))
  }
})

test('director menu: grouped modules without multi-school, support or Noor', async () => {
  const { jabaliaNavGroups, jabaliaActiveKey } = await server.ssrLoadModule('/src/layouts/jabaliaNavigation.jsx')
  const items = jabaliaNavGroups('institution').flatMap((group) => group.items)
  const keys = items.map((item) => item.key)
  for (const key of ['teachers', 'students', 'academic', 'timetable', 'attendance', 'substitutions', 'reports']) {
    assert.ok(keys.includes(key), key)
    assert.equal(jabaliaActiveKey('/institution/' + key, 'institution').key, key)
  }
  for (const path of ['/institution/schools', '/support', '/lessons', '/school']) {
    assert.ok(!items.some((item) => item.to === path), path)
  }
  assert.ok(!items.some((item) => /نور|الدعم|إدارة المدارس/.test(item.label)))
  assert.equal(jabaliaActiveKey('/institution', 'institution').key, 'home')
  const html = await renderRoute('/institution', 'institution')
  assert.match(html, /aria-expanded/)
  assert.doesNotMatch(html, /إدارة المدارس|نور|الدعم الفني/)
})

test('teacher menu: no school administration, lessons, parent lessons, homework or Noor', async () => {
  const { jabaliaNavGroups, jabaliaActiveKey } = await server.ssrLoadModule('/src/layouts/jabaliaNavigation.jsx')
  const items = jabaliaNavGroups('teacher').flatMap((group) => group.items)
  for (const path of ['/school', '/lessons', '/parent-lessons', '/homeworks', '/support']) {
    assert.ok(!items.some((item) => item.to === path), path)
  }
  assert.ok(!items.some((item) => item.to.startsWith('/institution')))
  assert.equal(jabaliaActiveKey('/children/7/progress', 'teacher').key, 'children')
  assert.equal(jabaliaActiveKey('/teacher/timetable', 'teacher').key, 'my-timetable')
  const html = await renderRoute('/teacher', 'teacher')
  assert.doesNotMatch(html, /إدارة المدرسة|دروس لولي الأمر|الواجبات|نور/)
})

test('teacher cannot open director or removed pages directly', async () => {
  for (const path of ['/institution', '/institution/teachers', '/institution/academic', '/school', '/lessons', '/parent-lessons', '/homeworks', '/support']) {
    const html = await renderRoute(path, 'teacher')
    assert.doesNotMatch(html, /إدارة المعلمين|إضافة حصة|دروس لولي الأمر/, path)
  }
  for (const path of ['/institution/schools', '/support', '/lessons', '/teacher/timetable']) {
    const html = await renderRoute(path, 'institution')
    assert.doesNotMatch(html, /المدارس<\/h2>|إرسال تذكرة|جدولي الأسبوعي<\/h1>/, path)
  }
})

test('institution hostname resolver does not mistake the main domain for a tenant', async () => {
  const { resolveInstitutionSlug } = await server.ssrLoadModule('/src/institutionContext.jsx')
  assert.equal(resolveInstitutionSlug('edubridge.win'), null)
  assert.equal(resolveInstitutionSlug('jabalia.edubridge.win'), 'jabalia')
  assert.equal(resolveInstitutionSlug('api.edubridge.win'), null)
})


test('institution membership failures are explained without exposing arbitrary server errors', async () => {
  const { describeInstitutionContextFailure } = await server.ssrLoadModule('/src/institutionContext.jsx')
  const cases = [
    [403, { error: 'هذا الحساب غير مرتبط بمؤسسة فعالة' }, 'هذا الحساب غير مرتبط بمؤسسة فعالة'],
    [403, { error: 'الحساب مرتبط بأكثر من مؤسسة؛ يرجى تحديد المؤسسة من الإدارة' }, 'الحساب مرتبط بأكثر من مؤسسة؛ يرجى تحديد المؤسسة من الإدارة'],
    [403, { error: 'internal account id 1234' }, 'ليس لهذا الحساب صلاحية الوصول إلى المؤسسة'],
    [401, { error: 'unexpected private error' }, 'انتهت جلسة الدخول؛ يرجى تسجيل الدخول مرة أخرى'],
    [404, { error: 'unexpected private error' }, 'المؤسسة غير متاحة'],
    [503, { error: 'unexpected private error' }, 'تعذر تحميل إعدادات المؤسسة'],
  ]
  for (const [status, body, expected] of cases) {
    const actual = await describeInstitutionContextFailure({ status, async json() { return body } })
    assert.equal(actual, expected)
  }
  assert.equal(await describeInstitutionContextFailure({
    status: 403, async json() { throw new SyntaxError('Invalid body') },
  }), 'ليس لهذا الحساب صلاحية الوصول إلى المؤسسة')
})

test('student toolbar offers lesson search instead of unavailable identity search', async () => {
  const html = await renderRoute('/student', 'student')
  assert.match(html, /ابحث في الدروس والمحتوى/)
  assert.doesNotMatch(html, /ابحث برقم الهوية/)
})
