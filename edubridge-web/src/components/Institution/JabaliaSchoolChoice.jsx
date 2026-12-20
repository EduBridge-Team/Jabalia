export default function JabaliaSchoolChoice({ schools, value, onChange, disabled = false, loaded = false, idKey = 'id', nameKey = 'name', label = 'المدرسة' }) {
  const school = schools.length === 1 && String(schools[0][idKey]) === String(value) ? schools[0] : null
  if (school) return <p className="jabalia-fixed-choice"><span>{label}: </span><strong>{school[nameKey]}</strong></p>
  if (!schools.length) return loaded ? <p className="state" role="status">لا توجد مدرسة متاحة.</p> : null
  return <label>{label}
    <select aria-label={label} value={value || ''} disabled={disabled} onChange={onChange}>
      <option value="">اختر المدرسة</option>
      {schools.map((item) => <option key={item[idKey]} value={item[idKey]}>{item[nameKey]}</option>)}
    </select>
  </label>
}
