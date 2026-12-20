import { useSchoolResource } from '../School/useSchoolResource'

export function useBehaviorRequest(path) {
  // Error text for these private records stays generic; never echo a server body.
  const result = useSchoolResource(path)
  return { ...result, error: result.error ? 'تعذّر تحميل البيانات. حاول مرة أخرى.' : '' }
}

export function BehaviorStatus({ resource, loadingLabel }) {
  if (resource.loading) return <p role="status">{loadingLabel}</p>
  if (!resource.error) return null
  return <div className="behavior-error">
    <p role="alert">{resource.error}</p>
    <button type="button" className="btn outline" onClick={resource.reload}>إعادة المحاولة</button>
  </div>
}

export function BehaviorClassChoice({ rows, name, value, onChange, placeholder, required = false }) {
  const counts = new Map()
  for (const row of rows) {
    const key = `${row.school_name || ''}/${row.year_name || ''}/${row.grade_name}`
    counts.set(key, (counts.get(key) || 0) + 1)
  }
  const multipleSchools = new Set(rows.map(row => row.school_name).filter(Boolean)).size > 1
  const multipleYears = new Set(rows.map(row => row.year_name).filter(Boolean)).size > 1
  function label(row) {
    const key = `${row.school_name || ''}/${row.year_name || ''}/${row.grade_name}`
    return [row.grade_name, counts.get(key) > 1 && row.section_name,
      multipleYears && row.year_name, multipleSchools && row.school_name].filter(Boolean).join(' / ')
  }
  return <label>{name}<select aria-label={name} value={value} required={required} onChange={event => onChange(event.target.value)}>
    <option value="">{placeholder}</option>
    {rows.map(row => <option value={row.section_id} key={row.section_id}>{label(row)}</option>)}
  </select></label>
}


export function studentOptionLabel(row, rows, nameKey, idKey) {
  const name = row[nameKey]
  const duplicate = rows.some(other => other[idKey] !== row[idKey] && other[nameKey] === name)
  return duplicate ? `${name} (رقم السجل ${row[idKey]})` : name
}
