import test from 'node:test'
import assert from 'node:assert/strict'
import { strFromU8, unzipSync } from 'fflate'
import { createTeacherCredentialsWorkbook } from '../src/components/Institution/teacherCredentialsWorkbook.js'

const account = { name: '=1+2 & <اختبار>', login_identifier: 'demo@example.test', temporary_password: `  qa<&>_x000D_\r  ` }

test('credentials stay as literal cells in a self-contained, right-to-left Excel workbook', () => {
  const files = unzipSync(createTeacherCredentialsWorkbook([account]))
  assert.equal(Object.keys(files).length, 5)
  const sheet = strFromU8(files['xl/worksheets/sheet1.xml'])
  assert.match(sheet, /rightToLeft="1"/)
  assert.match(sheet, /<c r="A2" t="inlineStr"><is><t xml:space="preserve">=1\+2 &amp; &lt;اختبار&gt;/)
  assert.match(sheet, /<c r="C2" t="inlineStr"><is><t xml:space="preserve">  qa&lt;&amp;&gt;_x005F_x000D_&#13;  <\/t>/)
  assert.doesNotMatch(sheet, /<(?:f|externalLink)\b/)
  assert.match(strFromU8(files['xl/_rels/workbook.xml.rels']), /Target="worksheets\/sheet1.xml"/)
})

test('refuses missing passwords, empty and oversized batches, and invalid XML characters', () => {
  for (const input of [[], Array(101).fill(account), [{ ...account, temporary_password: null }],
    [{ ...account, temporary_password: 'bad\u0000value' }], [{ ...account, name: '\ud800' }]]) {
    assert.throws(() => createTeacherCredentialsWorkbook(input))
  }
})
