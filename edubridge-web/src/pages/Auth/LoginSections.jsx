import AuthVisual from './AuthVisual'
import PasswordField from './PasswordField'
import { useInstitution } from '../../institutionContext'

const JABALIA_LOGO = '/jabalia-logo.webp'
const DEFAULT_DISPLAY_NAME = 'جمعية جباليا للتأهيل'

export function LoginVisual() {
  return <AuthVisual />
}

// Jabalia sign-in: only the school director and teachers have accounts, and
// every account is provisioned by the director. The card therefore offers no
// registration, social sign-in, sample identifiers or self-service hints.
export function LoginCard({
  email,
  error,
  loading,
  onEmailChange,
  onPasswordChange,
  onSubmit,
  password,
  successIsError,
  successMsg,
}) {
  const { institution } = useInstitution()
  const displayName = institution?.settings?.display_name || institution?.name || DEFAULT_DISPLAY_NAME
  const loginTitle = institution?.settings?.login_title || 'تسجيل الدخول'
  const institutionLogo = institution?.logo_url || JABALIA_LOGO

  return (
    <div className="auth-card auth-card-branded institution-login-card" dir="rtl">
      <div className="institution-brand-badge" aria-label={`بوابة ${displayName}`}>
        <div className="institution-brand-badge-text">
          <strong>{displayName}</strong>
          <span>بوابة المدرسة</span>
        </div>
        <div className="institution-platform-mark">
          <img className="institution-brand-badge-logo" src={institutionLogo} alt={`شعار ${displayName}`} />
        </div>
      </div>
      <h1 className="auth-welcome-title">{loginTitle}</h1>
      <p className="auth-welcome-copy">الدخول متاح لمدير المدرسة والمعلمين.</p>

      {successMsg && (
        <div className={successIsError ? 'error-box' : 'success-box'} role={successIsError ? 'alert' : 'status'}>
          {successMsg}
        </div>
      )}

      <form className="auth-login-form" onSubmit={onSubmit}>
        <div className="auth-field">
          <label htmlFor="email">البريد الإلكتروني</label>
          <input
            id="email"
            type="email"
            dir="ltr"
            value={email}
            onChange={(e) => onEmailChange(e.target.value)}
            required
            autoComplete="username"
            inputMode="email"
          />
        </div>

        <div className="auth-field">
          <label htmlFor="password">كلمة المرور</label>
          <PasswordField
            id="password"
            value={password}
            onChange={(e) => onPasswordChange(e.target.value)}
            required
            autoComplete="current-password"
          />
        </div>

        {error && <div className="error-box" role="alert">{error}</div>}

        <button className="btn full" type="submit" disabled={loading}>
          {loading ? 'جارِ الدخول...' : 'تسجيل الدخول'}
        </button>
      </form>

      <p className="institution-login-note">
        لا يمكن إنشاء حساب من هذه الصفحة. لإنشاء حساب معلم أو استعادة كلمة المرور تواصل مع مدير المدرسة.
      </p>
    </div>
  )
}
