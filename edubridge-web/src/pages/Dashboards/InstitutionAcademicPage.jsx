import { useCallback, useEffect, useState } from 'react'
import { BookOpen, Layers3, LoaderCircle, RefreshCw } from 'lucide-react'
import { fetchInstitutionAcademicOverview, fetchInstitutionSchools } from '../../api'
import InstitutionAcademicSetup from '../../components/Institution/InstitutionAcademicSetup'
import { useInstitution } from '../../institutionContext'
import '../../styles/institution-operations.css'
import '../../styles/jabalia-pages.css'

// Classes, sections and subjects of the single Jabalia school. Replaces the
// multi-school "إدارة المدارس" page in the director's menu (docs/adr/0001):
// the school is resolved from the organization, never chosen from a list.
export default function InstitutionAcademicPage() {
  const { slug, loading: institutionLoading, error: institutionError } = useInstitution()
  const [schools, setSchools] = useState([])
  const [schoolId, setSchoolId] = useState(null)
  const [academic, setAcademic] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    if (!slug) return undefined
    let active = true
    fetchInstitutionSchools(slug)
      .then((data) => {
        if (!active) return
        const list = (data?.schools || []).filter((school) => school.is_active !== false)
        setSchools(list)
        setSchoolId(list[0]?.id || null)
        if (!list.length) setLoading(false)
      })
      .catch((err) => { if (active) { setError(err.message); setLoading(false) } })
    return () => { active = false }
  }, [slug])

  const loadAcademic = useCallback(async ({ quiet = false } = {}) => {
    if (!slug || !schoolId) return
    if (!quiet) setLoading(true)
    setError('')
    try {
      setAcademic(await fetchInstitutionAcademicOverview(slug, schoolId))
    } catch (err) {
      setError(err.message)
      if (quiet) throw err
    } finally {
      setLoading(false)
    }
  }, [slug, schoolId])

  useEffect(() => { loadAcademic() }, [loadAcademic])

  if (institutionLoading) {
    return <p className="state" role="status"><LoaderCircle className="spin" size={18} aria-hidden="true" /> جارِ التحميل…</p>
  }
  if (!slug) {
    return <p className="state error" role="alert">{institutionError || 'تعذر تحديد المدرسة.'}</p>
  }

  const subjects = academic?.subjects || []
  const grades = academic?.grades || []
  const sections = academic?.sections || []

  return (
    <div className="role-page role-institution institution-operations-page jabalia-page">
      <main className="container container-wide">
        <header className="jabalia-page-head">
          <div>
            <span className="role-eyebrow"><Layers3 size={17} aria-hidden="true" /> الشؤون الأكاديمية</span>
            <h1>الصفوف والشعب والمواد</h1>
            <p>الهيكل الأكاديمي للمدرسة: الصفوف وشعبها والمواد المعتمدة. تُستخدم هذه البيانات في الجدول والحضور.</p>
          </div>
          <button className="btn outline" type="button" onClick={() => loadAcademic()} disabled={loading || !schoolId}>
            <RefreshCw size={16} aria-hidden="true" /> تحديث
          </button>
        </header>

        {schools.length > 1 && (
          <label className="jabalia-inline-field">
            المدرسة
            <select value={schoolId || ''} onChange={(event) => setSchoolId(Number(event.target.value))}>
              {schools.map((school) => <option key={school.id} value={school.id}>{school.name}</option>)}
            </select>
          </label>
        )}

        {loading && <p className="state" role="status"><LoaderCircle className="spin" size={18} aria-hidden="true" /> جارِ تحميل البيانات…</p>}
        {error && <p className="state error" role="alert">{error}</p>}
        {!loading && !error && !schoolId && <p className="state">لا توجد مدرسة مفعّلة مرتبطة بالمؤسسة.</p>}

        {!loading && academic && (
          <>
            <div className="jabalia-two-columns">
              <section className="institution-panel" aria-labelledby="subjects-heading">
                <h2 id="subjects-heading"><BookOpen size={19} aria-hidden="true" /> المواد ({subjects.length})</h2>
                {subjects.length === 0 ? <p className="state">لم تُسجّل مواد بعد.</p> : (
                  <ul className="jabalia-chip-list">
                    {subjects.map((subject) => (
                      <li key={subject.id} className={subject.is_active === false ? 'is-muted' : ''}>
                        {subject.name}{subject.code ? <small dir="ltr"> {subject.code}</small> : null}
                        {subject.is_active === false && <small> (غير مفعّلة)</small>}
                      </li>
                    ))}
                  </ul>
                )}
              </section>

              <section className="institution-panel" aria-labelledby="grades-heading">
                <h2 id="grades-heading"><Layers3 size={19} aria-hidden="true" /> الصفوف والشعب ({grades.length} / {sections.length})</h2>
                {grades.length === 0 ? <p className="state">لم تُسجّل صفوف بعد.</p> : (
                  <ul className="jabalia-grade-list">
                    {grades.map((grade) => {
                      const gradeSections = sections.filter((section) => String(section.grade_id) === String(grade.id))
                      return (
                        <li key={grade.id}>
                          <strong>{grade.name}</strong>
                          <span>{gradeSections.length ? gradeSections.map((section) => section.name).join('، ') : 'لا توجد شعب'}</span>
                        </li>
                      )
                    })}
                  </ul>
                )}
              </section>
            </div>

            <InstitutionAcademicSetup
              slug={slug}
              schoolId={schoolId}
              academic={academic}
              onRefresh={() => loadAcademic({ quiet: true })}
            />
          </>
        )}
      </main>
    </div>
  )
}
