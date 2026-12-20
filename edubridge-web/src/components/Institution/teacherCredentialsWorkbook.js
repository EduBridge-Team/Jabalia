import { strToU8, zipSync } from 'fflate'

const xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
const spreadsheet = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'
const packageRelationships = 'http://schemas.openxmlformats.org/package/2006/relationships'
const officeRelationships = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'
const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
const HEADERS = ['اسم المعلم', 'معرّف الدخول', 'كلمة المرور المؤقتة']

function text(value) {
  // Keep exported values as literal Excel text, including formula-like text.
  // Underscore escapes such as _x000A_ also have special meaning in Excel.
  return value.replace(/_(?=x[\da-f]{4}_)/gi, '_x005F_')
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\r/g, '&#13;')
}

export function createTeacherCredentialsWorkbook(accounts) {
  if (!Array.isArray(accounts) || !accounts.length || accounts.length > 100) throw new Error('لا توجد بيانات دخول للتنزيل')
  const rows = accounts.map(({ name, login_identifier, temporary_password }) => [name, login_identifier, temporary_password])
  // Invalid XML characters must not silently change a password in the output.
  if (rows.some(row => row.some(value => typeof value !== 'string' || !value ||
    [...value].some(ch => { const cp = ch.codePointAt(0); return (cp < 32 && ![9, 10, 13].includes(cp)) ||
      (cp >= 0xd800 && cp <= 0xdfff) || cp === 0xfffe || cp === 0xffff })))) {
    throw new Error('تعذّر إعداد بيانات الدخول للتنزيل')
  }
  const content = [HEADERS, ...rows].map((row, index) => {
    const id = index + 1
    return `<row r="${id}">${row.map((value, col) => `<c r="${'ABC'[col]}${id}" t="inlineStr"><is><t xml:space="preserve">${text(value)}</t></is></c>`).join('')}</row>`
  }).join('')
  const parts = {
    '[Content_Types].xml': `${xml}<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>`,
    '_rels/.rels': `${xml}<Relationships xmlns="${packageRelationships}"><Relationship Id="rId1" Type="${officeRelationships}/officeDocument" Target="xl/workbook.xml"/></Relationships>`,
    'xl/workbook.xml': `${xml}<workbook xmlns="${spreadsheet}" xmlns:r="${officeRelationships}"><sheets><sheet name="بيانات الدخول المؤقتة" sheetId="1" r:id="rId1"/></sheets></workbook>`,
    'xl/_rels/workbook.xml.rels': `${xml}<Relationships xmlns="${packageRelationships}"><Relationship Id="rId1" Type="${officeRelationships}/worksheet" Target="worksheets/sheet1.xml"/></Relationships>`,
    'xl/worksheets/sheet1.xml': `${xml}<worksheet xmlns="${spreadsheet}"><sheetViews><sheetView workbookViewId="0" rightToLeft="1"/></sheetViews><cols><col min="1" max="1" width="30" customWidth="1"/><col min="2" max="2" width="42" customWidth="1"/><col min="3" max="3" width="30" customWidth="1"/></cols><sheetData>${content}</sheetData></worksheet>`,
  }
  return zipSync(Object.fromEntries(Object.entries(parts).map(([name, value]) => [name, strToU8(value)])))
}

export function downloadTeacherCredentials(accounts) {
  const bytes = createTeacherCredentialsWorkbook(accounts)
  const url = URL.createObjectURL(new Blob([bytes], { type: MIME }))
  const link = document.createElement('a')
  link.href = url
  link.download = 'jabalia-teacher-credentials-private.xlsx'
  try {
    document.body.append(link)
    link.click()
  } finally {
    link.remove()
    setTimeout(() => URL.revokeObjectURL(url), 1000)
  }
}
