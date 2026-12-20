import test from 'node:test'
import assert from 'node:assert/strict'
import { studentRosterRows, STUDENT_ROSTER_HEADERS, rosterSectionCode } from '../src/components/Institution/studentRosterRows.js'

const sections = [{ id: 31, name: 'أ' }, { id: 32, name: 'أ' }]

test('student roster preserves leading zeros, visible section codes and source row numbers', () => {
  assert.equal(rosterSectionCode(sections[1]), '#32')
  assert.deepEqual(studentRosterRows([STUDENT_ROSTER_HEADERS, ['٠٠١٢٣', '#٣١'], [null, null], ['000100002', '#32']], sections), [
    { row: 2, errors: [], national_id: '00123', section_id: 31 },
    { row: 4, errors: [], national_id: '000100002', section_id: 32 },
  ])
})

test('rejects numeric cells, missing IDs, duplicate IDs and unknown section codes without exposing input values', () => {
  const rows = studentRosterRows([STUDENT_ROSTER_HEADERS, [1009, '#31'], ['', '#31'], ['000100002', '#31'], ['٠٠٠١٠٠٠٠٢', '#32'], ['000100003', 'أ'], ['000100004', '#31', 'unexpected']], sections)
  assert.deepEqual(rows, [
    { row: 2, errors: ['id_format'] }, { row: 3, errors: ['missing_id'] },
    { row: 4, errors: ['duplicate_id'] }, { row: 5, errors: ['duplicate_id'] },
    { row: 6, errors: ['section'] }, { row: 7, errors: ['columns'] },
  ])
})

test('requires the exact two headers in row 1 and a bounded roster', () => {
  assert.throws(() => studentRosterRows([[], STUDENT_ROSTER_HEADERS], sections))
  assert.throws(() => studentRosterRows([STUDENT_ROSTER_HEADERS], sections))
  assert.throws(() => studentRosterRows([STUDENT_ROSTER_HEADERS, ...Array.from({ length: 101 }, (_, i) => [String(i), '#31'])], sections))
})
