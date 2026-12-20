import test from 'node:test'
import assert from 'node:assert/strict'
import { choiceId, gradeOnlySections, jabaliaSchoolOptions, sectionChoiceLabel } from '../src/components/Institution/jabaliaChoices.js'
import { isPortalPathForRole } from '../src/portalRoutes.js'

test('auto-selects a singleton only when there is no explicit or stale selection', () => {
  const schools = [{ id: 2, is_active: true }, { id: 8, is_active: false }]
  const active = jabaliaSchoolOptions(schools)
  assert.deepEqual(active.map(row => row.id), [2])
  assert.equal(choiceId([], ''), '')
  assert.equal(choiceId(active, ''), '2')
  assert.equal(choiceId(active, 8), '')
  assert.equal(choiceId(schools, ''), '')
  assert.equal(choiceId(schools, '8'), '8')
  assert.equal(choiceId(active, '', false), '')
})

test('section labels retain real grade, year and multiple-section distinctions', () => {
  const a = { id: 31, grade_id: 3, grade_name: 'الصف الثالث', name: 'أ', academic_year_id: 26, academic_year_name: '2026/27' }
  const b = { ...a, id: 32, name: 'ب' }
  const older = { ...a, id: 21, academic_year_id: 25, academic_year_name: '2025/26' }
  const otherGrade = { ...a, id: 41, grade_id: 4, grade_name: 'الصف الرابع' }
  assert.equal(gradeOnlySections([a, older, otherGrade]), true)
  assert.equal(gradeOnlySections([a, b, older]), false)
  assert.equal(sectionChoiceLabel(a, [a, older, otherGrade], { showYear: true }), 'الصف الثالث (2026/27)')
  assert.equal(sectionChoiceLabel(a, [a, b, older], { showYear: true }), 'الصف الثالث (أ) (2026/27)')
  assert.equal(choiceId([a, b], '32'), '32')
  assert.equal(choiceId([a, b], '21'), '')
})

test('school settings remains inside the institution role boundary', () => {
  assert.equal(isPortalPathForRole('/institution/settings', 'institution'), true)
  assert.equal(isPortalPathForRole('/institution/settings', 'teacher'), false)
  assert.equal(isPortalPathForRole('/institution/settings', 'parent'), false)
})
