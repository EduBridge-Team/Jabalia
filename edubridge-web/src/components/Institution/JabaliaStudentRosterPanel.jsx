import { useState } from 'react'
import { request } from '../../api/core'
import { rosterSectionCode, studentRosterRows } from './studentRosterRows'
import { sectionChoiceLabel } from './jabaliaChoices'

const statusText = {
  columns: 'أعمدة إضافية غير مسموح بها',
  missing_id: 'رقم الهوية مفقود',
  id_format: 'اكتب رقم الهوية كنص في Excel',
  duplicate_id: 'رقم الهوية مكرر في هذا الملف',
  section: 'رمز الشعبة غير صالح لهذه السنة',
  no_match: 'لا يوجد سجل مؤهل مطابق',
  ambiguous: 'توجد مطابقة غير فريدة، راجع السجل',
  admission_review: 'يتطلب مراجعة الالتحاق',
  already_present: 'مسجل بالفعل في هذه الشعبة',
  different_placement: 'مسجل في شعبة أخرى، لا يُنقل تلقائيًا',
  prior_placement: 'يوجد تسجيل سابق في الشعبة',
  full: 'لا توجد سعة كافية في الشعبة',
  eligible: 'مؤهل لاعتماد التسجيل',
  imported: 'تم التسجيل',
}

export default function JabaliaStudentRosterPanel({ schoolId, year, sections, onApproved }) {
  const [file, setFile] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [preview, setPreview] = useState(null)
  const [token, setToken] = useState(null)
  const [receipt, setReceipt] = useState(null)
  const base = `/institutions/jabalia/schools/${schoolId}/academic/student-roster`

  async function read(event) {
    event.preventDefault()
    if (busy || !file || !year) return
    setBusy(true); setPreview(null); setToken(null); setReceipt(null); setError('')
    try {
      if (!/\.xlsx$/i.test(file.name)) throw new Error('اختر ملف Excel بتنسيق XLSX.')
      const { readRosterWorkbook } = await import('./teacherRosterWorkbook.js')
      let matrix
      try { matrix = await readRosterWorkbook(file, { student: true }) } catch {
        throw new Error('تعذرت قراءة الملف. استخدم قالب Excel بورقة واحدة ودون صيغ أو دمج خلايا.')
      }
      const rows = studentRosterRows(matrix, sections)
      const invalid = rows.filter(item => item.errors.length)
      const valid = rows.filter(item => !item.errors.length).map(({ row, national_id, section_id }) => ({ row, national_id, section_id }))
      let result = { rows: [] }
      if (valid.length) {
        try {
          result = await request(`${base}/preview`, { method: 'POST', body: JSON.stringify({ year_id: year.id, rows: valid }) })
        } catch (e) {
          throw new Error(e.status === 403 ? 'معاينة كشف الطلاب متاحة لمدير المدرسة المعيّن فقط.' : 'تعذرت معاينة الكشف. لم تُحفظ أي تغييرات.')
        }
      }
      setPreview([...invalid, ...result.rows].sort((a, b) => a.row - b.row))
      setToken(result.preview_token || null)
    } catch (e) {
      setError(e.message)
    } finally { setBusy(false) }
  }

  const eligible = preview?.filter(item => item.status === 'eligible').length || 0
  async function approve() {
    if (busy || !token || !eligible) return
    if (!window.confirm(`اعتماد تسجيل ${eligible} طالبًا مؤهلًا؟ لن تتغير الأسطر الأخرى أو طلبات الالتحاق.`)) return
    setBusy(true); setError('')
    try {
      const result = await request(`${base}/approve`, { method: 'POST', body: JSON.stringify({ preview_token: token }) })
      const results = new Map(result.rows.map(item => [item.row, item]))
      setPreview(old => old.map(item => results.get(item.row) || item))
      setReceipt(result.rows.filter(item => item.status === 'imported').length)
      if (onApproved) Promise.resolve(onApproved()).catch(() => {}) // The import receipt remains valid if the separate refresh fails.
    } catch {
      setError('تعذّر التحقق من اعتماد الكشف. أعد المعاينة لمعرفة حالة التسجيل الحالية.')
    } finally { setToken(null); setBusy(false) }
  }

  return <section className="institution-panel jabalia-student-roster" aria-label="استيراد كشف الطلاب من Excel">
    <h3>استيراد كشف الطلاب من Excel</h3>
    <p><a href="/student-roster-template.xlsx" download>تنزيل قالب Excel للطلاب</a></p>
    <p>أدخل الهوية كنص للحفاظ على الأصفار في بدايتها. استخدم رمز الشعبة من القائمة أدناه. يجب اعتماد التسجيل بعد المعاينة. لا يحل استيراد الكشف محل الموافقة على طلبات الالتحاق.</p>
    {!year || !sections.length ? <p>يلزم توفر سنة دراسية حالية وشعبة نشطة قبل معاينة الكشف.</p> : <>
      <p>السنة الدراسية: <strong>{year.name}</strong></p>
      <details><summary>رموز الشعب لهذه السنة</summary><ul>
        {sections.map(section => <li key={section.id}>{sectionChoiceLabel(section, sections, { compact: false })}: <bdi>{rosterSectionCode(section)}</bdi></li>)}
      </ul></details>
      <form className="institution-school-form" onSubmit={read}>
        <label>ملف كشف الطلاب<input type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" disabled={busy} onChange={event => {
          setFile(event.target.files?.[0] || null); setPreview(null); setToken(null); setReceipt(null); setError('')
        }} /></label>
        <button type="submit" className="btn outline" disabled={busy || !file}>{busy ? 'جارِ المعاينة…' : 'معاينة الكشف'}</button>
      </form>
      {error && <p className="state error" role="alert">{error}</p>}
      {preview && <div aria-label="نتائج معاينة كشف الطلاب">
        <h4>نتيجة المعاينة</h4>
        {receipt === null ? <p>هذه نتيجة المعاينة، وليست تأكيد تسجيل. لن تظهر أرقام الهوية هنا.</p>
          : <p role="status">{receipt ? `تم تسجيل ${receipt} من الطلاب.` : 'الطلاب المؤهلون مسجلون بالفعل. لم يُضَف أي تسجيل.'}</p>}
        {token && eligible > 0 && <button className="btn" type="button" disabled={busy} onClick={approve}>اعتماد تسجيل الطلاب المؤهلين ({eligible})</button>}
        <ul className="jabalia-student-roster-results">{preview.map(row => <li key={row.row}>السطر <bdi>{row.row}</bdi>: {(row.errors || [row.status]).map(code => statusText[code] || 'يتطلب مراجعة').join('، ')}</li>)}</ul>
      </div>}
    </>}
  </section>
}
