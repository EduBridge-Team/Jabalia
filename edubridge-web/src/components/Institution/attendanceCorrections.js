export function changedConfirmedMarks(rows) {
  return rows.filter((row) => row.confirmed && row.previous_status && row.previous_status !== row.status)
    .map(({ child_id, previous_status, status }) => ({ child_id, previous_status, status }))
}
