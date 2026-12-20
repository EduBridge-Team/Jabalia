import JabaliaHomeroomAppointments from '../../components/Institution/JabaliaHomeroomAppointments'
import JabaliaSchoolChoice from '../../components/Institution/JabaliaSchoolChoice'
import { choiceId, jabaliaSchoolOptions } from '../../components/Institution/jabaliaChoices'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { BookOpen, Layers3, LoaderCircle, RefreshCw } from 'lucide-react'
import { fetchInstitutionAcademicOverview, fetchInstitutionSchools } from '../../api'
import InstitutionAcademicSetup from '../../components/Institution/InstitutionAcademicSetup'
import { useInstitution } from '../../institutionContext'
import '../../styles/institution-operations.css'
import '../../styles/jabalia-pages.css'

// Classes, sections and subjects of the single Jabalia school. Replaces the
// multi-school "إدارة المدارس" page in the director's menu (docs/adr/0001):
// Use the only active school when unique; retain the chooser if more exist.
export default function InstitutionAcademicPage({ settings = false }) {
  const { slug, loading: institutionLoading, error: institutionError } = useInstitution()
  const [schools, setSchools] = useState([])
  const [schoolId, setSchoolId] = useState(null)
  const [academic, setAcademic] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const version = useRef(0)

  useEffect(() => {
    if (!slug || (settings && slug !== 'jabalia')) return undefined
    let active = true
    fetchInstitutionSchools(slug)
      .then((data) => {
        if (!active) return
        const list = (data?.schools || []).filter((school) => school.is_active !== false)
        setSchools(list)
        setSchoolId(slug === 'jabalia' ? choiceId(jabaliaSchoolOptions(list)) : list[0]?.id || null)
        if (!list.length || slug === 'jabalia' && list.length > 1) setLoading(false)
      })
      .catch((err) => { if (active) { setError(err.message); setLoading(false) } })
    return () => { active = false }
  }, [slug, settings])

  const loadAcademic = useCallback(async ({ quiet = false } = {}) => {
    if (!slug || !schoolId) return
    const attempt = ++version.current
    if (!quiet) setLoading(true)
    setError('')
    try {
      const latest = await fetchInstitutionAcademicOverview(slug, schoolId)
      if (attempt === version.current) setAcademic(latest)
    } catch (err) {
      if (attempt === version.current) setError(err.message)
      if (quiet) throw err
    } finally {
      if (attempt === version.current) setLoading(false)
    }
  }, [slug, schoolId])

  useEffect(() => {
    loadAcademic()
    return () => { version.current += 1 }
  }, [loadAcademic])

  if (institutionLoading) {
    return <p className="state" role="status"><LoaderCircle className="spin" size={18} aria-hidden="true" /> جارِ التحميل…</p>
  }
  if (!slug || (settings && slug !== 'jabalia')) {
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
            <h1>{settings ? 'إعدادات المدرسة' : 'الصفوف والشعب والمواد'}</h1>
            <p>{settings ? 'إدارة الهيكل الأكاديمي: السنوات والفصول والصفوف والشعب.' : 'الهيكل الأكاديمي للمدرسة: الصفوف وشعبها والمواد المعتمدة.'}</p>
          </div>
          <button className="btn outline" type="button" onClick={() => loadAcademic()} disabled={loading || !schoolId}>
            <RefreshCw size={16} aria-hidden="true" /> تحديث
          </button>
        </header>

        {slug === 'jabalia' ? <JabaliaSchoolChoice schools={schools} value={schoolId} onChange={(event) => { version.current += 1; setAcademic(null); setLoading(Boolean(event.target.value)); setSchoolId(event.target.value) }} /> : schools.length > 1 && (
          <label className="jabalia-inline-field">
            المدرسة
            <select value={schoolId || ''} onChange={(event) => setSchoolId(Number(event.target.value))}>
              {schools.map((school) => <option key={school.id} value={school.id}>{school.name}</option>)}
            </select>
          </label>
        )}

        {loading && <p className="state" role="status"><LoaderCircle className="spin" size={18} aria-hidden="true" /> جارِ تحميل البيانات…</p>}
        {error && <p className="state error" role="alert">{error}</p>}
        {!loading && !error && !schools.length && <p className="state">لا توجد مدرسة مفعّلة مرتبطة بالمؤسسة.</p>}

        {!loading && academic && (
          <>
            {!settings && <div className="jabalia-two-columns">
              <section className="institution-panel" aria-labelledby="subjects-heading">
                <h2 id="subjects-heading"><BookOpen size={19} aria-hidden="true" /> المواد ({subjects.length})</h2>
                {subjects.length === 0 ? <p className="state">لم تُسجّل مواد بعد.</p> : (
                  <ul className="jabalia-chip-list">
                    {subjects.map((subject) => (
                      <li key={subject.id} className={subject.is_active === false ? 'is-muted' : ''}>
                        {subject.name}{subject.code ? <small> (<bdi>{subject.code}</bdi>)</small> : null}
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
                          {(slug !== 'jabalia' || gradeSections.length !== 1) && <span>{gradeSections.length ? gradeSections.map((section) => section.name).join('، ') : 'لا توجد شعب'}</span>}
                        </li>
                      )
                    })}
                  </ul>
                )}
              </section>
            </div>}

            {settings && slug === 'jabalia' && <JabaliaHomeroomAppointments key={schoolId} schoolId={schoolId} />}
            {(!settings && slug === 'jabalia') ? <p><Link className="btn outline" to="/institution/settings">إعدادات المدرسة</Link></p> : <InstitutionAcademicSetup
              slug={slug}
              schoolId={schoolId}
              academic={academic}
              onRefresh={() => loadAcademic({ quiet: true })}
            />}
          </>
        )}
      </main>
    </div>
  )
}
