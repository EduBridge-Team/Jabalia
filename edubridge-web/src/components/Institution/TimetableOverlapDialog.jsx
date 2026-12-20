import { useEffect, useRef } from 'react'

export default function TimetableOverlapDialog({ overlap, dayName, busy, onCancel, onConfirm }) {
  const dialog = useRef(null)
  useEffect(() => {
    const element = dialog.current
    element.showModal()
    return () => element.close()
  }, [])

  const lessonName = ({ grade_name, section_name, subject_name }) => `${grade_name} / ${section_name}: ${subject_name}`

  return <dialog ref={dialog} className="institution-overlap-dialog" dir="rtl"
    aria-labelledby="timetable-overlap-title" aria-describedby="timetable-overlap-description"
    onCancel={(event) => { event.preventDefault(); if (!busy) onCancel() }}>
    <h2 id="timetable-overlap-title">تأكيد تداخل حصتين</h2>
    <p id="timetable-overlap-description">
      المعلم {overlap.teacher_name} مكلّف بحصتين في الموعد نفسه. أكّد فقط إذا كان هذا التداخل مقصودًا.
    </p>
    <p>{dayName}، الحصة {overlap.period_number}، من <bdi>{overlap.starts_at}</bdi> إلى <bdi>{overlap.ends_at}</bdi></p>
    <dl>
      <dt>الحصة الحالية</dt><dd>{lessonName(overlap.existing)}</dd>
      <dt>الحصة الجديدة</dt><dd>{lessonName(overlap.requested)}</dd>
    </dl>
    <div className="institution-overlap-dialog-actions">
      <button type="button" className="btn outline" disabled={busy} autoFocus onClick={onCancel}>إلغاء</button>
      <button type="button" className="btn" disabled={busy} onClick={onConfirm}>
        {busy ? 'جارٍ الحفظ…' : 'تأكيد التداخل وحفظ الحصة'}
      </button>
    </div>
  </dialog>
}
