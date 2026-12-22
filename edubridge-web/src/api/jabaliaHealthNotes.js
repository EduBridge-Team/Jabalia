import { BASE_URL, request } from './core'

const PATH = '/institutions/jabalia/health-notes'
const WEB_CLIENT = { 'X-EduBridge-Client': 'web' }

export function loadHealthNotes(studentId) {
  const query = studentId ? `?student_id=${encodeURIComponent(studentId)}` : ''
  return request(`${PATH}${query}`, { includeErrorDetails: true, cache: 'no-store' })
}

export function createHealthNote(studentId, body) {
  return request(PATH, { method: 'POST', includeErrorDetails: true, body: JSON.stringify({ student_id: Number(studentId), body }) })
}

export function updateHealthNote(noteId, body, version) {
  return request(`${PATH}/${noteId}`, { method: 'PATCH', includeErrorDetails: true, body: JSON.stringify({ body, version }) })
}

export function deleteHealthNote(noteId, version) {
  return request(`${PATH}/${noteId}`, { method: 'DELETE', includeErrorDetails: true, body: JSON.stringify({ version }) })
}

export function removeHealthNoteAttachment(noteId, attachmentId) {
  return request(`${PATH}/${noteId}/attachments/${attachmentId}`, { method: 'DELETE', includeErrorDetails: true })
}

async function failure(response) {
  const details = await response.json().catch(() => ({}))
  const error = new Error(details.error || details.message || `HTTP ${response.status}`)
  error.status = response.status
  error.details = details
  return error
}

export async function uploadHealthNoteAttachment(noteId, file) {
  const form = new FormData()
  form.append('file', file)
  const response = await fetch(`${BASE_URL}${PATH}/${noteId}/attachments`, {
    method: 'POST', credentials: 'same-origin', headers: { ...WEB_CLIENT, Accept: 'application/json' }, body: form,
  })
  if (!response.ok) throw await failure(response)
  return response.json()
}

const EXTENSIONS = { 'application/pdf': 'pdf', 'image/jpeg': 'jpg', 'image/png': 'png' }

// Download only after an explicit click; no private URL is rendered in the page.
export async function downloadHealthNoteAttachment(noteId, attachmentId) {
  const response = await fetch(`${BASE_URL}${PATH}/${noteId}/attachments/${attachmentId}`, {
    credentials: 'same-origin', headers: WEB_CLIENT, cache: 'no-store',
  })
  if (!response.ok) throw await failure(response)
  const type = (response.headers.get('Content-Type') || '').split(';')[0].trim().toLowerCase()
  const extension = EXTENSIONS[type]
  if (!extension) throw new Error('صيغة الملف غير مدعومة')
  const href = URL.createObjectURL(await response.blob())
  try {
    const link = document.createElement('a')
    link.href = href
    link.download = `health-note-${noteId}-${attachmentId}.${extension}`
    document.body.appendChild(link)
    link.click()
    link.remove()
  } finally {
    window.setTimeout(() => URL.revokeObjectURL(href), 5000)
  }
}
