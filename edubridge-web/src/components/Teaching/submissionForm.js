export const PREP = 'lesson_prep'
export const PLAN = 'teaching_plan'
export const KINDS = [[PREP, 'تحضير الحصص'], [PLAN, 'الخطط التدريسية']]
const WEEKDAYS = ['', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت', 'الأحد']

export function choiceKey(kind, row) {
  return kind === PREP ? String(row.timetable_entry_id) : `${row.section_id}:${row.subject_id}:${row.academic_term_id}`
}

export function choiceLabel(kind, row, choices) {
  const peers = choices?.filter(item => item.school_name === row.school_name && item.grade_name === row.grade_name
    && (item.academic_year_id || item.year_name) === (row.academic_year_id || row.year_name))
  const showSection = !peers || new Set(peers.map(item => item.section_id)).size !== 1 || !row.grade_name
  const grade = showSection ? `${row.grade_name} / ${row.section_name}` : row.grade_name
  const scope = `${row.school_name} • ${grade} • ${row.subject_name}`
  if (kind === PLAN) return `${scope} • ${row.term_name}`
  return [scope, row.scheduled_term_name, `${WEEKDAYS[row.weekday]}، الحصة ${row.period_number}`].filter(Boolean).join(' • ')
}

export function submissionPayload(kind, target, form) {
  const { title, content, lesson_on } = form
  return {
    kind,
    title: title.trim(),
    content: content.trim(),
    ...(kind === PREP
      ? { timetable_entry_id: Number(target.timetable_entry_id), lesson_on }
      : { section_id: Number(target.section_id), subject_id: Number(target.subject_id), academic_term_id: Number(target.academic_term_id) }),
  }
}
