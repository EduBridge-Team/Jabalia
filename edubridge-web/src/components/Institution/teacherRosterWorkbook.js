import { Unzip, UnzipInflate, zipSync } from 'fflate'
import readExcelFile from 'read-excel-file/browser'
import { MAX_TEACHERS } from './teacherRosterRows.js'

export const MAX_WORKBOOK_BYTES = 512 * 1024
const MAX_UNCOMPRESSED = 4 * 1024 * 1024
const MAX_PARTS = 64

// Bound both the compressed input and actual inflated output before the workbook reader sees it.
export function readTeacherWorkbook(file) {
  return readRosterWorkbook(file)
}

export async function readRosterWorkbook(file, { student = false } = {}) {
  if (!file.size || file.size > MAX_WORKBOOK_BYTES) throw new Error('حجم ملف Excel يجب ألا يتجاوز 512 كيلوبايت')
  const data = new Uint8Array(await file.arrayBuffer())
  const parts = Object.create(null)
  const started = new Set()
  let bytes = 0
  let worksheets = 0
  let completed = 0
  let cells = 0
  function validatePart(content) {
    const text = new TextDecoder().decode(content)
    if (/<!DOCTYPE|<!ENTITY/i.test(text)) throw new Error('ملف Excel غير صالح')
    const xml = new DOMParser().parseFromString(text, 'application/xml')
    if (xml.getElementsByTagName('parsererror').length) throw new Error('ملف Excel غير صالح')
    if (xml.documentElement.localName !== 'worksheet') {
      if (xml.getElementsByTagNameNS('*', 'sheetData').length) throw new Error('ملف Excel غير صالح')
      return
    }
    if (++worksheets > 1) throw new Error('استخدم ورقة عمل واحدة فقط')
    if (xml.getElementsByTagNameNS('*', 'f').length || xml.getElementsByTagNameNS('*', 'mergeCell').length) {
      throw new Error('استخدم قيماً نصية فقط، دون صيغ أو خلايا مدمجة')
    }
    for (const row of xml.getElementsByTagNameNS('*', 'row')) {
      const ref = row.getAttribute('r')
      if (ref && (!/^[1-9][0-9]{0,2}$/.test(ref) || Number(ref) > MAX_TEACHERS + 1)) {
        throw new Error('استخدم الصفوف من 1 إلى 101 فقط')
      }
    }
    if (xml.getElementsByTagNameNS('*', 'row').length > MAX_TEACHERS + 1) throw new Error(student ? 'الحد الأقصى 100 طالب' : 'الحد الأقصى 100 معلم')
    for (const cell of xml.getElementsByTagNameNS('*', 'c')) {
      if (++cells > 16 * (MAX_TEACHERS + 1)) throw new Error('الجدول أكبر من الحد المسموح')
      const ref = cell.getAttribute('r')
      if ((student && !ref) || (ref && (!(student ? /^[AB][1-9][0-9]{0,2}$/ : /^[A-P][1-9][0-9]{0,2}$/).test(ref) || Number(ref.slice(1)) > MAX_TEACHERS + 1))) {
        throw new Error('استخدم العمودين A وB والصفوف من 1 إلى 101 فقط')
      }
    }
  }
  const unzip = new Unzip(entry => {
    const name = entry.name
    if (started.size >= MAX_PARTS || started.has(name) || name.length > 200 ||
        !/^[A-Za-z0-9_.\-[\]/]+$/.test(name) || name.startsWith('/') ||
        name.split('/').some(segment => segment === '..' || segment === '.')) throw new Error('ملف Excel غير صالح')
    started.add(name)
    if (entry.originalSize > MAX_UNCOMPRESSED - bytes) throw new Error('حجم محتوى ملف Excel أكبر من الحد المسموح')
    const chunks = []
    let size = 0
    entry.ondata = (err, chunk, final) => {
      if (err) {
        if (bytes > MAX_UNCOMPRESSED) throw new Error('حجم محتوى ملف Excel أكبر من الحد المسموح')
        throw new Error('تعذرت قراءة ملف Excel')
      }
      bytes += chunk.length
      if (bytes > MAX_UNCOMPRESSED) throw new Error('حجم محتوى ملف Excel أكبر من الحد المسموح')
      chunks.push(chunk.slice())
      size += chunk.length
      if (!final) return
      const content = new Uint8Array(size)
      let offset = 0
      for (const piece of chunks) { content.set(piece, offset); offset += piece.length }
      if (/\.(xml|rels)$/i.test(name)) parts[name] = content
      completed++
    }
    entry.start()
  })
  unzip.register(UnzipInflate)
  for (let i = 0; i < data.length; i += 2048) {
    const end = Math.min(i + 2048, data.length)
    unzip.push(data.subarray(i, end), end === data.length)
  }
  for (const content of Object.values(parts)) validatePart(content)
  if (started.size !== completed || worksheets !== 1) throw new Error('استخدم ملف Excel بورقة عمل واحدة')
  // Parse only the parts we inspected, with a newly generated matching archive directory.
  const sheets = await readExcelFile(zipSync(parts, { level: 0 }).buffer, { worker: false })
  if (sheets.length !== 1) throw new Error('استخدم ورقة عمل واحدة فقط')
  return sheets[0].data
}
