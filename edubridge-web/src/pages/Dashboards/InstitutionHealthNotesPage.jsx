import { useCallback, useEffect, useState } from 'react'
import { useInstitution } from '../../institutionContext'
import {
  createHealthNote, deleteHealthNote, downloadHealthNoteAttachment, loadHealthNotes,
  removeHealthNoteAttachment, updateHealthNote, uploadHealthNoteAttachment,
} from '../../api/jabaliaHealthNotes'
import {
  HEALTH_NOTE_ACCEPT, healthAttachmentError, healthAttachmentLabel, healthNoteErrorMessage, healthNoteStudentLabel,
} from '../../components/Institution/jabaliaHealthNotes'
import '../../styles/jabalia-health-notes.css'

function useHealthNotes(studentId) {
  const [revision, setRevision] = useState(0)
  const key = `${studentId}:${revision}`
  // State changes only when a response arrives; "loading" is derived from the
  // request key. The last response stays visible while the same student reloads,
  // but one student's notes are never shown under another student's name.
  const [state, setState] = useState({ key: null, data: null, loadedFor: null, error: null })
  useEffect(() => {
    let current = true
    loadHealthNotes(studentId)
      .then(data => { if (current) setState({ key, data, loadedFor: studentId, error: null }) })
      .catch(error => { if (current) setState({ key, data: null, loadedFor: null, error }) })
    return () => { current = false }
  }, [studentId, key])
  const reload = useCallback(() => setRevision(value => value + 1), [])
  return { ...state, loading: state.key !== key, reload }
}

function formatDate(value) {
  if (!value) return ''
  const date = new Date(String(value).replace(' ', 'T'))
  return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString('ar', { dateStyle: 'medium', timeStyle: 'short' })
}

function NoteForm({ initial = '', maxLength, busy, submitLabel, onSubmit, onCancel }) {
  const [body, setBody] = useState(initial)
  return <form className="health-note-form" onSubmit={event => { event.preventDefault(); onSubmit(body) }}>
    <label>نص الملاحظة
      <textarea rows={4} value={body} maxLength={maxLength} required onChange={event => setBody(event.target.value)} />
    </label>
    <p className="health-note-hint">{body.length} / {maxLength}</p>
    <div className="health-note-actions">
      <button type="submit" className="btn" disabled={busy || body.trim().length < 2}>{submitLabel}</button>
      {onCancel && <button type="button" className="btn outline" disabled={busy} onClick={onCancel}>إلغاء</button>}
    </div>
  </form>
}

function Note({ note, limits, onChanged, setMessage }) {
  const [mode, setMode] = useState('view')
  const [busy, setBusy] = useState(false)
  const attachmentsFull = note.attachments.length >= limits.max_attachments_per_note

  async function run(action, success) {
    setBusy(true)
    setMessage(null)
    try {
      await action()
      setMode('view')
      if (success) setMessage({ type: 'status', text: success })
      onChanged()
    } catch (error) {
      setMessage({ type: 'alert', text: healthNoteErrorMessage(error) })
    } finally {
      setBusy(false)
    }
  }

  async function upload(event) {
    const file = event.target.files?.[0]
    event.target.value = ''
    const problem = healthAttachmentError(file, limits)
    if (problem) { setMessage({ type: 'alert', text: problem }); return }
    await run(() => uploadHealthNoteAttachment(note.id, file), 'تم إرفاق الملف.')
  }

  async function download(attachment) {
    setMessage(null)
    try {
      await downloadHealthNoteAttachment(note.id, attachment.id)
    } catch (error) {
      setMessage({ type: 'alert', text: healthNoteErrorMessage(error) })
    }
  }

  return <article className="health-note" aria-busy={busy}>
    {note.needs_review && <p className="health-note-review" role="note">
      تحتاج هذه الملاحظة إلى مراجعة: استُعيدت من نسخة احتياطية وقد لا تتضمن آخر تعديل. عدّلها واحفظها بعد التحقق، أو احذفها.
    </p>}
    {mode === 'edit'
      ? <NoteForm initial={note.body} maxLength={limits.max_body_length} busy={busy} submitLabel="حفظ التعديل"
        onCancel={() => setMode('view')} onSubmit={body => run(() => updateHealthNote(note.id, body, note.version), 'تم حفظ التعديل.')} />
      : <p className="health-note-body">{note.body}</p>}
    <p className="health-note-meta">آخر تحديث: {formatDate(note.updated_at)}{note.updated_by_name ? ` · ${note.updated_by_name}` : ''}</p>

    {Boolean(note.attachments.length) && <ul className="health-note-files" aria-label="المرفقات">
      {note.attachments.map((attachment, index) => <li key={attachment.id}>
        <span>مرفق {index + 1} · {healthAttachmentLabel(attachment)}</span>
        <button type="button" className="btn outline" disabled={busy} onClick={() => download(attachment)}>تنزيل</button>
        <button type="button" className="btn outline danger" disabled={busy}
          onClick={() => run(() => removeHealthNoteAttachment(note.id, attachment.id), 'تم حذف المرفق.')}>حذف المرفق</button>
      </li>)}
    </ul>}

    {mode === 'view' && <div className="health-note-actions">
      <button type="button" className="btn outline" disabled={busy} onClick={() => setMode('edit')}>تعديل</button>
      <label className={`btn outline health-note-upload${busy || attachmentsFull ? ' disabled' : ''}`}>
        إرفاق ملف
        <input type="file" accept={HEALTH_NOTE_ACCEPT} disabled={busy || attachmentsFull} onChange={upload} />
      </label>
      <button type="button" className="btn outline danger" disabled={busy} onClick={() => setMode('confirm-delete')}>حذف الملاحظة</button>
    </div>}
    {mode === 'view' && attachmentsFull && <p className="health-note-hint">وصلت هذه الملاحظة إلى الحد الأقصى للمرفقات.</p>}
    {mode === 'confirm-delete' && <div className="health-note-confirm" role="group" aria-label="تأكيد الحذف">
      <p>ستُحذف الملاحظة ومرفقاتها نهائياً. لا يمكن التراجع.</p>
      <div className="health-note-actions">
        <button type="button" className="btn danger" disabled={busy}
          onClick={() => run(() => deleteHealthNote(note.id, note.version), 'تم حذف الملاحظة.')}>تأكيد الحذف</button>
        <button type="button" className="btn outline" disabled={busy} onClick={() => setMode('view')}>إلغاء</button>
      </div>
    </div>}
  </article>
}

