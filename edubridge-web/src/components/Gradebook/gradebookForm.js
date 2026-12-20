export const assessments = [
  ['monthly_one', 'الاختبار الشهري الأول', 10],
  ['midterm', 'الاختبار النصفي', 30],
  ['monthly_two', 'الاختبار الشهري الثاني', 10],
  ['final_exam', 'الاختبار النهائي', 50],
]

export function normalizeDigits(value) {
  return value.replace(/[٠-٩۰-۹]/g, char => String(char.charCodeAt(0) % 16)).replace('٫', '.')
}

export function assessmentValue(raw, maximum) {
  const text = normalizeDigits(raw).trim()
  if (text === '') return null
  if (!/^(0|[1-9][0-9]?)$/.test(text) || Number(text) > maximum) throw new Error('invalid whole mark')
  return text
}

export const courseKey = (row) => `${row.section_id}/${row.subject_id}/${row.academic_term_id}`
export const courseLabel = (row) => [row.grade_name, row.section_name, row.subject_name, row.term_name, row.school_name].filter(Boolean).join(' · ')

export function reviewLabel(rows, row) {
  return rows.some(other => other.child_id !== row.child_id && other.child_name === row.child_name)
    ? `${row.child_name} (#${row.child_id})` : row.child_name
}
