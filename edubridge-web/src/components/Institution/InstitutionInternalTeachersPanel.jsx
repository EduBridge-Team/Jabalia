import { useCallback, useEffect, useRef, useState } from 'react'
import { bulkCreateInstitutionInternalTeachers, createInstitutionInternalTeacher, fetchInstitutionInternalTeachers, previewInstitutionInternalTeacherRoster, resetInstitutionInternalTeacherPassword, setInstitutionInternalTeacherActive } from '../../api'

import { downloadTeacherCredentials } from './teacherCredentialsWorkbook.js'
import { applyTakenUsernames, parseTeacherCsv, teacherRosterRows } from './teacherRosterRows.js'

const EMPTY = { name: '', username: '' }

const ROSTER_ERRORS = {
  columns: 'استخدم عمودَي الاسم واسم المستخدم فقط',
  name: 'الاسم مفقود أو غير صالح',
  username: 'اسم المستخدم مفقود أو غير صالح؛ أدخله كنص',
  duplicate: 'اسم المستخدم مكرر في الملف',
  taken: 'اسم المستخدم مستخدم بالفعل',
}

export default function InstitutionInternalTeachersPanel({ slug, onCreated }) {
  const [items, setItems] = useState([])
  const [domain, setDomain] = useState('')
  const [cursor, setCursor] = useState(null)
  const [form, setForm] = useState(EMPTY)
  const [roster, setRoster] = useState(null)
  const readyRows = roster?.rows.filter(row => row.errors.length === 0) || []
  const [credentialResult, setCredentialResult] = useState(null)
  const [revealCredentials, setRevealCredentials] = useState(false)
  const exportUsed = useRef(false)
  const credentials = credentialResult?.accounts || []
  const allowExport = credentialResult?.allowExport === true

  function preserveJustCreated(response) {
    exportUsed.current = false
    setRevealCredentials(false)
    setCredentialResult({ accounts: response.accounts, allowExport: response.credential_export_allowed === true })
  }

  function exportCredentials() {
    if (!allowExport || !credentials.length || exportUsed.current) return
    if (!window.confirm('يتضمن الملف كلمات مرور مقروءة. احفظه في مكان خاص واحذفه بعد تسليم البيانات. بيانات هذه الدفعة ستختفي من الصفحة بعد التنزيل. هل تريد المتابعة؟')) return
    exportUsed.current = true
    try {
      downloadTeacherCredentials(credentials)
      setCredentialResult(null)
      setNotice('طُلب تنزيل ملف Excel على جهازك. لن تظهر بيانات هذه الدفعة مرة أخرى في الصفحة.')
    } catch {
      exportUsed.current = false
      setError('تعذّر تنزيل بيانات الدخول. لم تُحفظ نسخة على الخادم.')
    }
  }

  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const reload = useCallback(async (after = null) => {
    const response = await fetchInstitutionInternalTeachers(slug, after)
    setDomain(response.internal_domain || '')
    setItems(previous => after ? [...previous, ...(response.identities || [])] : response.identities || [])
    setCursor(response.has_more ? response.next_after_id : null)
  }, [slug])

  useEffect(() => {
    if (!slug) return
    let active = true
    fetchInstitutionInternalTeachers(slug).then(data => {
      if (!active) return
      setDomain(data.internal_domain || '')
      setItems(data.identities || [])
      setCursor(data.has_more ? data.next_after_id : null)
    }).catch(e => { if (active) setError(e.message) })
    return () => { active = false }
  }, [slug])

  async function execute(action, success) {
    if (busy) return
    setBusy(true); setError(''); setNotice(''); setCredentialResult(null)
    try {
      const response = await action()
      if (response.accounts) preserveJustCreated(response)
      else if (response.temporary_password) setCredentialResult({ accounts: [{ login_identifier: items.find(i => i.id === response.identity_id)?.username + '@' + domain, temporary_password: response.temporary_password }], allowExport: false })
      setNotice(success)
      await reload()
      onCreated?.()
    } catch (e) { setError(e.message) }
    finally { setBusy(false) }
  }

  async function previewRoster(rows) {
    const usernames = rows.filter(row => !row.errors.length).map(row => row.username)
    if (!usernames.length) return rows
    const result = await previewInstitutionInternalTeacherRoster(slug, usernames)
    if (!Array.isArray(result.taken_usernames)) throw new Error('تعذّر التحقق من أسماء المستخدمين')
    return applyTakenUsernames(rows, result.taken_usernames)
  }

  async function selectRoster(event) {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file || busy) return
    setBusy(true); setError(''); setNotice(''); setRoster(null); setCredentialResult(null)
    try {
      const xlsx = /\.xlsx$/i.test(file.name)
      let matrix
      if (xlsx) {
        const { readTeacherWorkbook } = await import('./teacherRosterWorkbook.js')
        matrix = await readTeacherWorkbook(file)
      } else {
        if (!/\.csv$/i.test(file.name)) throw new Error('اختر ملف Excel بصيغة XLSX أو ملف CSV')
        if (file.size > 100000) throw new Error('ملف CSV أكبر من الحد المسموح')
        matrix = parseTeacherCsv(await file.text())
      }
      const source = teacherRosterRows(matrix, xlsx)
      setRoster({ source, rows: await previewRoster(source), committed: false })
    } catch (e) { setError(e.message || 'تعذرت قراءة الملف') }
    finally { setBusy(false) }
  }

  async function commitRoster() {
    if (busy || !roster || roster.committed || !readyRows.length) return
    const accounts = readyRows.map(({ name, username }) => ({ name, username }))
    setBusy(true); setError(''); setNotice('')
    try {
      let response
      try {
        response = await bulkCreateInstitutionInternalTeachers(slug, accounts)
        if (response.created !== accounts.length || !Array.isArray(response.accounts)) {
          throw new Error('تعذّر تأكيد نتيجة الاستيراد')
        }
      } catch (e) {
        // A conflict can arise after preview; a lost response can also hide a successful commit.
        // Never retry automatically. Require a successful fresh check before enabling confirmation again.
        setRoster(null)
        try {
          setRoster({ ...roster, rows: await previewRoster(roster.source) })
          setError(`تعذّر تأكيد الاستيراد: ${e.message}. تم تحديث المعاينة. راجع الحسابات الموجودة قبل المحاولة مجدداً.`)
        } catch {
          setError('تعذّر تأكيد الاستيراد وتحديث المعاينة. راجع الحسابات الموجودة وأعد اختيار الملف قبل المحاولة مجدداً.')
        }
        return
      }
      preserveJustCreated(response)
      setRoster({ ...roster, committed: true })
      setNotice(`تم إنشاء ${response.created} من الحسابات. لم تُستورد الصفوف غير الصالحة.`)
      try { await reload(); onCreated?.() }
      catch { setError('تم إنشاء الحسابات، لكن تعذّر تحديث القائمة. لا تكرر الاستيراد لتحديثها.') }
    } finally { setBusy(false) }
  }

  return <section className="institution-panel" aria-label="حسابات المعلمين الداخلية">
    <h2>حسابات المعلمين الداخلية</h2>
    <p>أنشئ حسابات المعلمين مباشرة دون بريد إلكتروني. النطاق الداخلي <bdi dir="ltr">{domain || '—'}</bdi> مخصص للدخول فقط وليس صندوق بريد.</p>
    {error && <p className="state error" role="alert">{error}</p>}
    {notice && <p className="state success" role="status">{notice}</p>}
    <form className="institution-school-form" onSubmit={e => {
      e.preventDefault()
      execute(() => createInstitutionInternalTeacher(slug, form), 'تم إنشاء حساب المعلم. كلمة المرور تظهر مرة واحدة أدناه.')
      setForm(EMPTY)
    }}>
      <label>اسم المعلم<input required maxLength={190} value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} /></label>
      <label>اسم المستخدم<input dir="ltr" required pattern="[a-z0-9][a-z0-9._-]{1,63}" value={form.username} onChange={e => setForm({ ...form, username: e.target.value.toLowerCase() })} /></label>
      <button className="btn" disabled={busy || !domain}>إنشاء الحساب بكلمة مرور أولية تلقائية</button>
    </form>
    <h3>استيراد حسابات المعلمين</h3>
    <p>استخدم العمودين <code>name,username</code> فقط. في Excel استخدم ورقة واحدة وأدخل أسماء المستخدمين كنص. الحد الأقصى 100 معلم لكل دفعة.</p>
    <p><a href="/teacher-roster-template.xlsx" download>تنزيل قالب Excel للمعلمين</a></p>
    <label>ملف المعلمين (Excel أو CSV)
      <input type="file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" disabled={busy || !domain} onChange={selectRoster} />
    </label>
    {roster && <section className="institution-panel teacher-roster-preview" aria-label={roster.committed ? 'نتيجة الاستيراد' : 'معاينة الاستيراد'}>
      <h4>{roster.committed ? 'نتيجة الاستيراد' : 'معاينة قبل إنشاء الحسابات'}</h4>
      <p role="status">{readyRows.length} {roster.committed ? 'تم إنشاؤها' : 'جاهزة للاستيراد'}، {roster.rows.length - readyRows.length} {roster.committed ? 'لم تُستورد' : 'لن تُستورد'}.</p>
      <table className="teacher-roster-table">
        <thead><tr><th scope="col">صف</th><th scope="col">الاسم</th><th scope="col">اسم المستخدم</th><th scope="col">الحالة</th></tr></thead>
        <tbody>{roster.rows.map(row => <tr key={row.row}>
          <th scope="row">{row.row}</th><td><bdi>{row.name || '–'}</bdi></td>
          <td><bdi dir="ltr">{row.username || '–'}</bdi></td>
          <td>{row.errors.length ? row.errors.map(code => ROSTER_ERRORS[code]).join('، ') : roster.committed ? 'تم الإنشاء' : 'جاهز'}</td>
        </tr>)}</tbody>
      </table>
      {!roster.committed && <div className="teacher-roster-actions">
        <button type="button" className="btn" disabled={busy || !readyRows.length} onClick={commitRoster}>تأكيد إنشاء الحسابات ({readyRows.length})</button>
        <button type="button" className="btn outline" disabled={busy} onClick={() => setRoster(null)}>إلغاء المعاينة</button>
      </div>}
    </section>}
    {credentials.length > 0 && <section className="institution-panel" aria-label="كلمات مرور مؤقتة">
      <h3>بيانات الدخول المؤقتة (تظهر مرة واحدة)</h3>
      <p>شارك كلمة مرور كل معلم معه فقط من قناة آمنة. لا يُنشئ هذا النظام بريداً إلكترونياً.</p>
      {allowExport && <>
        <p><strong>ملف Excel يحتوي على كلمات مرور مقروءة. احفظه في مكان خاص واحذفه بعد تسليم بيانات الدخول.</strong></p>
        <button type="button" className="btn" disabled={busy} onClick={exportCredentials}>تنزيل بيانات الدخول (Excel)</button>
      </>}
      {(!allowExport || revealCredentials) && credentials.map(row => <p key={row.login_identifier}><bdi dir="ltr">{row.login_identifier}</bdi> : <code>{row.temporary_password || 'تم اختيار كلمة مرور يدوياً'}</code></p>)}
      <div className="teacher-roster-actions">
        {allowExport && !revealCredentials && <button type="button" className="btn outline" onClick={() => setRevealCredentials(true)}>عرض كلمات المرور</button>}
        <button type="button" className="btn outline" onClick={() => setCredentialResult(null)}>{allowExport ? 'إغلاق بيانات الدخول' : 'إخفاء كلمات المرور'}</button>
      </div>
    </section>}
    <h3>إدارة الحسابات الداخلية</h3>
    {items.length === 0 && <p>لا توجد حسابات داخلية بعد.</p>}
    {items.map(item => <article className="institution-panel" key={item.id}>
      <b>{item.name}</b> <bdi dir="ltr">{item.username}@{domain}</bdi>
      <p>{item.is_active && item.membership_active ? 'نشط' : 'معطّل'}{item.must_change_password ? ' | مطلوب تغيير كلمة المرور' : ''}</p>
      <button className="btn outline" disabled={busy} type="button" onClick={() => {
        if (!window.confirm('سيتم تغيير حالة الحساب وإلغاء جلساته القديمة، هل تريد المتابعة؟')) return
        execute(() => setInstitutionInternalTeacherActive(slug, item.id, !item.is_active), 'تم تحديث حالة الحساب')
      }}>{item.is_active ? 'تعطيل' : 'تفعيل'}</button>
      <button className="btn outline" disabled={busy} type="button" onClick={() => {
        if (!window.confirm('إنشاء كلمة مرور أولية جديدة وإلغاء جميع الجلسات القديمة؟')) return
        execute(() => resetInstitutionInternalTeacherPassword(slug, item.id), 'تم إنشاء كلمة مرور أولية جديدة')
      }}>إعادة تعيين كلمة المرور</button>
    </article>)}
    {cursor && <button type="button" className="btn outline" disabled={busy} onClick={() => reload(cursor).catch(e => setError(e.message))}>عرض المزيد</button>}
  </section>
}
