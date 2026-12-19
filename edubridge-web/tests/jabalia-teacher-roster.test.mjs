import assert from 'node:assert/strict'
import { test } from 'node:test'
import { applyTakenUsernames, parseTeacherCsv, teacherRosterRows } from '../src/components/Institution/teacherRosterRows.js'

test('CSV keeps quoted names, optional header and file row numbers', () => {
  const rows = teacherRosterRows(parseTeacherCsv('\uFEFFname,username\r\n\r\n"أحمد, محمد",TEACHER-01\r\n"نور ""سالم""",teacher-02\r\n'))
  assert.deepEqual(rows, [
    { row: 3, name: 'أحمد, محمد', username: 'teacher-01', errors: [] },
    { row: 4, name: 'نور "سالم"', username: 'teacher-02', errors: [] },
  ])
  assert.equal(teacherRosterRows(parseTeacherCsv('Teacher,teacher-01'))[0].row, 1)
})

test('rejects malformed, ambiguous and duplicate rows without hiding valid ones', () => {
  const rows = teacherRosterRows(parseTeacherCsv('Name,Username\nA,teacher-01\nB,TEACHER-01\n"bad\n,abcd\nA,b\nC,teacher-02,third\nD,teacher-03'))
  assert.deepEqual(rows.map(row => row.errors), [
    ['duplicate'], ['duplicate'], ['columns', 'name', 'username'], ['name'], ['username'], ['columns'], [],
  ])
  assert.deepEqual(applyTakenUsernames(rows, ['teacher-03']).at(-1).errors, ['taken'])
  assert.deepEqual(rows.at(-1).errors, [])
})

test('Excel requires the documented row-one headers, text usernames and no extra values', () => {
  assert.throws(() => teacherRosterRows([['a', 'teacher-01']], true), /name/)
  assert.throws(() => teacherRosterRows([[], ['name', 'username'], ['a', 'teacher-01']], true), /name/)
  const rows = teacherRosterRows([['name', 'username'], [null, 'teacher-01'],
    ['نور', 1234], ['يوسف', 'teacher-02', 'extra'], [], ['ليلى', '00123']], true)
  assert.deepEqual(rows.map(({ row, errors }) => [row, errors]), [
    [2, ['name']], [3, ['username']], [4, ['columns']], [6, []],
  ])
  assert.equal(rows.at(-1).username, '00123')
  assert.throws(() => teacherRosterRows([['name', 'username']], true), /100/)
  assert.throws(() => teacherRosterRows(Array.from({length: 101}, (_, i) => ['Name', `t-${i}`])), /100/)
})
