const termId = (entry) => String(entry.academic_term_id ?? '')

export function termsForYear(terms, yearId) {
  return terms.filter((term) => String(term.academic_year_id) === String(yearId))
}

export function entriesForTerm(entries, yearId, selectedTerm) {
  return entries.filter((entry) => String(entry.academic_year_id) === String(yearId) && termId(entry) === selectedTerm)
}

export function defaultTimetableTerm(terms, entries, yearId, today) {
  const yearTerms = termsForYear(terms, yearId)
  const active = yearTerms.find((term) => term.starts_on <= today && term.ends_on >= today)
  const firstScheduled = yearTerms.some((term) => term.starts_on <= today && entriesForTerm(entries, yearId, String(term.id)).length > 0)
  const hasLegacy = entriesForTerm(entries, yearId, '').length > 0
  if (hasLegacy && !firstScheduled) return ''
  return String(active?.id ?? yearTerms[0]?.id ?? '')
}
