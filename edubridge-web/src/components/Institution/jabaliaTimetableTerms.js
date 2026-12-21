const termId = (entry) => String(entry.academic_term_id ?? '')

export function termsForYear(terms, yearId) {
  return terms.filter((term) => String(term.academic_year_id) === String(yearId))
}

export function entriesForTerm(entries, yearId, selectedTerm) {
  return entries.filter((entry) => String(entry.academic_year_id) === String(yearId) && termId(entry) === selectedTerm)
}

// Match the legacy fallback on the server: even an ended semester suppresses
// it once that semester has started and contains at least one saved lesson.
function hasStartedSemester(yearTerms, entries, yearId, today) {
  const startedIds = new Set(yearTerms.filter(term => term.starts_on <= today).map(term => String(term.id)))
  return entries.some(entry => String(entry.academic_year_id) === String(yearId) && startedIds.has(termId(entry)))
}

export function startsLegacyTimetableCutover(terms, entries, yearId, selectedTerm, today) {
  if (!today || !selectedTerm) return false
  const yearTerms = termsForYear(terms, yearId)
  const target = yearTerms.find(term => String(term.id) === String(selectedTerm))
  return Boolean(target && target.starts_on <= today && target.ends_on >= today
    && entriesForTerm(entries, yearId, '').length
    && !hasStartedSemester(yearTerms, entries, yearId, today))
}

export function defaultTimetableTerm(terms, entries, yearId, today) {
  const yearTerms = termsForYear(terms, yearId)
  const active = yearTerms.find((term) => term.starts_on <= today && term.ends_on >= today)
  const firstScheduled = hasStartedSemester(yearTerms, entries, yearId, today)
  const hasLegacy = entriesForTerm(entries, yearId, '').length > 0
  if (hasLegacy && !firstScheduled) return ''
  return String(active?.id ?? yearTerms[0]?.id ?? '')
}
