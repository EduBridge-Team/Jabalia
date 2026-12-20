import test from 'node:test'
import assert from 'node:assert/strict'
import { assessmentValue, assessments, courseKey } from '../src/components/Gradebook/gradebookForm.js'

test('gradebook form distinguishes missing marks from zero, accepts Arabic digits, and rejects fractions', () => {
  assert.equal(assessmentValue('', 10), null)
  assert.equal(assessmentValue('٠', 10), '0')
  assert.throws(() => assessmentValue('۸٫۵', 10))
  assert.throws(() => assessmentValue('8.5', 10))
  assert.throws(() => assessmentValue('10.01', 10))
  assert.throws(() => assessmentValue('-1', 10))
  assert.equal(assessments.reduce((sum, row) => sum + row[2], 0), 100)
  assert.equal(courseKey({ section_id: 1, subject_id: 3, academic_term_id: 6 }), '1/3/6')
})
