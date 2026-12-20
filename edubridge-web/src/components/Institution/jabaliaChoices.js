const key = (value) => value == null ? '' : String(value)

export function jabaliaSchoolOptions(schools) {
  return schools.filter((school) => school.is_active !== false && key(school.id || school.school_id))
}

// Explicit links and previous decisions are never replaced by a different ID.
export function choiceId(options, current = '', allowSingle = true, idKey = 'id') {
  const id = key(current)
  if (id) return options.some((option) => key(option[idKey]) === id) ? id : ''
  return allowSingle && options.length === 1 ? key(options[0][idKey]) : ''
}

const gradeKey = (section) => key(section.grade_id ?? section.grade_name)
const yearKey = (section) => key(section.academic_year_id ?? section.academic_year_name ?? section.year_name)

export function gradeOnlySections(sections) {
  if (!sections.length) return false
  const seen = new Set()
  for (const section of sections) {
    const grade = gradeKey(section)
    const group = JSON.stringify([yearKey(section), grade])
    if (!grade || !section.grade_name || seen.has(group)) return false
    seen.add(group)
  }
  return true
}

export function sectionChoiceLabel(section, all, { showYear = false, compact = true } = {}) {
  const grade = section.grade_name
  const name = section.name ?? section.section_name
  const id = section.id ?? section.section_id
  const year = section.academic_year_name ?? section.year_name
  const sameGroup = all.filter((item) => gradeKey(item) === gradeKey(section) && yearKey(item) === yearKey(section))
  const unique = compact && sameGroup.length === 1
  const label = grade ? unique || !name ? grade : `${grade} (${name})` : name || `#${id}`
  return showYear && year ? `${label} (${year})` : label
}
