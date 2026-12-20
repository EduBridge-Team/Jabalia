import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { request } from '../../../api/core'
import { useSchoolResource } from '../../../components/School/useSchoolResource'
import { KindSelect, SubmissionsList } from '../../../components/Teaching/TeachingSubmissions'
import { PREP, choiceKey, choiceLabel, submissionPayload } from '../../../components/Teaching/submissionForm.js'
import '../../../styles/jabalia-pages.css'

const PATH = '/institutions/jabalia/my-teaching-submissions'
const EMPTY_FORM = { title: '', content: '', lesson_on: '', target: '' }

export default function TeacherTeachingSubmissionsPage() {
  const [kind, setKind] = useState(PREP)
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [drafts, setDrafts] = useState({})
  const form = drafts[kind] || EMPTY_FORM
  const setForm = next => setDrafts(previous => ({ ...previous, [kind]: typeof next === 'function' ? next(previous[kind] || EMPTY_FORM) : next }))
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const inFlight = useRef(false)
  const options = useSchoolResource(`${PATH}/options`)
  const choices = (kind === PREP ? options.data?.periods : options.data?.plans) || []
  const target = form.target ? choices.find(candidate => choiceKey(kind, candidate) === form.target) : choices.length === 1 ? choices[0] : null
  const update = (field, value) => setForm(previous => ({ ...previous, [field]: value }))
  const changeKind = value => {
    setKind(value); setPage(1); setError(''); setMessage('')
  }
  const submit = async event => {
    event.preventDefault()
    if (!target || inFlight.current) return
    inFlight.current = true
    setBusy(true); setError(''); setMessage('')
    try {
      await request(PATH, { method: 'POST', body: JSON.stringify(submissionPayload(kind, target, form)) })
      setForm(EMPTY_FORM); setPage(1); setRevision(value => value + 1)
      setMessage('تم إرسال الطلب للمدير للمراجعة.')
    } catch (err) {
      setError(err.message)
    } finally {
      inFlight.current = false
      setBusy(false)
    }
  }

  return <div className="role-page role-teacher jabalia-page" dir="rtl">
    <main className="container container-wide role-dashboard teaching-submissions">
      <header className="jabalia-page-head">
        <div><h1>تحضير الحصص والخطط التدريسية</h1><p>أرسل عملك إلى مدير المدرسة وتابع اعتماده هنا.</p></div>
        <Link className="btn outline" to="/teacher">لوحة المعلم</Link>
      </header>
      <section className="institution-panel" aria-labelledby="new-teaching-submission">
        <h2 id="new-teaching-submission">إرسال طلب جديد</h2>
        <KindSelect kind={kind} onChange={changeKind} disabled={busy} />
        {options.loading && <p role="status">جارٍ تحميل التكليفات…</p>}
        {options.error && <div><p role="alert">{options.error}</p><button type="button" className="btn outline" onClick={options.reload}>إعادة المحاولة</button></div>}
        {options.data && !choices.length && <p>{kind === PREP ? 'لا توجد حصص مجدولة لتكليفاتك الحالية.' : 'لا توجد فصول دراسية متاحة لتكليفاتك الحالية.'}</p>}
        {choices.length > 0 && <form onSubmit={submit}>
          <fieldset disabled={busy} className="teaching-form">
            {(choices.length !== 1 || !target) && <label>{kind === PREP ? 'الحصة المجدولة' : 'الشعبة والمادة والفصل الدراسي'}
              <select required aria-describedby={target ? 'teaching-selected-target' : undefined} value={form.target} onChange={event => setForm(previous => ({ ...previous, target: event.target.value, lesson_on: '' }))}>
                <option value="">اختر من تكليفاتك</option>
                {choices.map(row => <option key={choiceKey(kind, row)} value={choiceKey(kind, row)}>{choiceLabel(kind, row, choices)}</option>)}
              </select>
            </label>}
            {target && <p id="teaching-selected-target" className="teaching-target-summary">{choiceLabel(kind, target, choices)}</p>}
            {kind === PREP && <label>تاريخ الحصة
              <input type="date" required disabled={!target} min={target?.scheduled_term_starts_on || target?.year_starts_on} max={target?.scheduled_term_ends_on || target?.year_ends_on} value={form.lesson_on} onChange={event => update('lesson_on', event.target.value)} />
            </label>}
            <label>العنوان <input required maxLength={160} value={form.title} onChange={event => update('title', event.target.value)} /></label>
            <label>{kind === PREP ? 'نص تحضير الحصة' : 'نص الخطة التدريسية'}
              <textarea required rows={7} maxLength={12000} value={form.content} onChange={event => update('content', event.target.value)} />
            </label>
            <button type="submit" className="btn primary" disabled={!target || !form.title.trim() || !form.content.trim()}>{busy ? 'جارٍ الإرسال…' : 'إرسال للمراجعة'}</button>
          </fieldset>
        </form>}
        {message && <p role="status">{message}</p>}
        {error && <p role="alert">{error}</p>}
      </section>
      <section className="institution-panel" aria-labelledby="sent-teaching-submissions">
        <h2 id="sent-teaching-submissions">طلباتي المرسلة</h2>
        <SubmissionsList key={`${kind}:${page}:${revision}`} path={`${PATH}?kind=${kind}&page=${page}`} page={page} setPage={setPage} busy={busy} />
      </section>
    </main>
  </div>
}
