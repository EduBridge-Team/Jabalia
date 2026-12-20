import JabaliaSchoolChoice from '../../components/Institution/JabaliaSchoolChoice'
import { choiceId } from '../../components/Institution/jabaliaChoices'
import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { request } from '../../api/core'
import { useInstitution } from '../../institutionContext'
import { useSchoolResource } from '../../components/School/useSchoolResource'
import { KindSelect, SubmissionsList } from '../../components/Teaching/TeachingSubmissions'
import { PREP } from '../../components/Teaching/submissionForm.js'
import '../../styles/jabalia-pages.css'

function Queue({ basePath }) {
  const [kind, setKind] = useState(PREP)
  const [status, setStatus] = useState('pending')
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const inFlight = useRef(false)
  const filter = setter => value => { setter(value); setPage(1); setMessage(''); setError('') }
  const approve = async id => {
    if (inFlight.current) return
    inFlight.current = true
    setBusy(true); setMessage(''); setError('')
    try {
      await request(`${basePath}/${id}/approve`, { method: 'POST' })
      setMessage('تم اعتماد هذا الطلب فقط.')
      setPage(1)
      setRevision(value => value + 1)
    } catch (err) {
      setError(err.message)
    } finally {
      inFlight.current = false
      setBusy(false)
    }
  }
  return <>
    <div className="teaching-filters">
      <KindSelect kind={kind} onChange={filter(setKind)} disabled={busy} />
      <label>حالة الطلب
        <select value={status} onChange={event => filter(setStatus)(event.target.value)} disabled={busy}>
          <option value="pending">بانتظار الاعتماد</option><option value="approved">معتمد</option>
        </select>
      </label>
    </div>
    {message && <p role="status">{message}</p>}
    {error && <p role="alert">{error}</p>}
    <SubmissionsList key={`${kind}:${status}:${page}:${revision}`} path={`${basePath}?kind=${kind}&status=${status}&page=${page}`} page={page} setPage={setPage} busy={busy} onApprove={approve} />
  </>
}

export default function InstitutionTeachingSubmissionsPage() {
  const { slug, loading, error } = useInstitution()
  const path = slug === 'jabalia' ? `/institutions/${encodeURIComponent(slug)}/schools` : null
  const schools = useSchoolResource(path)
  const [selected, setSelected] = useState('')
  const active = (schools.data?.schools || []).filter(school => school.is_active)
  const schoolId = choiceId(active, selected)

  return <div className="role-page role-institution jabalia-page" dir="rtl">
    <main className="container container-wide role-dashboard teaching-submissions">
      <header className="jabalia-page-head">
        <div><h1>مراجعة التحضير والخطط التدريسية</h1><p>افتح الطلب واقرأ محتواه قبل اعتماده. يُعتمد كل طلب على حدة.</p></div>
        <Link className="btn outline" to="/institution">لوحة المدير</Link>
      </header>
      <section className="institution-panel" aria-label="طلبات المدرسة">
        {(loading || schools.loading) && <p role="status">جارٍ تحميل المدارس…</p>}
        {error && <p role="alert">{error}</p>}
        {!loading && !error && !path && <p>هذه الصفحة متاحة لمدير مدرسة جباليا.</p>}
        {schools.error && <div><p role="alert">{schools.error}</p><button type="button" className="btn outline" onClick={schools.reload}>إعادة المحاولة</button></div>}
        {schools.data && !active.length && <p>لا توجد مدارس نشطة.</p>}
        {!loading && !error && path && active.length > 0 && <>
          <JabaliaSchoolChoice schools={active} value={schoolId} onChange={event => setSelected(event.target.value)} />
          {schoolId && <Queue key={schoolId} basePath={`${path}/${schoolId}/teaching-submissions`} />}
        </>}
      </section>
    </main>
  </div>
}
