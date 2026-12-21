import JabaliaSectionChoice from '../../components/Institution/JabaliaSectionChoice'
import JabaliaSchoolChoice from '../../components/Institution/JabaliaSchoolChoice'
import { choiceId, jabaliaSchoolOptions } from '../../components/Institution/jabaliaChoices'
import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import {
  fetchInstitutionSchools, fetchInstitutionAcademicOverview, fetchInstitutionParticipants,
  fetchInstitutionTimetable, createInstitutionTimetableEntry, updateInstitutionTimetableEntry, deleteInstitutionTimetableEntry,
  fetchJabaliaTimetableSettings, updateJabaliaTimetableSettings,
  fetchJabaliaTermBellPeriods, updateJabaliaTermBellPeriods,
  fetchJabaliaSubjectQuotas, updateJabaliaSubjectQuota,
} from '../../api'
import { useInstitution } from '../../institutionContext'
import JabaliaTimetableCoveragePanel from '../../components/Institution/JabaliaTimetableCoveragePanel'
import InstitutionWeeklyGrid from '../../components/Institution/InstitutionWeeklyGrid'
import TimetableLessonEdit from '../../components/Institution/TimetableLessonEdit'
import TimetableOverlapDialog from '../../components/Institution/TimetableOverlapDialog'
import { defaultTimetableTerm, entriesForTerm, startsLegacyTimetableCutover, termsForYear } from '../../components/Institution/jabaliaTimetableTerms'
import { saveQuotaWithRefresh } from '../../components/Institution/quotaSaveFeedback'
import '../../styles/institution-operations.css'

const CUTOVER_NOTICE = 'حفظ أول حصة في هذا الفصل سيُظهر جدول الفصل للمدرسة بدل الجدول السابق، حتى لو لم يكتمل بعد. لن تُحذف حصص الجدول السابق.'

const DAYS = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت']
const ISO_DAYS = [7, 1, 2, 3, 4, 5, 6]
const EMPTY = { academic_year_id: '', section_id: '', subject_id: '', teacher_id: '', weekday: '7', period_number: '1', room: '' }

