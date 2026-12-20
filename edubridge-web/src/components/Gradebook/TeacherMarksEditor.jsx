import { useState } from 'react'
import { request } from '../../api/core'
import { assessmentValue, assessments, reviewLabel } from './gradebookForm'

function applyMarks(rows) {
  return rows.map(row => ({ ...row, draft: Object.fromEntries(assessments.map(([id]) => [id, row.marks[id] === null ? '' : String(row.marks[id])])) }))
}

export default function TeacherMarksEditor({ initial, endpoint, onDirty }) {
  const [rows, setRows] = useState(() => applyMarks(initial.students))
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const anyChange = rows.some(row => row.can_edit && assessments.some(([id]) => row.draft[id] !== (row.marks[id] === null ? '' : String(row.marks[id]))))

  function change(child, id, value) {
    setError('')
    const next = rows.map(row => row.child_id === child ? { ...row, draft: { ...row.draft, [id]: value } } : row)
    setRows(next); setNotice('')
    onDirty(next.some(row => row.can_edit && assessments.some(([key]) => row.draft[key] !== (row.marks[key] === null ? '' : String(row.marks[key])))))
  }

  async function save(event) {
    event.preventDefault()
    if (busy || !anyChange) return
    setError(''); setNotice('')
    const changes = []
    for (const row of rows) {
      if (!row.can_edit) continue
      const marks = {}
      for (const [id, label, maximum] of assessments) {
        if (row.draft[id] === (row.marks[id] === null ? '' : String(row.marks[id]))) continue
        try {
          const value = assessmentValue(row.draft[id], maximum)
          if (value === null && row.marks[id] !== null) throw new Error('cannot clear a recorded mark')
          if (value !== null && Number(value) !== row.marks[id]) marks[id] = value
        } catch {
          setError(`تحقّق من علامة ${label} للطالب ${reviewLabel(rows, row)}. أدخل عددًا صحيحًا حتى ${maximum}، ولا يجوز حذف علامة مسجلة.`)
          return
        }
      }
      if (Object.keys(marks).length) changes.push({ child_id: row.child_id, version: row.version, marks })
    }
    if (!changes.length) {
      setRows(applyMarks(rows))
      onDirty(false)
      return
    }
    setBusy(true)
    try {
      const result = await request(endpoint, { method: 'PUT', body: JSON.stringify({ rows: changes }) })
      const updated = new Map(result.saved.map(row => [row.child_id, row]))
      setRows(applyMarks(rows.map(row => updated.has(row.child_id) ? { ...row, ...updated.get(row.child_id) } : row)))
      setNotice('تم حفظ العلامات.')
      onDirty(false)
    } catch (e) {
      setError(e.status === 409 ? 'تغيّرت البيانات أو أصبح الفصل للعرض فقط. أعد تحميل القائمة قبل الحفظ.' : 'تعذّر حفظ العلامات. تحقّق من القيم وحاول مرة أخرى.')
    } finally { setBusy(false) }
  }

  if (!rows.length) return <p className="state">لا يوجد طلاب مسجّلون حاليًا لهذا الصف.</p>
  return <form onSubmit={save} className="jabalia-marks-editor">
    <p>اترك الخانة فارغة إذا لم تُدخل العلامة بعد. لا تُحسب الخانة الفارغة صفرًا، ويظهر المجموع بعد إدخال العلامات الأربع.</p>
    {!initial.course.can_edit && <p className="state">العلامات للعرض فقط في هذا الفصل.</p>}
    {error && <p className="state error" role="alert">{error}</p>}
    {notice && <p className="state success" role="status">{notice}</p>}
    <div className="jabalia-marks-grid">
      {rows.map(row => <fieldset className="jabalia-mark-card" key={row.child_id} disabled={busy || !row.can_edit}>
        <legend>{reviewLabel(rows, row)}</legend>
        <div className="jabalia-mark-fields">
          {assessments.map(([id, label, maximum]) => <label key={id}>
            <span>{label} <bdi>/{maximum}</bdi></span>
            <input aria-label={`${label}: ${reviewLabel(rows, row)}`} dir="ltr" inputMode="numeric"
              placeholder="—" maxLength={6} value={row.draft[id]} onChange={event => change(row.child_id, id, event.target.value)} />
          </label>)}
        </div>
        <p>المجموع: {row.total === null ? 'غير مكتمل' : <bdi>{row.total}/100</bdi>}</p>
      </fieldset>)}
    </div>
    {initial.course.can_edit && <button type="submit" className="btn" disabled={!anyChange || busy}>{busy ? 'جارِ الحفظ…' : 'حفظ العلامات'}</button>}
  </form>
}
