import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { acceptInstitutionTeacherInvitation } from '../../api'
import { completeInstitutionTeacherInvitation } from '../../api/institutions'

export default function TeacherInvitationPage() {
  const [params] = useSearchParams()
  const token = params.get('token') || ''
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)
  const [name, setName] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')

  async function complete() {
    if (!token || busy) return
    setBusy(true)
    setError('')
    try {
      const result = await completeInstitutionTeacherInvitation({
        token, name: name.trim(), password, password_confirmation: confirmation,
      })
      setMessage(result.message || 'تم إنشاء الحساب. يمكنك تسجيل الدخول الآن.')
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }

  async function accept() {
    if (!token || busy) return
    setBusy(true)
    setError('')
    try {
      const result = await acceptInstitutionTeacherInvitation(token)
      setMessage(result.message || 'تم قبول الدعوة')
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }

  return <main className="container" dir="rtl">
    <section className="institution-panel">
      <h1>دعوة للانضمام كمعلم</h1>
      <p>أكمل إنشاء حساب المعلم من الدعوة المرسلة إلى بريدك الإلكتروني، أو اقبل الدعوة بحساب معلم موجود بنفس البريد.</p>
      {error && <div className="state error" role="alert">{error}</div>}
      {message && <div className="state success" role="status">{message}</div>}
      {!token && <div className="state error">رابط الدعوة غير مكتمل.</div>}
      {!message && token && <>
        <h2>إنشاء حساب معلم جديد</h2>
        <form className="institution-school-form" onSubmit={(event) => { event.preventDefault(); complete() }}>
          <label>الاسم الكامل<input required minLength={2} maxLength={150} value={name} onChange={(event) => setName(event.target.value)} /></label>
          <label>كلمة المرور<input type="password" required minLength={10} maxLength={128} autoComplete="new-password" value={password} onChange={(event) => setPassword(event.target.value)} /></label>
          <label>تأكيد كلمة المرور<input type="password" required minLength={10} maxLength={128} autoComplete="new-password" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} /></label>
          <button className="btn" type="submit" disabled={busy || password !== confirmation}>{busy ? 'جارِ إنشاء الحساب…' : 'إنشاء حساب المعلم'}</button>
        </form>
        <button className="btn outline" type="button" disabled={busy} onClick={accept}>لدي حساب معلم بالفعل، قبول الدعوة</button>
      </>}
      <p><Link to="/login">الانتقال إلى تسجيل الدخول</Link></p>
    </section>
  </main>
}