function HealthNotes() {
  const [studentId, setStudentId] = useState('')
  const [message, setMessage] = useState(null)
  const [creating, setCreating] = useState(false)
  const [formKey, setFormKey] = useState(0)
  const resource = useHealthNotes(studentId)
  const data = resource.data
  const notes = resource.loadedFor === studentId ? data?.notes : null
  const limits = data?.limits || { max_body_length: 2000, max_attachments_per_note: 5, max_attachment_kilobytes: 5120 }

  if (resource.error && !resource.loading) {
    return <div className="health-note-error">
      <p role="alert">{healthNoteErrorMessage(resource.error)}</p>
      <button type="button" className="btn outline" onClick={resource.reload}>إعادة المحاولة</button>
    </div>
  }
  if (!data) return <p role="status">جارٍ تحميل الملاحظات الصحية…</p>

  async function create(body) {
    setCreating(true)
    setMessage(null)
    try {
      await createHealthNote(studentId, body)
      setFormKey(value => value + 1)
      setMessage({ type: 'status', text: 'تم حفظ الملاحظة.' })
      resource.reload()
    } catch (error) {
      setMessage({ type: 'alert', text: healthNoteErrorMessage(error) })
    } finally {
      setCreating(false)
    }
  }

  return <section className="institution-panel" aria-label="الملاحظات الصحية">
    <label>الطالب
      <select aria-label="الطالب" value={studentId} onChange={event => { setMessage(null); setStudentId(event.target.value) }}>
        <option value="">اختر الطالب</option>
        {data.students.map(student => <option key={student.id} value={student.id}>{healthNoteStudentLabel(student)}</option>)}
      </select>
    </label>
    {!data.students.length && <p>لا يوجد طلاب مسجلون في المدرسة.</p>}
    {message && <p role={message.type} className={message.type === 'alert' ? 'health-note-alert' : 'health-note-status'}>{message.text}</p>}
    {studentId && notes && <>
      <h2>ملاحظة جديدة</h2>
      <NoteForm key={formKey} maxLength={limits.max_body_length} busy={creating} submitLabel="حفظ الملاحظة" onSubmit={create} />
      <h2>الملاحظات المحفوظة</h2>
      {!notes.length && <p>لا توجد ملاحظات صحية لهذا الطالب.</p>}
      {notes.map(note => <Note key={`${note.id}-${note.version}`} note={note} limits={limits}
        onChanged={resource.reload} setMessage={setMessage} />)}
    </>}
    {studentId && resource.loading && !notes && <p role="status">جارٍ تحميل ملاحظات الطالب…</p>}
  </section>
}

export default function InstitutionHealthNotesPage() {
  const { slug, loading, error } = useInstitution()
  return <div className="role-page role-institution health-notes-page" dir="rtl">
    <div className="container container-wide role-dashboard">
      <header>
        <h1>الملاحظات الصحية</h1>
        <p>ملاحظات خاصة بمدير المدرسة فقط؛ لا يطّلع عليها المعلمون أو الأهالي. ملفات القبول الطبية منفصلة ولا تظهر هنا.</p>
      </header>
      {loading ? <p role="status">جارٍ تحديد المدرسة…</p> : !error && slug === 'jabalia'
        ? <HealthNotes /> : <p>هذه الصفحة لمدير مدرسة جباليا.</p>}
    </div>
  </div>
}
