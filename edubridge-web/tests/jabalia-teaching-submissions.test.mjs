import assert from 'node:assert/strict'
import { test } from 'node:test'
import { isPortalPathForRole } from '../src/portalRoutes.js'
import { PREP, PLAN, choiceKey, choiceLabel, submissionPayload } from '../src/components/Teaching/submissionForm.js'

const choice = {
  timetable_entry_id: 11, weekday: 7, period_number: 2,
  section_id: 10, subject_id: 12, academic_term_id: 13,
  school_name: 'جباليا', grade_name: 'الأول', section_name: 'أ', subject_name: 'الرياضيات', term_name: 'الفصل الأول',
}
const draft = { title: ' Fractions ', content: '\nPractice\nExamples\n', lesson_on: '2026-12-20' }

test('scheduled prep sends the period and date, never a caller-selected teacher, class or term', () => {
  assert.equal(choiceKey(PREP, choice), '11')
  assert.match(choiceLabel(PREP, choice), /الأحد، الحصة 2/)
  assert.deepEqual(submissionPayload(PREP, choice, draft), {
    kind: PREP, title: 'Fractions', content: 'Practice\nExamples', timetable_entry_id: 11, lesson_on: '2026-12-20',
  })
})

test('a teaching plan sends a class, subject and semester, not stale prep fields', () => {
  assert.equal(choiceKey(PLAN, choice), '10:12:13')
  assert.match(choiceLabel(PLAN, choice), /الفصل الأول/)
  assert.deepEqual(submissionPayload(PLAN, choice, draft), {
    kind: PLAN, title: 'Fractions', content: 'Practice\nExamples', section_id: 10, subject_id: 12, academic_term_id: 13,
  })
})

test('the two workspaces are routed to their respective role portals', () => {
  for (const role of ['teacher', 'institution', 'parent', 'admin']) {
    assert.equal(isPortalPathForRole('/teacher/teaching-submissions', role), role === 'teacher')
    assert.equal(isPortalPathForRole('/institution/teaching-submissions', role), role === 'institution')
  }
})
