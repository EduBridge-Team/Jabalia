import { useEffect, useState } from 'react'
import { request } from '../../api/core'
import { sectionChoiceLabel } from './jabaliaChoices'

export default function JabaliaHomeroomAppointments({ schoolId }) {
  const [data, setData] = useState(null)
  const [section, setSection] = useState('')
  const [teacher, setTeacher] = useState('')
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [revision, setRevision] = useState(0)
  const path = `/institutions/jabalia/schools/${schoolId}/homeroom-appointments`
  useEffect(() => {
    let active = true
    setLoading(true); setError(''); setData(null)
    request(path).then(result => {
      if (active) { setData(result); setSection(result.sections.length === 1 ? String(result.sections[0].id) : ''); setTeacher('') }
    }).catch(err => { if (active && err.status !== 404) setError('تعذّر تحميل تعيينات مربي الصف.') })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [path, revision])

  const selected = data?.sections.find(item => String(item.id) === section)
  const candidate = data?.teachers.find(item => String(item.id) === teacher)
  async function assign(event) {
    event.preventDefault()
    if (!selected || !candidate || saving || loading || Number(selected.homeroom_teacher_id) === candidate.id) return
    setSaving(true); setMessage(''); setError('')
    try {
      const result = await request(`${path}/${selected.id}`, { method: 'PUT', body: JSON.stringify({
        teacher_id: candidate.id, expected_teacher_id: selected.homeroom_teacher_id ?? null,
      }) })
      setData(previous => ({ ...previous, sections: previous.sections.map(item => item.id === result.section_id
        ? { ...item, homeroom_teacher_id: result.teacher.id, homeroom_teacher_name: result.teacher.name } : item) }))
      setTeacher(''); setMessage('تم حفظ تعيين مربي الصف.')
    } catch (err) {
      setError(err.message || 'تعذّر حفظ التعيين.')
    } finally { setSaving(false) }
  }

  if (!data && !error) return null
  return <section className="institution-panel" aria-labelledby="jabalia-homeroom-settings">
    <h2 id="jabalia-homeroom-settings">تعيين مربي الصف</h2>
    <p>يمكن تعيين أي معلم فعّال من المؤسسة، حتى لو لم يكن يدرّس الصف.</p>
    {message && <p role="status">{message}</p>}
    {error && <div><p role="alert">{error}</p><button className="btn outline" type="button" disabled={loading || saving}
      onClick={() => { setMessage(''); setRevision(value => value + 1) }}>تحديث التعيينات</button></div>}
    {data && (!data.sections.length || !data.teachers.length) && <p>تحتاج إلى صف في السنة الحالية ومعلم فعّال.</p>}
    {Boolean(data?.sections.length && data.teachers.length) && <form className="institution-school-form jabalia-attendance-controls" onSubmit={assign}>
      {data.sections.length === 1 && selected
        ? <p>الصف: <strong>{sectionChoiceLabel(selected, data.sections)}</strong></p>
        : <label>الصف<select aria-label="الصف" value={section} disabled={saving} required onChange={event => { setSection(event.target.value); setTeacher(''); setMessage(''); setError('') }}>
          <option value="">اختر الصف</option>
          {data.sections.map(item => <option key={item.id} value={item.id}>{sectionChoiceLabel(item, data.sections)}</option>)}
        </select></label>}
      {selected && <><p>المربي الحالي: <strong>{selected.homeroom_teacher_name || 'غير معيّن'}</strong></p>
        <label>المعلم<select aria-label="المعلم" value={teacher} disabled={saving} required onChange={event => setTeacher(event.target.value)}>
          <option value="">اختر المعلم</option>
          {data.teachers.map(item => <option key={item.id} value={item.id}>
            {item.name}{data.teachers.some(other => other.id !== item.id && other.name === item.name) ? ` (#${item.id})` : ''}
          </option>)}
        </select></label>
        <button type="submit" className="btn" disabled={saving || !candidate || Number(selected.homeroom_teacher_id) === candidate.id}>حفظ التعيين</button>
      </>}
    </form>}
  </section>
}
