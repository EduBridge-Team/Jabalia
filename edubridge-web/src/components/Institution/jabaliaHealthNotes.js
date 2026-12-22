// Director-only student health notes (docs/JABALIA_HEALTH_NOTES.md).
// The API is the real control: it answers 404 while the feature is off and
// 423 while restored notes await reconciliation. Hiding the link is cosmetic.

export const HEALTH_NOTE_TYPES = Object.freeze({
  'application/pdf': 'PDF',
  'image/jpeg': 'JPEG',
  'image/png': 'PNG',
})

export const HEALTH_NOTE_ACCEPT = '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png'

export function healthNotesEnabled(env) {
  return env?.VITE_JABALIA_HEALTH_NOTES_ENABLED === 'true'
}

/** Client-side pre-check only; the server re-inspects every file's bytes. */
export function healthAttachmentError(file, limits = {}) {
  if (!file) return 'اختر ملفاً.'
  if (!HEALTH_NOTE_TYPES[file.type]) return 'الملف يجب أن يكون PDF أو صورة JPEG أو PNG.'
  const kilobytes = Number(limits.max_attachment_kilobytes) || 5120
  if (file.size > kilobytes * 1024) return `حجم الملف يتجاوز ${Math.round(kilobytes / 1024)} ميغابايت.`
  if (file.size === 0) return 'الملف فارغ.'
  return ''
}

export function formatHealthFileSize(bytes) {
  const size = Number(bytes) || 0
  if (size < 1024) return `${size} بايت`
  if (size < 1024 * 1024) return `${Math.round(size / 1024)} ك.ب`
  return `${(size / (1024 * 1024)).toFixed(1)} م.ب`
}

export function healthAttachmentLabel(attachment) {
  return `${HEALTH_NOTE_TYPES[attachment.mime_type] || 'ملف'} · ${formatHealthFileSize(attachment.file_size)}`
}

/** Map an API failure to a safe message; never echo private server text other than our own Arabic errors. */
export function healthNoteErrorMessage(error) {
  if (!error) return ''
  if (error.status === 404 && !error.details?.error) return 'الملاحظات الصحية غير مفعّلة، أو لا تملك صلاحية الاطلاع عليها.'
  if (error.status === 423) return 'الملاحظات الصحية مقفلة بعد استعادة نسخة احتياطية حتى تكتمل المطابقة. تواصل مع مسؤول النظام.'
  if (error.status === 409) return 'تغيّرت الملاحظة منذ فتحها. حدّث الصفحة ثم أعد المحاولة.'
  if (error.status === 422) return error.details?.error || error.message || 'تحقق من البيانات المدخلة.'
  return 'تعذّر إكمال العملية. حاول مرة أخرى.'
}

export function healthNoteStudentLabel(student) {
  const marks = []
  if (student.notes_count) marks.push(`${student.notes_count} ملاحظة`)
  if (student.needs_review) marks.push('تحتاج مراجعة')
  return marks.length ? `${student.name} (${marks.join('، ')})` : student.name
}
