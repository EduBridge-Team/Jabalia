import { choiceId, gradeOnlySections, sectionChoiceLabel } from './jabaliaChoices'

export default function JabaliaSectionChoice({ rows, value, onChange, filter = false, required = false, auto = required,
  showYear = false, label, placeholder, disabled = false }) {
  const gradeOnly = gradeOnlySections(rows)
  const caption = label || (gradeOnly ? 'الصف' : 'الصف والشعبة')
  const selected = choiceId(rows, value, auto)
  if (!rows.length) return <p className="jabalia-fixed-choice">لا توجد شعب متاحة.</p>
  if (rows.length === 1 && (auto && selected || filter && (!value || selected))) {
    return <p className="jabalia-fixed-choice"><span>{caption}: </span><strong>{sectionChoiceLabel(rows[0], rows, { showYear })}</strong></p>
  }
  return <label>{caption}<select aria-label={caption} value={selected} onChange={onChange} required={required} disabled={disabled}>
    <option value="">{placeholder || (filter ? gradeOnly ? 'جميع الصفوف' : 'جميع الصفوف والشعب' : gradeOnly ? 'اختر الصف' : 'اختر الصف والشعبة')}</option>
    {rows.map((row) => <option key={row.id} value={row.id}>{sectionChoiceLabel(row, rows, { showYear })}</option>)}
  </select></label>
}
