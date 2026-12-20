import { changedConfirmedMarks } from '../Institution/attendanceCorrections'
import { useCallback, useEffect, useState } from 'react'
import { request } from '../../api/core'
import { useInstitution } from '../../institutionContext'

const STATUS = {
  present: 'حاضر',
  absent: 'غائب',
  late: 'متأخر',
  excused: 'بعذر',
}

export default function JabaliaHomeroomAttendancePanel() {
  const { slug } = useInstitution()
  const [sections, setSections] = useState([])
  const [today, setToday] = useState('')
  const [earliestDate, setEarliestDate] = useState('')
  const [date, setDate] = useState('')
  const [canCorrect, setCanCorrect] = useState(false)
  const [sectionId, setSectionId] = useState('')
  const [session, setSession] = useState(null)
  const [canStart, setCanStart] = useState(false)
  const [canMark, setCanMark] = useState(false)
  const [unavailableReason, setUnavailableReason] = useState('')
  const [rows, setRows] = useState([])
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  useEffect(() => {
    if (slug !== 'jabalia') return
    let active = true
    setError('')
    request('/institutions/jabalia/homeroom/sections')
      .then((data) => {
        if (!active) return
        const available = data.sections || []
        setSections(available)
        setToday(data.today || '')
        setEarliestDate(data.earliest_date || '')
        setDate(data.today || '')
        setSectionId((previous) => available.some((section) => String(section.section_id) === previous)
          ? previous : String(available[0]?.section_id || ''))
      })
      .catch((err) => { if (active) setError(err.message) })
    return () => { active = false }
  }, [slug])

  const setRoll = useCallback((data) => {
    setSession(data.session)
    setRows((data.records || []).map(row => ({ ...row, previous_status: row.status })))
    setCanStart(Boolean(data.can_start))
    setCanMark(Boolean(data.can_mark))
    setCanCorrect(Boolean(data.can_correct))
    setUnavailableReason(data.unavailable_reason || '')
  }, [])

  const load = useCallback(async (selectedSection, selectedDate) => {
    const query = new URLSearchParams({ date: selectedDate })
    setRoll(await request(`/institutions/jabalia/homeroom/sections/${encodeURIComponent(selectedSection)}/attendance?${query}`))
  }, [setRoll])

  useEffect(() => {
    if (slug !== 'jabalia' || !sectionId || !date) return
    let active = true
    setLoading(true)
    setSession(null)
    setRows([])
    setCanStart(false)
    setCanMark(false)
    setCanCorrect(false)
    setUnavailableReason('')
    setNotice('')
    setError('')
    const query = new URLSearchParams({ date })
    request(`/institutions/jabalia/homeroom/sections/${encodeURIComponent(sectionId)}/attendance?${query}`)
      .then(data => { if (active) setRoll(data) })
      .catch((err) => { if (active) setError(err.message) })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [slug, sectionId, date, setRoll])

  async function start() {
    if (!sectionId || !today || date !== today || saving || loading || !canStart) return
    setSaving(true); setError(''); setNotice('')
    try {
      await request(`/institutions/jabalia/homeroom/sections/${encodeURIComponent(sectionId)}/attendance`, {
        method: 'POST', body: JSON.stringify({ date: today }),
      })
      await load(sectionId, date)
      setNotice('تم فتح سجل الحضور اليومي. راجع حالات الطلاب واحفظها لتأكيد الحضور.')
    } catch (err) {
      setError(err.message)
    } finally {
      setSaving(false)
    }
  }

  async function save() {
    const corrections = canCorrect ? changedConfirmedMarks(rows) : []
    if (!session?.id || !rows.length || saving || loading || (canCorrect ? !corrections.length : !canMark || session.status !== 'open')) return
    setSaving(true); setError(''); setNotice('')
    try {
      await request(
        `/institutions/jabalia/homeroom/sections/${encodeURIComponent(sectionId)}/attendance/${encodeURIComponent(session.id)}/${canCorrect ? 'corrections' : 'records'}`,
        {
          method: 'PUT',
          body: JSON.stringify({
            records: canCorrect ? corrections : rows.map((item) => ({ child_id: item.child_id, status: item.status })),
          }),
        }
      )
      if (canCorrect) {
        setRows(previous => previous.map(row => ({ ...row, previous_status: row.status })))
        setNotice('تم حفظ التصحيح دون إعادة فتح السجل.')
      } else {
        await load(sectionId, date)
        setNotice('حُفظ الحضور اليومي، وسُجل الحساب الذي أكّد الحالات.')
      }
    } catch (err) {
      setError(err.message)
    } finally {
      setSaving(false)
    }
  }

  async function reload() {
    if (loading || saving || !sectionId || !date) return
    setLoading(true); setError(''); setNotice('')
    try { await load(sectionId, date) }
    catch (err) { setError(err.message) }
    finally { setLoading(false) }
  }

  if (slug !== 'jabalia') return null
  return <section className="institution-panel" dir="rtl" aria-label="تسجيل حضور طلاب مربي الفصل">
    <h2>حضور طلاب فصلي</h2>
    <p>هذه الخدمة متاحة لمربي الفصل المعيّن للشعبة في السنة الحالية فقط. يمكن تصحيح الحالات المؤكدة في السجلات الحديثة. لا يعني «حاضر» الافتراضي تأكيد حضور الطالب قبل الضغط على حفظ الحضور.</p>
    {error && <div><p role="alert" className="state error">{error}</p>
      {session && <button className="btn outline" type="button" disabled={saving || loading} onClick={reload}>إعادة تحميل السجل</button>}
    </div>}
    {notice && <p role="status" className="state success">{notice}</p>}
    {sections.length === 0 ? <p>لا توجد شعبة حالية معيّنة لك كمربي فصل في جباليا.</p> : <>
      {sections.length === 1 ? <p>الصف: <strong>{sections[0].grade_name}</strong></p> : <label>الشعبة
        <select value={sectionId} disabled={saving || loading} onChange={(e) => setSectionId(e.target.value)}>
          {sections.map((section) => <option key={section.section_id} value={section.section_id}>
            {section.school_name} — {section.grade_name} / {section.section_name}
          </option>)}
        </select>
      </label>}
      <label>تاريخ الحضور<input type="date" min={earliestDate || undefined} max={today || undefined} value={date}
        required disabled={loading || saving || !today} onChange={event => { if (event.target.value) setDate(event.target.value) }} /></label>
      {unavailableReason && !canCorrect && <p role="status" className="state">{unavailableReason}</p>}
      {loading && <p role="status">جارِ تحميل الحضور…</p>}
      {!loading && !session && date && !canStart && !unavailableReason && <p>لا يوجد سجل لهذا اليوم.</p>}
      {!loading && !session && canStart && <button type="button" className="btn"
        disabled={saving || !today} onClick={start}>
        {saving ? 'جارِ الفتح…' : 'فتح سجل حضور اليوم'}
      </button>}
      {session && <>
        <p>حالة السجل: {session.status === 'closed' ? 'مغلق' : 'مفتوح'}</p>
        {rows.length ? <div className="institution-school-form">
          {rows.map((item) => <label key={item.child_id}>
            {item.child_name} — {item.confirmed ? 'تم تأكيد الحالة' : 'لم تُؤكد الحالة بعد'}
            <select aria-label={`حالة ${item.child_name}`} value={item.status}
              disabled={saving || loading || (canCorrect ? !item.confirmed : !canMark || session.status !== 'open')}
              onChange={(event) => setRows((previous) => previous.map((row) =>
                row.child_id === item.child_id ? { ...row, status: event.target.value } : row))}>
              {Object.entries(STATUS).map(([value, label]) =>
                <option key={value} value={value}>{label}</option>)}
            </select>
          </label>)}
        </div> : <p>لا يوجد طلاب مسجلون حاليًا في هذه الشعبة.</p>}
        {canCorrect && <p>صحّح الحالات المؤكدة فقط. لا يتغير إغلاق السجل أو ملاحظاته.</p>}
        {(canCorrect || canMark && session.status === 'open') && rows.length > 0 && <button type="button"
          className="btn" disabled={saving || loading || canCorrect && !changedConfirmedMarks(rows).length} onClick={save}>
          {saving ? 'جارِ الحفظ…' : canCorrect ? 'حفظ التصحيح' : 'حفظ الحضور اليومي'}
        </button>}
      </>}
    </>}
  </section>
}
