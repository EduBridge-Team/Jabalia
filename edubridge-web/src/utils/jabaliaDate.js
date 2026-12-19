// The school operates in Asia/Hebron time regardless of the device clock zone.
export function hebronToday(now = new Date()) {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Hebron', year: 'numeric', month: '2-digit', day: '2-digit', weekday: 'short',
  }).formatToParts(now)
  const get = (type) => parts.find((part) => part.type === type)?.value
  return { date: `${get('year')}-${get('month')}-${get('day')}`, weekday: get('weekday') }
}
