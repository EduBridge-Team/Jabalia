export const MAX_STUDENT_ROSTER_ROWS = 100
export const STUDENT_ROSTER_HEADERS = ['رقم هوية الطالب', 'الشعبة']
const digits = value => value.replace(/[٠-٩۰-۹]/g, char => String(char.charCodeAt(0) % 16))
const asText = value => typeof value === 'string' ? value.trim() : ''
const nonblank = value => value != null && value !== ''
const validId = value => /^[0-9]{1,30}$/.test(value)

// Section codes shown in the portal are stable within the selected school/year.
export const rosterSectionCode = section => `#${section.id ?? section.section_id}`

export function studentRosterRows(matrix, sections) {
  const first = matrix[0]
  if (!Array.isArray(first) || STUDENT_ROSTER_HEADERS.some((label, i) => asText(first[i]) !== label) || first.slice(2).some(nonblank)) {
    throw new Error('استخدم قالب الطلاب: رقم هوية الطالب ثم الشعبة في السطر الأول.')
  }
  const rows = matrix.slice(1).map((cells, i) => ({ cells, row: i + 2 })).filter(({ cells }) => cells.some(nonblank))
  if (!rows.length || rows.length > MAX_STUDENT_ROSTER_ROWS) throw new Error('يجب أن تحتوي القائمة على 1 إلى 100 طالب.')
  const seen = new Map()
  for (const { cells } of rows) {
    const id = digits(asText(cells[0]))
    if (validId(id)) seen.set(id, 1 + (seen.get(id) || 0))
  }
  return rows.map(({ cells, row }) => {
    const id = digits(asText(cells[0]))
    const code = digits(asText(cells[1]))
    const section = /^#[1-9][0-9]{0,14}$/.test(code) && sections.find(candidate => rosterSectionCode(candidate) === code)
    const errors = []
    if (cells.slice(2).some(nonblank)) errors.push('columns')
    if (cells[0] == null || cells[0] === '' || (typeof cells[0] === 'string' && !id)) errors.push('missing_id')
    else if (!validId(id)) errors.push('id_format')
    else if (seen.get(id) > 1) errors.push('duplicate_id')
    if (!section) errors.push('section')
    // Rejected values, including raw ID input, are never sent or rendered.
    return { row, errors, ...(errors.length ? {} : { national_id: id, section_id: Number(section.id ?? section.section_id) }) }
  })
}