export default function InstitutionTimetablePage() {
  const { slug, loading: contextLoading } = useInstitution()
  const [searchParams] = useSearchParams()
  const requestedSchool = searchParams.get('school') || ''
  const requestedTeacher = searchParams.get('teacher') || ''
  const requestedSection = searchParams.get('section') || ''
  const requestedSubject = searchParams.get('subject') || ''
  const [schools, setSchools] = useState([])
  const [schoolsLoaded, setSchoolsLoaded] = useState(false)
  const [schoolId, setSchoolId] = useState('')
  const [academic, setAcademic] = useState(null)
  const [participants, setParticipants] = useState(null)
  const [entries, setEntries] = useState([])
  const [termId, setTermId] = useState('')
  const [today, setToday] = useState('')
  const [schoolDraft, setSchoolDraft] = useState(null)
  const [schoolSettings, setSchoolSettings] = useState(null)
  const [termView, setTermView] = useState(null)
  const termKey = `${schoolId}:${termId}`
  const termConfig = termView?.key === termKey ? termView : null
  const timetableSettings = termId ? termConfig?.draft : schoolDraft
  const savedTimetableSettings = termId ? termConfig?.settings : schoolSettings
  const setTimetableSettings = (update) => {
    if (termId) setTermView((old) => old?.key === termKey ? { ...old, draft: update(old.draft) } : old)
    else setSchoolDraft(update)
  }
  const [subjectQuotas, setSubjectQuotas] = useState([])
  const [quotaForm, setQuotaForm] = useState({ section_id: '', subject_id: '', weekly_periods: '' })
  const [form, setForm] = useState(EMPTY)
  const [filterYear, setFilterYear] = useState('')
  const [filterSection, setFilterSection] = useState('')
  const [filterTeacher, setFilterTeacher] = useState('')
  const [filterSubject, setFilterSubject] = useState('')
  const [filterDay, setFilterDay] = useState('')
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [overlapWarning, setOverlapWarning] = useState(null)
  const [editingEntry, setEditingEntry] = useState(null)
  const [editError, setEditError] = useState('')

  useEffect(() => {
    if (!slug) return
    if (slug === 'jabalia' && requestedSchool) { setSchoolId(''); setAcademic(null) }
    let active = true
    fetchInstitutionSchools(slug).then(({ schools: data = [] }) => {
      if (!active) return
      const list = slug === 'jabalia' ? jabaliaSchoolOptions(data) : data
      setSchools(list); setSchoolsLoaded(true)
      if (slug === 'jabalia') {
        setSchoolId((current) => choiceId(list, requestedSchool || current))
        setError(requestedSchool && !choiceId(list, requestedSchool) ? 'المدرسة المحددة في الرابط غير متاحة.' : '')
      } else setSchoolId((current) => current || (list.some((school) => String(school.id) === requestedSchool) ? requestedSchool : String(list[0]?.id || '')))
    }).catch((err) => { if (active) setError(err.message) })
    return () => { active = false }
  }, [slug, requestedSchool])

  useEffect(() => {
    if (!slug || !schoolId) return
    let active = true
    setLoading(true)
    setOverlapWarning(null); setEditingEntry(null); setEditError('')
    setAcademic(null); setParticipants(null); setEntries([]); setSchoolDraft(null); setSchoolSettings(null); setTermView(null); setSubjectQuotas([])
    Promise.allSettled([
      fetchInstitutionAcademicOverview(slug, schoolId),
      fetchInstitutionParticipants(slug, schoolId),
      fetchInstitutionTimetable(slug, schoolId, { includeHistory: slug === 'jabalia' }),
      slug === 'jabalia' ? fetchJabaliaTimetableSettings(slug, schoolId) : Promise.resolve(null),
      slug === 'jabalia' ? fetchJabaliaSubjectQuotas(slug, schoolId) : Promise.resolve(null),
     ]).then((results) => {
      const [a, p, t, settings, quotas] = results.map(result => result.status === 'fulfilled' ? result.value : null)
      const failures = results.map((result, index) => result.status === 'rejected' ? ['الهيكل الأكاديمي', 'المعلمون', 'الحصص المحفوظة', 'إعدادات الدوام', 'الحصص الأسبوعية'][index] : null).filter(Boolean)
      if (!active) return
      setAcademic(a); setParticipants(p); setEntries(t?.timetable || []); setSchoolDraft(settings); setSchoolSettings(settings); setSubjectQuotas(quotas?.quotas || [])
      const linkedSection = requestedSection && (a?.sections || []).find((section) => String(section.id) === requestedSection)
      const year = (slug === 'jabalia' && linkedSection && (a?.academic_years || []).find((y) => String(y.id) === String(linkedSection.academic_year_id))) || (a?.academic_years || []).find((y) => y.is_current) || a?.academic_years?.[0]
      setQuotaForm({ section_id: '', subject_id: '', weekly_periods: '' })
      setToday(t?.today || ''); setTermId(defaultTimetableTerm(a?.academic_terms || [], t?.timetable || [], year?.id, t?.today))
      setForm({ ...EMPTY, academic_year_id: String(year?.id || ''), weekday: String(settings?.weekdays?.[0] ?? 7) })
      setFilterTeacher(requestedTeacher && (p?.teachers || []).some((teacher) => String(teacher.id) === requestedTeacher) ? requestedTeacher : '')
      setFilterSection(requestedSection && (a?.sections || []).some((section) => String(section.id) === requestedSection) ? requestedSection : '')
      setFilterSubject(requestedSubject && (a?.subjects || []).some((subject) => String(subject.id) === requestedSubject) ? requestedSubject : '')
      setError(slug === 'jabalia' && requestedSection && !linkedSection && a ? 'الصف المحدد في الرابط غير متاح.' : failures.length ? `تعذر تحميل: ${failures.join('، ')}. باقي البيانات المتاحة معروضة. حاول تحديث الصفحة.` : '')
    }).catch((err) => { if (active) setError(err.message) })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [slug, schoolId, requestedTeacher, requestedSection, requestedSubject])

  useEffect(() => {
    if (slug !== 'jabalia' || !schoolId || !termId || !academic) return
    let active = true
    fetchJabaliaTermBellPeriods(slug, schoolId, termId).then((data) => {
      if (String(data.term_id) !== termId || !data.settings) throw new Error('تعذّر التحقق من أوقات هذا الفصل.')
      if (active) setTermView({ ...data, key: termKey, draft: data.settings })
    }).catch((err) => { if (active) setTermView({ key: termKey, error: err.message }) })
    return () => { active = false }
  }, [slug, schoolId, termId, termKey, academic])

  async function refresh() {
    const data = await fetchInstitutionTimetable(slug, schoolId, { includeHistory: slug === 'jabalia' })
    setEntries(data.timetable || [])
    setToday(data.today || '')
  }

  async function refreshManually() {
    if (busy) return
    setBusy(true); setError(''); setMessage('')
    try { await refresh(); setMessage('تم تحديث الجدول من الخادم.') }
    catch (err) { setError(`تعذر تحديث الجدول: ${err.message}`) }
    finally { setBusy(false) }
  }

  async function add(e) {
    e.preventDefault()
    if (busy || loading || !schoolId || overlapWarning || editingEntry || !canAdd || (slug === 'jabalia' && !savedTimetableSettings) || !selectedSection || !form.subject_id) return
    const conflict = scopedEntries.find((entry) =>
      String(entry.academic_year_id) === form.academic_year_id &&
      Number(entry.weekday) === Number(form.weekday) &&
      Number(entry.period_number) === Number(form.period_number) &&
      (String(entry.section_id) === selectedSection ||
        (slug !== 'jabalia' && form.teacher_id && String(entry.teacher_id) === form.teacher_id) ||
        (form.room.trim() && entry.room?.trim() === form.room.trim())))
    if (conflict) {
      setError('تعارض في الجدول: توجد حصة لنفس الشعبة أو المعلم أو الغرفة في هذا اليوم ورقم الحصة.')
      setMessage('')
      return
    }
    if (willReplaceLegacy && !window.confirm(`${CUTOVER_NOTICE}\nهل تريد حفظ الحصة الآن؟`)) return
    return saveLesson({
      academic_year_id: Number(form.academic_year_id),
      ...(slug === 'jabalia' && termId ? { academic_term_id: Number(termId) } : {}),
      section_id: Number(selectedSection),
      subject_id: Number(form.subject_id),
      teacher_id: form.teacher_id ? Number(form.teacher_id) : null,
      weekday: Number(form.weekday),
      period_number: Number(form.period_number),
      room: form.room.trim() || null,
    })
  }

  async function saveLesson(payload, confirmation = null) {
    if (busy) return
    setBusy(true); setError(''); setMessage('')
    try {
      await createInstitutionTimetableEntry(slug, schoolId, confirmation
        ? { ...payload, teacher_overlap_confirmation: confirmation } : payload)
      setOverlapWarning(null)
      setMessage('تم حفظ الحصة على الخادم. جارِ تحديث الجدول…')
      try { await refresh(); setMessage('تم حفظ الحصة وتحديث الجدول.') }
      catch { setMessage('تم حفظ الحصة، لكن تعذر تحديث العرض. اضغط تحديث الجدول للتحقق.') }
      resetFilters()
      setForm((old) => ({ ...old, section_id: '', subject_id: '', teacher_id: '', room: '' }))
    } catch (err) {
      const detail = err.details
      if (!confirmation && slug === 'jabalia' && err.status === 409 && detail?.code === 'teacher_overlap_confirmation_required'
        && detail.overlap && typeof detail.confirmation === 'string') {
        setOverlapWarning({ payload, detail })
      } else {
        setOverlapWarning(null)
        setError(err.message)
      }
    } finally { setBusy(false) }
  }

  async function saveEdit(values) {
    if (busy || !editingEntry) return
    setBusy(true); setEditError(''); setError(''); setMessage('')
    try {
      await updateInstitutionTimetableEntry(slug, schoolId, editingEntry.id, {
        ...values, edit_version: editingEntry.edit_version,
      })
      setEditingEntry(null)
      try { await refresh(); setMessage('تم تعديل الحصة وتحديث الجدول.') }
      catch { setMessage('تم تعديل الحصة، لكن تعذر تحديث العرض. حدّث الجدول للتحقق من النتيجة.') }
    } catch (err) {
      if (err.details?.code === 'timetable_edit_stale' || err.status === 404) {
        setEditingEntry(null)
        try { await refresh(); setError('تغيّرت الحصة. راجع الجدول المحدّث ثم افتح التعديل من جديد.') }
        catch { setError('تغيّرت الحصة. حدّث الجدول قبل فتح التعديل من جديد.') }
      } else {
        setEditError(err.message)
      }
    } finally { setBusy(false) }
  }

  async function remove(entry) {
    if (busy || !window.confirm('هل تريد حذف هذه الحصة من الجدول؟')) return
    setBusy(true); setError(''); setMessage('')
    try {
      await deleteInstitutionTimetableEntry(slug, schoolId, entry.id)
      setMessage('تم حذف الحصة. جارِ تحديث العرض…')
      try { await refresh(); setMessage('تم حذف الحصة وتحديث الجدول.') }
      catch { setMessage('تم حذف الحصة، لكن تعذر تحديث العرض. اضغط تحديث الجدول.') }
    } catch (err) { setError(err.message) }
    finally { setBusy(false) }
  }

  async function saveTimetableSettings(event) {
    event.preventDefault()
    if (busy || !timetableSettings || (termId && !termConfig?.can_edit)) return
    const prompt = termId ? 'حفظ أوقات هذا الفصل فقط دون تغيير الحصص المجدولة؟' : 'حفظ إعدادات المدرسة؟ قد يتم رفض التعديل إذا تعارض مع حصص مسجلة.'
    if (!window.confirm(prompt)) return
    setBusy(true); setError(''); setMessage('')
    try {
      if (termId) {
        const saved = await updateJabaliaTermBellPeriods(slug, schoolId, termId, {
          periods: timetableSettings.periods, version: termConfig.version,
        })
        if (String(saved.term_id) !== termId || !saved.settings) throw new Error('تعذّر التحقق من الإعدادات المحفوظة. حدّث الصفحة.')
        setTermView({ ...saved, key: termKey, draft: saved.settings })
        setMessage('تم حفظ أوقات هذا الفصل فقط دون تغيير الحصص.')
      } else {
        const saved = await updateJabaliaTimetableSettings(slug, schoolId, timetableSettings)
        setSchoolDraft(saved.settings || timetableSettings)
        setSchoolSettings(saved.settings || timetableSettings)
        setMessage('تم حفظ مواعيد الدوام على الخادم.')
      }
    } catch (err) { setError(err.message) }
    finally { setBusy(false) }
  }

  async function saveSubjectQuota(event) {
    event.preventDefault()
    if (busy || !quotaSection || !quotaForm.subject_id) return
    setBusy(true); setError(''); setMessage('')
    try {
      const result = await saveQuotaWithRefresh(
        () => updateJabaliaSubjectQuota(slug, schoolId, {
          section_id: Number(quotaSection),
          subject_id: Number(quotaForm.subject_id),
          weekly_periods: Number(quotaForm.weekly_periods),
        }),
        () => fetchJabaliaSubjectQuotas(slug, schoolId),
      )
      if (result.refreshed) setSubjectQuotas(result.quotas)
      setMessage(result.refreshed
        ? 'تم حفظ الحصص الأسبوعية وتحديث القائمة.'
        : 'تم حفظ الحصص الأسبوعية على الخادم، لكن تعذر تحديث القائمة. راجع القيمة من الخادم قبل إعادة الحفظ.')
    } catch (err) { setError(err.message) }
    finally { setBusy(false) }
  }

  const changeSchool = (event) => {
    if (busy) return
    setAcademic(null); setSchoolId(event.target.value); setOverlapWarning(null); setEditingEntry(null)
    setFilterYear(''); setFilterSection(''); setFilterTeacher(''); setFilterSubject(''); setFilterDay('')
    setMessage(''); setError('')
  }

  if (contextLoading) return <main className="container">جارِ تحميل المؤسسة…</main>
  if (!slug) return <main className="container state error">هذه الصفحة متاحة من نطاق المؤسسة فقط.</main>
  const years = academic?.academic_years || []
  const terms = academic?.academic_terms || []
  const selectableTerms = termsForYear(terms, form.academic_year_id)
  const selectedTerm = selectableTerms.find((term) => String(term.id) === termId)
  const historicalFallback = Boolean(selectedTerm?.ends_on && today && selectedTerm.ends_on < today && termConfig?.source === 'school')
  const scopedEntries = slug === 'jabalia' ? entriesForTerm(entries, form.academic_year_id, termId) : entries
  const canAdd = slug !== 'jabalia' || !selectableTerms.length || Boolean(termId)
  const hasLegacy = entriesForTerm(entries, form.academic_year_id, '').length > 0
  const willReplaceLegacy = slug === 'jabalia'
    && years.some(year => String(year.id) === form.academic_year_id && year.is_current)
    && startsLegacyTimetableCutover(terms, entries, form.academic_year_id, termId, today)
  const selectYear = (yearId) => {
    setEditingEntry(null); setTermView(null); setOverlapWarning(null)
    setForm((old) => ({ ...old, academic_year_id: yearId, section_id: '', teacher_id: '' }))
    setTermId(defaultTimetableTerm(terms, entries, yearId, today))
    setFilterSection(''); setMessage(''); setError('')
  }
  const sections = (academic?.sections || []).filter((s) => !form.academic_year_id || String(s.academic_year_id) === form.academic_year_id)
  const selectedSection = slug === 'jabalia' ? choiceId(sections, form.section_id) : form.section_id
  const gridSectionId = choiceId(sections, filterSection)
  const quotaSections = academic?.sections || []
  const quotaSection = choiceId(quotaSections, quotaForm.section_id)
  const subjects = academic?.subjects || []
  const teachers = participants?.teachers || []
  const assignments = participants?.teacher_assignments || []
  const eligibleTeachers = teachers.filter((teacher) => !selectedSection || !form.subject_id || assignments.some((assignment) =>
    String(assignment.teacher_id) === String(teacher.id) && String(assignment.section_id) === selectedSection && String(assignment.subject_id) === form.subject_id))
  const subjectCodes = Object.fromEntries(subjects.map((subject) => [String(subject.id), subject.code]))
  const resetFilters = () => {
    setFilterYear(''); setFilterSection(''); setFilterTeacher(''); setFilterSubject(''); setFilterDay('')
  }
  const filtered = scopedEntries.filter((e) => (!filterYear || String(e.academic_year_id) === filterYear) &&
    (!filterSection || String(e.section_id) === filterSection) &&
    (!filterTeacher || String(e.teacher_id) === filterTeacher) &&
    (!filterSubject || String(e.subject_id) === filterSubject) &&
    (!filterDay || String(e.weekday) === filterDay))
    .sort((a, b) => ISO_DAYS.indexOf(Number(a.weekday)) - ISO_DAYS.indexOf(Number(b.weekday)) || Number(a.period_number) - Number(b.period_number))

  // Reflect actual scheduled lessons; never invent target weekly periods.
  const subjectDistribution = subjects.map((subject) => {
    const lessons = filtered.filter((entry) => String(entry.subject_id) === String(subject.id))
    const weekdays = DAYS.map((name, index) => ({
      name,
      count: lessons.filter((entry) => Number(entry.weekday) === ISO_DAYS[index]).length,
    })).filter((day) => day.count > 0)
    return { id: subject.id, name: subject.name, code: subject.code, count: lessons.length, weekdays }
  }).filter((subject) => subject.count > 0)

  const distinctTeachers = new Set(filtered.filter((entry) => entry.teacher_id != null).map((entry) => String(entry.teacher_id))).size
  const distinctSections = new Set(filtered.map((entry) => String(entry.section_id))).size
  const distinctSubjects = new Set(filtered.map((entry) => String(entry.subject_id))).size
  const hasFilters = Boolean(filterYear || filterSection || filterTeacher || filterSubject || filterDay)

  return <div className="role-page role-institution institution-operations-page institution-timetable-page" dir="rtl">
    <main className="container container-wide role-dashboard institution-dashboard-v2">
      <section className="role-hero"><div className="role-hero-copy">
        <span className="role-eyebrow">الجدول المدرسي</span>
        <h1>تنظيم الحصص الأسبوعية</h1>
        <p>توزيع المواد والمعلمين على الشعب، مع كشف التعارض في اليوم والحصة والغرفة.</p>
      </div></section>
      <section className="institution-panel">
        <h2>{slug === 'jabalia' ? 'المدرسة' : 'اختر المدرسة'}</h2>
        {slug === 'jabalia' ? <JabaliaSchoolChoice schools={schools} loaded={schoolsLoaded} value={schoolId} onChange={changeSchool} disabled={busy} /> : <select aria-label="المدرسة" disabled={busy} value={schoolId} onChange={changeSchool}>
          <option value="">اختر المدرسة</option>
          {schools.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
        </select>}
        {error && <div className="state error" role="alert">{error}</div>}
        {message && <div className="state success" role="status">{message}</div>}
        {loading && <div className="state">جارِ تحميل الجدول…</div>}
      </section>
      {!!schoolId && academic && <>
        {slug === 'jabalia' && <section className="institution-panel" aria-label="الفترة الدراسية للجدول">
          <h2>الفترة الدراسية للجدول</h2>
          <p>اختر السنة والفصل لعرض حصص ذلك الفصل وإدارتها.</p>
          <div className="institution-school-form">
            <label>السنة الدراسية للجدول
              <select value={form.academic_year_id} disabled={busy || loading} onChange={(event) => selectYear(event.target.value)}>
                {!years.length && <option value="">لا توجد سنة دراسية</option>}
                {years.map((year) => <option key={year.id} value={year.id}>{year.name}</option>)}
              </select>
            </label>
            <label>الفصل الدراسي
              <select aria-label="الفصل الدراسي" value={termId} disabled={busy || loading || !selectableTerms.length}
                onChange={(event) => { setTermId(event.target.value); setTermView(null); setOverlapWarning(null); setEditingEntry(null); setMessage(''); setError('') }}>
                <option value="">{hasLegacy ? 'إعدادات المدرسة والحصص غير المرتبطة بفصل' : 'إعدادات المدرسة'}</option>
                {selectableTerms.map((term) => <option key={term.id} value={term.id}>{term.name}</option>)}
              </select>
            </label>
          </div>
          {hasLegacy && Boolean(termId) && <p>لا تُنقل الحصص غير المرتبطة تلقائيًا. عند بدء الفصل الذي يحتوي على حصص، يظهر جدوله بدل الجدول القديم.</p>}
          {!canAdd && <p>يمكن مراجعة الحصص الموجودة دون فصل. اختر فصلًا لإضافة حصص جديدة.</p>}
        </section>}
        {slug === 'jabalia' && savedTimetableSettings && !historicalFallback && years.some((year) => String(year.id) === form.academic_year_id) && <JabaliaTimetableCoveragePanel
          slug={slug} settings={savedTimetableSettings} academic={academic} yearId={form.academic_year_id}
          quotas={subjectQuotas} entries={scopedEntries}
        />}
        {slug === 'jabalia' && termId && !timetableSettings && <section className="institution-panel" aria-label="أوقات دوام الفصل">
          <p role={termConfig?.error ? 'alert' : 'status'}>{termConfig?.error || 'جارِ تحميل أوقات هذا الفصل…'}</p>
        </section>}
        {slug === 'jabalia' && timetableSettings && <section className="institution-panel" aria-label="أوقات الدوام">
          <h2>{termId ? `أوقات دوام الفصل: ${selectedTerm?.name || ''}` : 'إعدادات الدوام الافتراضية للمدرسة'}</h2>
          {termId && <p role="status">{termConfig?.source === 'semester' ? 'أوقات محفوظة لهذا الفصل فقط.' : historicalFallback ? 'القالب الحالي للمرجع فقط. يحتفظ الجدول التاريخي بأوقات حصصه المسجلة.' : 'هذا الفصل يستخدم أوقات المدرسة الافتراضية.'}</p>}
          {termId && !termConfig?.can_edit && <p>هذه الإعدادات للقراءة فقط.</p>}
          <p>{termId ? 'أيام الدوام مشتركة بين الفصول. حفظ هذه الأوقات لا ينشر الجدول أو يغيّر حصة محفوظة.' : 'حدد أيام الدوام والأوقات الافتراضية للفصول التي لم تُخصّص أوقاتها.'}</p>
          <p>عدد الفترات: <strong>{timetableSettings.periods.length}</strong></p>
          <form className="institution-school-form timetable-bell-form" onSubmit={saveTimetableSettings}>
            {!termId && <fieldset><legend>أيام الدوام (الأحد = 7)</legend>
              {DAYS.map((day, index) => {
                const iso = ISO_DAYS[index]
                return <label key={day}>
                  <input type="checkbox" disabled={busy || Boolean(editingEntry)} checked={timetableSettings.weekdays.includes(iso)}
                    onChange={(event) => setTimetableSettings((prev) => ({
                      ...prev, weekdays: event.target.checked
                        ? [...prev.weekdays, iso] : prev.weekdays.filter((value) => value !== iso),
                    }))} /> {day}
                </label>
              })}
            </fieldset>}
            {timetableSettings.periods.map((period, index) => <div className="timetable-bell-slot" key={index}>
              <strong>الفترة {index + 1}</strong>
              <label>البداية <input type="time" required disabled={busy || Boolean(editingEntry) || (termId && !termConfig?.can_edit)} value={period.starts_at}
                onChange={(event) => setTimetableSettings((prev) => ({
                  ...prev, periods: prev.periods.map((p, i) => i === index ? {...p, starts_at: event.target.value} : p),
                }))} /></label>
              <label>النهاية <input type="time" required disabled={busy || Boolean(editingEntry) || (termId && !termConfig?.can_edit)} value={period.ends_at}
                onChange={(event) => setTimetableSettings((prev) => ({
                  ...prev, periods: prev.periods.map((p, i) => i === index ? {...p, ends_at: event.target.value} : p),
                }))} /></label>
            </div>)}
            {(!termId || termConfig?.can_edit) && <div className="institution-actions timetable-bell-actions">
              <button className="btn outline" type="button" disabled={busy || Boolean(editingEntry) || timetableSettings.periods.length >= 10}
              onClick={() => setTimetableSettings((p) => ({...p, periods: [...p.periods, {starts_at:'', ends_at:''}]}))}>إضافة فترة</button>
            <button className="btn outline" type="button" disabled={busy || Boolean(editingEntry) || timetableSettings.periods.length <= 1}
              onClick={() => setTimetableSettings((p) => ({...p, periods: p.periods.slice(0, -1)}))}>حذف آخر حصة</button>
            <button className="btn" type="submit" disabled={busy || Boolean(editingEntry) || !timetableSettings.weekdays.length}>{termId ? 'حفظ أوقات هذا الفصل' : 'حفظ إعدادات المدرسة'}</button>
            </div>}
          </form>
        </section>}
        {slug === 'jabalia' && <section className="institution-panel">
          <h2>عدد الحصص الأسبوعية للمواد</h2>
          <p>تحدد الإدارة العدد لكل مادة وشعبة. الأوقات غير المحددة لا توزع تلقائيًا.</p>
          <form className="institution-school-form" onSubmit={saveSubjectQuota}>
            {slug === 'jabalia' ? <JabaliaSectionChoice rows={quotaSections} value={quotaForm.section_id} onChange={(event) => setQuotaForm((old) => ({ ...old, section_id: event.target.value }))} required showYear /> : <label>الشعبة
              <select required value={quotaForm.section_id} onChange={(e) => setQuotaForm((old) => ({...old, section_id:e.target.value}))}>
                <option value="">اختر الشعبة</option>
                {(academic?.sections || []).map((item) => <option key={item.id} value={item.id}>{item.grade_name} — {item.name}</option>)}
              </select>
            </label>}
            <label>المادة
              <select required value={quotaForm.subject_id} onChange={(e) => setQuotaForm((old) => ({...old, subject_id:e.target.value}))}>
                <option value="">اختر المادة</option>
                {subjects.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
              </select>
            </label>
            <label>الحصص أسبوعيًا<input required min="0" max="35" type="number" value={quotaForm.weekly_periods} onChange={(e) => setQuotaForm((old) => ({...old, weekly_periods:e.target.value}))} /></label>
            <button className="btn" disabled={busy || !quotaSection}>حفظ عدد الحصص</button>
          </form>
          <div className="institution-actions">{subjectQuotas.map((item) => {
            const section = (academic?.sections || []).find((x) => String(x.id) === String(item.section_id))
            const subject = subjects.find((x) => String(x.id) === String(item.subject_id))
            return <p key={item.id}>{section?.grade_name} — {section?.name} / {subject?.name}: {item.weekly_periods} حصص</p>
          })}</div>
        </section>}
        <section className="institution-panel">
          <h2>إضافة حصة للجدول</h2>
          {willReplaceLegacy && <p className="timetable-cutover-notice" role="status"><strong>تنبيه:</strong> {CUTOVER_NOTICE}</p>}
          {!years.length || !sections.length || !subjects.length
            ? <p>أضف السنة الدراسية والشعب والمواد من <Link to={slug === 'jabalia' ? '/institution/settings' : '/institution/schools'}>{slug === 'jabalia' ? 'إعدادات المدرسة' : 'إدارة المدارس'}</Link> أولًا.</p> : null}
          <form className="institution-school-form" onSubmit={add}>
            {slug !== 'jabalia' && <label>السنة الدراسية
              <select required value={form.academic_year_id} onChange={(e) => setForm({ ...form, academic_year_id: e.target.value, section_id: '', teacher_id: '' })}>
                <option value="">اختر السنة</option>
                {years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
              </select>
            </label>}
            {slug === 'jabalia' ? <JabaliaSectionChoice rows={sections} value={form.section_id} onChange={(event) => setForm({ ...form, section_id: event.target.value, teacher_id: '' })} required /> : <label>الشعبة
              <select aria-label="الشعبة" required value={form.section_id} onChange={(e) => setForm({ ...form, section_id: e.target.value, teacher_id: '' })}>
                <option value="">اختر الشعبة</option>
                {sections.map((s) => <option key={s.id} value={s.id}>{s.grade_name} — {s.name}</option>)}
              </select>
            </label>}
            <label>المادة
              <select aria-label="المادة" required value={form.subject_id} onChange={(e) => setForm({ ...form, subject_id: e.target.value, teacher_id: '' })}>
                <option value="">اختر المادة</option>
                {subjects.map((s) => <option key={s.id} value={s.id}>{s.name}{s.code ? ` — ${s.code}` : ''}</option>)}
              </select>
            </label>
            <label>المعلم (اختياري)
              <select value={form.teacher_id} onChange={(e) => setForm({ ...form, teacher_id: e.target.value })}>
                <option value="">دون معلم حاليًا</option>
                {eligibleTeachers.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
              </select>
              {selectedSection && form.subject_id && !eligibleTeachers.length && <small>لا يوجد معلم مرتبط بهذه المادة والشعبة. أضف التكليف من إدارة المعلمين أولًا.</small>}
            </label>
            <label>اليوم
              <select value={form.weekday} onChange={(e) => setForm({ ...form, weekday: e.target.value })}>
                {DAYS.map((day, i) => (!savedTimetableSettings || savedTimetableSettings.weekdays.includes(ISO_DAYS[i])) && <option key={day} value={ISO_DAYS[i]}>{day}</option>)}
              </select>
            </label>
            <label>رقم الحصة<input type="number" required min="1" max={savedTimetableSettings?.periods?.length || 20} value={form.period_number} onChange={(e) => setForm({ ...form, period_number: e.target.value })} /></label>
            <label>الغرفة (اختياري)<input maxLength="80" value={form.room} onChange={(e) => setForm({ ...form, room: e.target.value })} /></label>
            <button className="btn" disabled={busy || loading || Boolean(editingEntry) || !canAdd || (slug === 'jabalia' && !savedTimetableSettings) || !years.length || !selectedSection || !subjects.length}>إضافة الحصة</button>
          </form>
          {overlapWarning && <TimetableOverlapDialog
            overlap={overlapWarning.detail.overlap}
            dayName={DAYS[ISO_DAYS.indexOf(overlapWarning.detail.overlap.weekday)]}
            busy={busy}
            onCancel={() => setOverlapWarning(null)}
            onConfirm={() => saveLesson(overlapWarning.payload, overlapWarning.detail.confirmation)}
          />}
        </section>
        <section className="institution-panel">
          <h2>الحصص المدرسية المحفوظة</h2>
          <p>تُقرأ الحصص من قاعدة البيانات. اختر اليوم أو الشعبة لمراجعة النتيجة بعد الإضافة.</p>
          <button type="button" className="btn outline" disabled={loading || busy || Boolean(editingEntry)} onClick={refreshManually}>تحديث الجدول من الخادم</button>
          <div className="academic-setup-summary" aria-label="ملخص الجدول حسب الفلاتر">
            <span>الحصص: <b>{filtered.length}</b></span>
            <span>المعلمون: <b>{distinctTeachers}</b></span>
            <span>الشعب: <b>{distinctSections}</b></span>
            <span>المواد: <b>{distinctSubjects}</b></span>
          </div>
          {hasFilters && <button className="btn outline" type="button" disabled={Boolean(editingEntry)} onClick={resetFilters}>مسح فلاتر الجدول</button>}
          {slug !== 'jabalia' && <label>تصفية حسب السنة الدراسية
            <select value={filterYear} onChange={(e) => { setFilterYear(e.target.value); setFilterSection('') }}>
              <option value="">جميع السنوات الدراسية</option>
              {years.map((year) => <option key={year.id} value={year.id}>{year.name}</option>)}
            </select>
          </label>}
          {slug === 'jabalia' ? <JabaliaSectionChoice rows={sections} value={filterSection} onChange={(event) => setFilterSection(event.target.value)} disabled={Boolean(editingEntry)} filter /> : <label>تصفية حسب الشعبة
            <select value={filterSection} onChange={(e) => setFilterSection(e.target.value)}>
              <option value="">جميع الشعب</option>
              {(academic.sections || []).filter((s) => slug === 'jabalia' ? String(s.academic_year_id) === form.academic_year_id : !filterYear || String(s.academic_year_id) === filterYear).map((s) => <option key={s.id} value={s.id}>{s.grade_name} — {s.name}</option>)}
            </select>
          </label>}
          <label>تصفية حسب المعلم
            <select disabled={Boolean(editingEntry)} value={filterTeacher} onChange={(e) => setFilterTeacher(e.target.value)}>
              <option value="">جميع المعلمين</option>
              {teachers.map((teacher) => <option key={teacher.id} value={teacher.id}>{teacher.name}</option>)}
            </select>
          </label>
          <label>تصفية حسب المادة
            <select disabled={Boolean(editingEntry)} value={filterSubject} onChange={(e) => setFilterSubject(e.target.value)}>
              <option value="">جميع المواد</option>
              {subjects.map((subject) => <option key={subject.id} value={subject.id}>{subject.name}{subject.code ? ` — ${subject.code}` : ''}</option>)}
            </select>
          </label>
          <label>تصفية حسب اليوم
            <select disabled={Boolean(editingEntry)} value={filterDay} onChange={(e) => setFilterDay(e.target.value)}>
              <option value="">جميع الأيام</option>
              {DAYS.map((day, i) => <option key={day} value={ISO_DAYS[i]}>{day}</option>)}
            </select>
          </label>
          {slug === 'jabalia' && <section className="institution-panel" aria-label="الجدول الأسبوعي للشعبة">
            <h3>جدول الشعبة الأسبوعي</h3>
            <p>عرض للجدول المحفوظ حسب اليوم ورقم الحصة. {!gridSectionId && 'اختر صفًا أو شعبة في الفلتر بالأعلى. '}الفراغ لا يعني أن الحصة محجوزة أو مطلوبة.</p>
            <InstitutionWeeklyGrid
              entries={filtered}
              sectionId={gridSectionId}
              days={DAYS.map((name, index) => ({ name, value: ISO_DAYS[index] }))
                .filter(day => savedTimetableSettings?.weekdays.includes(day.value) || filtered.some(entry => Number(entry.weekday) === day.value))}
              periodCount={filtered.reduce((max, entry) => Math.max(max, Number(entry.period_number) || 0), savedTimetableSettings?.periods?.length || 0)}
              periods={historicalFallback ? [] : savedTimetableSettings?.periods || []}
            />
          </section>}
          <section className="institution-panel" aria-label="توزيع المواد على أيام الأسبوع">
            <h3>توزيع المواد على أيام الأسبوع</h3>
            <p>ملخص للحصص المسجلة فعليًا حسب الفلاتر المختارة. الأعداد تمثل الحصص المسجلة وليست الحصص الأسبوعية المطلوبة.</p>
            {!subjectDistribution.length ? <p>لا توجد حصص لعرض توزيع المواد.</p> : (
              <div className="institution-actions">
                {subjectDistribution.map((subject) => <div key={subject.id} className="institution-panel">
                  <b>{subject.name}{subject.code ? ` — ${subject.code}` : ''}</b>
                  <p>مجموع الحصص المعروضة: {subject.count}</p>
                  <ul>
                    {subject.weekdays.map((day) => <li key={day.name}>{day.name}: {day.count} حصة</li>)}
                  </ul>
                </div>)}
              </div>
            )}
          </section>
          {!filtered.length ? <p>لا توجد حصص مطابقة.</p> : <div className="institution-actions institution-timetable-cards">
            {DAYS.map((day, index) => {
              const dayEntries = filtered.filter((entry) => Number(entry.weekday) === ISO_DAYS[index])
              if (!dayEntries.length) return null
              return <section key={day} className="institution-panel" aria-label={`حصص ${day}`}>
                <h3>{day} — {dayEntries.length} حصة</h3>
                <div className="institution-actions institution-timetable-cards">
                  {dayEntries.map((entry) => <div key={entry.id} className="institution-panel">
                    <b>الحصة {entry.period_number}</b>
                    <p>{entry.grade_name} / {entry.section_name} — {entry.subject_name}{subjectCodes[String(entry.subject_id)] ? ` (${subjectCodes[String(entry.subject_id)]})` : ''}</p>
                    {entry.intentional_teacher_overlap && <span className="institution-overlap-badge">تداخل مؤكد</span>}
                    <p>المعلم: {entry.teacher_name || 'لم يحدد'}{entry.room ? ` — الغرفة: ${entry.room}` : ''}</p>
                    {editingEntry?.id === entry.id ? <TimetableLessonEdit
                      key={entry.id} entry={editingEntry} subjects={subjects} teachers={teachers} assignments={assignments}
                      days={DAYS} weekdays={ISO_DAYS} settings={savedTimetableSettings} busy={busy} error={editError}
                      onCancel={() => { setEditingEntry(null); setEditError('') }} onSave={saveEdit}
                    /> : <div className="institution-actions">
                      {entry.edit_version && savedTimetableSettings && <button className="btn outline" type="button" disabled={busy || Boolean(editingEntry)}
                        onClick={() => { setEditingEntry(entry); setEditError(''); setError(''); setMessage('') }}>تعديل الحصة</button>}
                      <button className="btn outline" type="button" disabled={busy || Boolean(editingEntry)} onClick={() => remove(entry)}>حذف الحصة</button>
                    </div>}
                  </div>)}
                </div>
              </section>
            })}
          </div>}
        </section>
      </>}
    </main>
  </div>
}
