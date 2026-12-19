export const MAX_TEACHERS = 100
const USERNAME = /^[a-z0-9][a-z0-9._-]{1,63}$/

export function parseTeacherCsv(csv) {
  return csv.replace(/^\uFEFF/, '').split(/\r?\n/).map(line => {
    const columns = []; let field = ''; let quoted = false; let closed = false
    for (let i = 0; i < line.length; i++) {
      const ch = line[i]
      if (quoted) {
        if (ch !== '"') field += ch
        else if (line[i + 1] === '"') { field += '"'; i++ }
        else { quoted = false; closed = true }
      } else if (ch === ',') {
        columns.push(field.trim()); field = ''; closed = false
      } else if (ch === '"') {
        if (closed || field.trim()) return { badCsv: true }
        quoted = true
      } else if (!closed) field += ch
      else if (!/\s/.test(ch)) return { badCsv: true }
    }
    if (quoted) return { badCsv: true }
    columns.push(field.trim())
    return columns
  })
}

export function teacherRosterRows(matrix, requireHeader = false) {
  const nonblank = matrix.map((cells, index) => ({ cells, row: index + 1 }))
    .filter(({ cells }) => cells.badCsv || cells.some(value => value != null && value !== ''))
  const header = nonblank[0]?.cells
  const hasHeader = Array.isArray(header) && header.length === 2 &&
    header[0]?.toString().trim().toLowerCase() === 'name' &&
    header[1]?.toString().trim().toLowerCase() === 'username'
  if (requireHeader && (!hasHeader || nonblank[0].row !== 1)) {
    throw new Error('يجب أن يحتوي السطر الأول على العمودين name ثم username. استخدم قالب Excel.')
  }
  const rows = hasHeader ? nonblank.slice(1) : nonblank
  if (!rows.length || rows.length > MAX_TEACHERS) throw new Error('عدد الحسابات يجب أن يكون بين 1 و100')

  const usernames = new Map()
  for (const { cells } of rows) {
    const username = typeof cells[1] === 'string' ? cells[1].trim().toLowerCase() : ''
    if (USERNAME.test(username)) usernames.set(username, (usernames.get(username) || 0) + 1)
  }
  return rows.map(({ cells, row }) => {
    const name = typeof cells[0] === 'string' ? cells[0].trim() : ''
    const username = typeof cells[1] === 'string' ? cells[1].trim().toLowerCase() : ''
    const errors = []
    if (cells.badCsv || (!requireHeader && cells.length !== 2) ||
        (requireHeader && cells.slice(2).some(value => value != null && value !== ''))) errors.push('columns')
    if (!name || [...name].length > 190 || /[\u0000-\u001f\u007f]/u.test(name)) errors.push('name')
    if (!USERNAME.test(username)) errors.push('username')
    if (usernames.get(username) > 1) errors.push('duplicate')
    return { row, name: name.slice(0, 380), username: username.slice(0, 64), errors }
  })
}

export function applyTakenUsernames(rows, taken) {
  const unavailable = new Set(taken)
  return rows.map(row => row.errors.length === 0 && unavailable.has(row.username)
    ? { ...row, errors: ['taken'] } : row)
}
