import { useEffect, useRef, useState } from 'react'

export default function TimetableLessonEdit({ entry, subjects, teachers, assignments, days, weekdays, settings, busy, error, onCancel, onSave }) {
  const [values, setValues] = useState({
    subject_id: String(entry.subject_id), teacher_id: entry.teacher_id == null ? '' : String(entry.teacher_id),
    weekday: String(entry.weekday), period_number: String(entry.period_number), room: entry.room || '',
  })
  const firstField = useRef(null)
  useEffect(() => { firstField.current?.focus({ preventScroll: true }) }, [])
  const editTeachers = teachers.filter((teacher) => assignments.some((row) => (
    String(row.teacher_id) === String(teacher.id) && String(row.section_id) === String(entry.section_id)
    && String(row.subject_id) === values.subject_id
  )))
  const slot = settings.periods[Number(values.period_number) - 1]
  const validSlot = slot && settings.weekdays.includes(Number(values.weekday))
  const validTeacher = !values.teacher_id || editTeachers.some((row) => String(row.id) === values.teacher_id)
  const set = (field, value) => setValues((old) => ({ ...old, [field]: value, ...(field === 'subject_id' ? { teacher_id: '' } : {}) }))
  const update = (event) => {
    event.preventDefault()
    if (busy || !validSlot || !validTeacher) return
    onSave({
      subject_id: Number(values.subject_id), teacher_id: values.teacher_id ? Number(values.teacher_id) : null,
      weekday: Number(values.weekday), period_number: Number(values.period_number), room: values.room.trim() || null,
    })
  }
  return <form onSubmit={update} aria-label="تعديل الحصة المحفوظة" className="institution-school-form timetable-lesson-edit">
    <h4>تعديل الحصة المحفوظة</h4>
    <p>يُطبّق التعديل على تكرار الحصة الأسبوعي في هذا الفصل دون تغيير الشعبة.</p>
    {error && <div className="state error" role="alert">{error}</div>}
    <label>المادة
      <select ref={firstField} required disabled={busy} value={values.subject_id} onChange={(e) => set('subject_id', e.target.value)}>
        {subjects.map(({ id, name }) => <option key={id} value={id}>{name}</option>)}
      </select>
    </label>
    <label>المعلم (اختياري)
      <select disabled={busy} value={values.teacher_id} onChange={(e) => set('teacher_id', e.target.value)}>
        <option value="">دون معلم حاليًا</option>
        {!validTeacher && <option value={values.teacher_id} disabled>{entry.teacher_name || 'المعلم الحالي'} (التكليف غير متاح)</option>}
        {editTeachers.map(({ id, name }) => <option key={id} value={id}>{name}</option>)}
      </select>
    </label>
    <label>اليوم
      <select required disabled={busy} value={values.weekday} onChange={(e) => set('weekday', e.target.value)}>
        {!settings.weekdays.includes(Number(values.weekday)) && <option value={values.weekday} disabled>يوم غير متاح</option>}
        {days.map((day, i) => settings.weekdays.includes(weekdays[i]) && <option key={day} value={weekdays[i]}>{day}</option>)}
      </select>
    </label>
    <label>رقم الحصة
      <select required disabled={busy} value={values.period_number} onChange={(e) => set('period_number', e.target.value)}>
        {!slot && <option value={values.period_number} disabled>حصة غير متاحة</option>}
        {settings.periods.map((period, index) => <option key={period.starts_at} value={index + 1}>{index + 1}</option>)}
      </select>
    </label>
    {slot && <p>الوقت: <bdi dir="ltr">{slot.starts_at} - {slot.ends_at}</bdi></p>}
    <label>الغرفة (اختياري)<input maxLength="80" disabled={busy} value={values.room} onChange={(e) => set('room', e.target.value)} /></label>
    <div className="institution-actions">
      <button type="submit" className="btn" disabled={busy || !validSlot || !validTeacher}>حفظ التعديل</button>
      <button type="button" className="btn outline" disabled={busy} onClick={onCancel}>إلغاء التعديل</button>
    </div>
  </form>
}
