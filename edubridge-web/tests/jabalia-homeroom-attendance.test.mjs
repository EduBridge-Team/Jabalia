import { changedConfirmedMarks } from '../src/components/Institution/attendanceCorrections.js'
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { readFileSync } from 'node:fs'

test('Jabalia homeroom UI is teacher-scoped and never sends arbitrary school or teacher IDs', () => {
  const source = readFileSync(new URL(
    '../src/components/Teacher/JabaliaHomeroomAttendancePanel.jsx', import.meta.url
  ), 'utf8')
  const teacher = readFileSync(new URL(
    '../src/pages/Dashboards/Teacher/TeacherDashboard.jsx', import.meta.url
  ), 'utf8')
  assert.match(source, /if \(slug !== 'jabalia'\) return null/)
  assert.match(source, /\/institutions\/jabalia\/homeroom\/sections/)
  assert.match(source, /حضور طلاب فصلي/)
  assert.match(source, /الحالة الأولية غير مؤكدة|الحالة الافتراضي|الافتراضي تأكيد/)
  assert.match(source, /item\.confirmed \? 'تم تأكيد الحالة'/)
  assert.match(source, /method: 'PUT'/)
  assert.match(source, /method: 'POST'/)
  assert.match(source, /records: canCorrect \? corrections : rows\.map/)
  assert.doesNotMatch(source, /teacher_id:|school_id:|close_session:|storage_path|medical_report/)
  assert.match(teacher, /<JabaliaHomeroomAttendancePanel \/>/)
})


test('Jabalia homeroom UI honors server can_start and can_mark on ordinary attendance and correction days', () => {
  const source = readFileSync(new URL(
    '../src/components/Teacher/JabaliaHomeroomAttendancePanel.jsx', import.meta.url
  ), 'utf8')
  assert.match(source, /setCanStart\(Boolean\(data\.can_start\)\)/)
  assert.match(source, /setCanMark\(Boolean\(data\.can_mark\)\)/)
  assert.match(source, /setUnavailableReason\(data\.unavailable_reason \|\| ''\)/)
  assert.match(source, /!session && canStart && <button/)
  assert.match(source, /canMark && session\.status === 'open'/)
  assert.match(source, /!canMark \|\| session\.status !== 'open'/)
  assert.match(source, /unavailableReason && !canCorrect && <p role="status"/)
  assert.match(source, /setCanCorrect\(Boolean\(data\.can_correct\)\)/)
})


test('correction payload only sends changed, confirmed statuses with their previous values', () => {
  assert.deepEqual(changedConfirmedMarks([
    { child_id: 1, status: 'late', previous_status: 'present', confirmed: true, note: 'private' },
    { child_id: 2, status: 'present', previous_status: 'present', confirmed: true },
    { child_id: 3, status: 'absent', previous_status: 'present', confirmed: false },
  ]), [{ child_id: 1, status: 'late', previous_status: 'present' }])
})
