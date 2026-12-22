import test from 'node:test'
import assert from 'node:assert/strict'
import {
  healthAttachmentError, healthAttachmentLabel, healthNoteErrorMessage, healthNotesEnabled, healthNoteStudentLabel,
} from '../src/components/Institution/jabaliaHealthNotes.js'

test('health notes link appears only in builds that opt in explicitly', () => {
  assert.equal(healthNotesEnabled(undefined), false)
  assert.equal(healthNotesEnabled({}), false)
  assert.equal(healthNotesEnabled({ VITE_JABALIA_HEALTH_NOTES_ENABLED: 'false' }), false)
  assert.equal(healthNotesEnabled({ VITE_JABALIA_HEALTH_NOTES_ENABLED: '1' }), false)
  assert.equal(healthNotesEnabled({ VITE_JABALIA_HEALTH_NOTES_ENABLED: 'true' }), true)
})

test('attachment pre-check accepts PDF, JPEG and PNG within the size limit', () => {
  const limits = { max_attachment_kilobytes: 5120 }
  assert.equal(healthAttachmentError({ type: 'application/pdf', size: 2048 }, limits), '')
  assert.equal(healthAttachmentError({ type: 'image/png', size: 5120 * 1024 }, limits), '')
  assert.match(healthAttachmentError({ type: 'image/png', size: 5120 * 1024 + 1 }, limits), /حجم/)
  assert.match(healthAttachmentError({ type: 'image/svg+xml', size: 10 }, limits), /PDF/)
  assert.match(healthAttachmentError({ type: 'text/html', size: 10 }, limits), /PDF/)
  assert.match(healthAttachmentError({ type: 'image/jpeg', size: 0 }, limits), /فارغ/)
  assert.match(healthAttachmentError(null, limits), /اختر/)
})

test('attachment labels show type and size, never a file name', () => {
  assert.equal(healthAttachmentLabel({ mime_type: 'application/pdf', file_size: 2048, original_filename: 'private.pdf' }), 'PDF · 2 ك.ب')
  assert.equal(healthAttachmentLabel({ mime_type: 'image/png', file_size: 3 * 1024 * 1024 }), 'PNG · 3.0 م.ب')
})

test('errors map to fixed messages for disabled, locked and stale states', () => {
  assert.match(healthNoteErrorMessage({ status: 404, details: {} }), /غير مفعّلة/)
  assert.match(healthNoteErrorMessage({ status: 423, details: { message: 'server text' } }), /مقفلة/)
  assert.match(healthNoteErrorMessage({ status: 409, details: {} }), /تغيّرت/)
  assert.equal(healthNoteErrorMessage({ status: 422, details: { error: 'الملف غير مقبول.' } }), 'الملف غير مقبول.')
  assert.equal(healthNoteErrorMessage({ status: 500, message: 'SQLSTATE private binding' }), 'تعذّر إكمال العملية. حاول مرة أخرى.')
})

test('student labels flag notes that need review', () => {
  assert.equal(healthNoteStudentLabel({ name: 'طالب تجريبي', notes_count: 0, needs_review: false }), 'طالب تجريبي')
  assert.equal(healthNoteStudentLabel({ name: 'طالب تجريبي', notes_count: 2, needs_review: true }), 'طالب تجريبي (2 ملاحظة، تحتاج مراجعة)')
})
