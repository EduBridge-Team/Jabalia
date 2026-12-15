import { useNavigate } from 'react-router-dom'
import {
  Accessibility,
  ArrowLeft,
  BookOpen,
  CalendarCheck,
  Clock3,
  GraduationCap,
  Hand,
  Heart,
  LogIn,
  School,
  Users,
} from 'lucide-react'
import { getToken, getUser } from '../../api'
import Footer from '../../components/Footer'
import BrandLogo from '../../components/BrandLogo/BrandLogo'
import { dashboardFor } from '../../roleRoutes'
import { useInstitution } from '../../institutionContext'
import '../../homepage-reference.css'

const JABALIA_LOGO = '/jabalia-logo.webp'

const INSTITUTION_FEATURES = [
  {
    Icon: School,
    title: 'إدارة المدرسة',
    text: 'إدارة الهيكل الأكاديمي والصفوف والشعب من بوابة مؤسسية موحّدة.',
  },
  {
    Icon: CalendarCheck,
    title: 'الحضور والغياب',
    text: 'تسجيل الحضور اليومي ومتابعة الحالات بوضوح وسرعة.',
  },
  {
    Icon: Clock3,
    title: 'الجدول المدرسي',
    text: 'تنظيم الحصص والغيابات والبدائل ضمن جدول مركزي.',
  },
  {
    Icon: Users,
    title: 'المعلمون والطلاب',
    text: 'حسابات المعلمين يديرها مدير المدرسة، مع ملفات الطلاب وتوزيعهم على الشعب.',
  },
  {
    Icon: BookOpen,
    title: 'التقارير والمتابعة',
    text: 'تقارير الحضور والمتابعة اليومية من بيانات المدرسة الفعلية.',
  },
  {
    Icon: Hand,
    title: 'التعليم البصري ولغة الإشارة',
    text: 'تجربة مصممة لتقريب المحتوى من الطلبة الصم ودعم التواصل البصري.',
  },
]

function InstitutionHome({ institution, loggedIn, navigate, user }) {
  const displayName = institution?.settings?.display_name || institution?.name || 'جمعية جباليا للتأهيل'
  const loginTitle = institution?.settings?.login_title || 'النظام الإلكتروني الذكي لإدارة المدرسة والتعليم البصري'
  const loginSubtitle = institution?.settings?.login_subtitle || 'بدعم من منصة EduBridge'
  const institutionLogo = institution?.logo_url || JABALIA_LOGO

  return (
    <div className="institution-home" dir="rtl">
      <section className="institution-home-hero">
        <div className="institution-home-copy">
          <span className="institution-home-kicker"><GraduationCap size={18} /> بوابة تعليمية مؤسسية</span>
          <div className="institution-home-identity">
            <div className="institution-home-logo-wrap">
              {institutionLogo ? (
                <img src={institutionLogo} alt={`شعار ${displayName}`} />
              ) : (
                <div className="institution-home-logo-fallback" aria-hidden="true"><School size={34} /></div>
              )}
            </div>
            <div>
              <p className="institution-home-org-name">{displayName}</p>
              <div className="institution-home-powered"><BrandLogo /> <span>{loginSubtitle}</span></div>
            </div>
          </div>

          <h1>{loginTitle}</h1>
          <p className="institution-home-lead">
            منصة موحّدة لإدارة المدرسة ودعم التعليم البصري، تجمع الإدارة والمعلمين والطلبة والأسرة في تجربة أكثر وضوحاً وتنظيماً.
          </p>

          <div className="institution-home-actions">
            <button className="btn hero-primary" onClick={() => navigate(loggedIn ? dashboardFor(user) : '/login')}>
              <LogIn size={18} /> {loggedIn ? 'الانتقال إلى لوحتي' : 'تسجيل الدخول'}
            </button>
            <a className="btn outline" href="#services">استكشف النظام <ArrowLeft size={18} /></a>
          </div>

          <div className="institution-home-trust">
            <span><Users size={17} /> إدارة ومعلمون وأسر</span>
            <span><Accessibility size={17} /> وصول وتعليم بصري</span>
            <span><Heart size={17} /> تجربة تراعي احتياجات الطلبة</span>
          </div>
        </div>

        <div className="institution-home-visual" aria-label={`هوية ${displayName}`}>
          <div className="institution-home-visual-card">
            {institutionLogo ? (
              <img className="institution-home-visual-logo" src={institutionLogo} alt={`شعار ${displayName}`} />
            ) : (
              <div className="institution-home-visual-mark"><School size={52} /></div>
            )}
            <strong>{displayName}</strong>
            <span>Jabalia Rehabilitation Society</span>
            <div className="institution-home-visual-divider" />
            <p>منظومة تعليمية رقمية أكثر تنظيماً ووضوحاً للمدرسة والطلبة.</p>
          </div>
        </div>
      </section>

      <section className="institution-home-section" id="services">
        <div className="institution-home-section-heading">
          <span>نظام المدرسة</span>
          <h2>كل ما تحتاجه المؤسسة في مكان واحد</h2>
          <p>أدوات مترابطة تساعد المدرسة على إدارة اليوم الدراسي وتطوير تجربة التعلم البصري.</p>
        </div>

        <div className="institution-home-grid" id="features">
          {INSTITUTION_FEATURES.map(({ Icon, title, text }) => (
            <article className="institution-home-feature" key={title}>
              <div className="institution-home-feature-icon"><Icon size={24} /></div>
              <h3>{title}</h3>
              <p>{text}</p>
            </article>
          ))}
        </div>
      </section>

      <section className="institution-home-cta">
        <div>
          <span>بوابة خاصة بالمؤسسة</span>
          <h2>ابدأ يومك الدراسي من بوابتك الموحّدة</h2>
          <p>الدخول متاح للحسابات المعتمدة من إدارة المؤسسة.</p>
        </div>
        <button className="btn hero-primary" onClick={() => navigate(loggedIn ? dashboardFor(user) : '/login')}>
          {loggedIn ? 'فتح لوحة التحكم' : 'الدخول إلى النظام'} <ArrowLeft size={18} />
        </button>
      </section>

      <Footer />
    </div>
  )
}

export default function HomePage() {
  const navigate = useNavigate()
  const loggedIn = Boolean(getToken())
  const user = getUser()
  const { institution } = useInstitution()

  // This deployment serves Jabalia only: always render the institution home,
  // even when the institution context request fails or is still loading.
  return <InstitutionHome institution={institution} loggedIn={loggedIn} navigate={navigate} user={user} />
}
