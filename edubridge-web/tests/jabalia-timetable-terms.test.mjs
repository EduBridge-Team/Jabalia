import assert from 'node:assert/strict'
import { test } from 'node:test'
import { defaultTimetableTerm, entriesForTerm, termsForYear } from '../src/components/Institution/jabaliaTimetableTerms.js'
import { timetableTermField } from '../src/components/School/schoolOperations.js'

const terms = [
  { id: 11, academic_year_id: 1, starts_on: '2026-09-01', ends_on: '2027-01-19' },
  { id: 12, academic_year_id: 1, starts_on: '2027-01-20', ends_on: '2027-06-15' },
  { id: 21, academic_year_id: 2, starts_on: '2027-09-01', ends_on: '2028-01-19' },
]
const rows = [
  { id: 1, academic_year_id: 1, academic_term_id: null },
  { id: 2, academic_year_id: 1, academic_term_id: 12 },
  { id: 3, academic_year_id: 2, academic_term_id: 21 },
]

test('Jabalia timetable selector keeps years, terms and legacy lessons separate', () => {
  assert.deepEqual(termsForYear(terms, '1').map(term => term.id), [11, 12])
  assert.deepEqual(entriesForTerm(rows, '1', '').map(entry => entry.id), [1])
  assert.deepEqual(entriesForTerm(rows, '1', '12').map(entry => entry.id), [2])
  assert.deepEqual(entriesForTerm(rows, '1', '21'), [])
  assert.equal(defaultTimetableTerm(terms, rows, 1, '2027-01-19'), '')
  assert.equal(defaultTimetableTerm(terms, rows, 1, '2027-01-20'), '12')
})

test('school operation offers only terms in the selected Jabalia year', () => {
  const references = { academic_terms: terms, today: '2026-11-01' }
  assert.deepEqual(timetableTermField(references, '2').options.map(term => term.id), [21])
  assert.equal(timetableTermField(references, '999'), null)
  assert.equal(timetableTermField({ academic_terms: terms }, '1'), null)
})
