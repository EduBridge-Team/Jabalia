// صفحة تسجيل الدخول — مدير المدرسة والمعلمون فقط
import { useEffect, useMemo, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { login } from '../../api'
import { dashboardFor } from '../../roleRoutes'
import { LoginCard, LoginVisual } from './LoginSections'

export default function LoginPage() {
  const navigate = useNavigate()
  const location = useLocation()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState(null)
  const [loading, setLoading] = useState(false)

  const successMsg = useMemo(() => location.state?.message || '', [location.state])

  useEffect(() => {
    const root = document.documentElement
    const body = document.body
    root.classList.add('auth-page-active')
    body.classList.add('auth-page-active')
    return () => {
      root.classList.remove('auth-page-active')
      body.classList.remove('auth-page-active')
    }
  }, [])

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError(null)
    setLoading(true)
    try {
      const u = await login(email.trim(), password)
      navigate(u.must_change_password ? '/profile?change-password=1' : dashboardFor(u))
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="center-page auth-page auth-page-login">
      <div className="auth-split">
        <LoginVisual />
        <LoginCard
          email={email}
          error={error}
          loading={loading}
          onEmailChange={setEmail}
          onPasswordChange={setPassword}
          onSubmit={handleSubmit}
          password={password}
          successIsError={false}
          successMsg={successMsg}
        />
      </div>
    </div>
  )
}
