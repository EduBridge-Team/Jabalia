import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import {
  ArrowLeft,
  BookOpen,
  Building2,
  IdCard,
  LifeBuoy,
  MessageCircle,
  School,
  Users,
  Search,
} from 'lucide-react'
import { getUser, fetchInstitutionManagementReport } from '../../api'
import { useInstitution } from '../../institutionContext'

const QUICK_ACTIONS = [
  { Icon: BookOpen, title: 'التقارير والإحصائيات', text: 'مؤشرات المدارس والطلاب والمعلمين والحضور الفعلية', to: '/institution/reports' },
  { Icon: Users, title: 'غياب المعلمين والبدائل', text: 'متابعة غياب المعلمين وتغطية الحصص بمعلمين بدلاء', to: '/institution/substitutions' },
  { Icon: BookOpen, title: 'الجدول المدرسي', text: 'إدارة الحصص الأسبوعية وتوزيعها على المعلمين والشعب', to: '/institution/timetable' },
  { Icon: BookOpen, title: 'الحضور والغياب', text: 'تسجيل حضور الطلاب يوميًا وعرض التقارير', to: '/institution/attendance' },
  { Icon: Users, title: 'إدارة الطلاب', text: 'تسجيل الطلاب الموجودين في المؤسسة داخل الشعب الدراسية', to: '/institution/students' },
  { Icon: Users, title: 'إدارة المعلمين', text: 'عرض المعلمين وربطهم بالمواد والشعب', to: '/institution/teachers' },
  { Icon: School, title: 'إدارة المدارس', text: 'إدخال المدرسة الرسمية ومراجعة جاهزية الهيكل والحضور والجدول والمناهج', to: '/institution/schools' },
  { Icon: Search, title: 'البحث عن طالب', text: 'البحث في الملفات المسموح بعرضها باستخدام رقم الهوية', to: '/search' },
  { Icon: BookOpen, title: 'مكتبة الدروس', text: 'استعراض المحتوى التعليمي المتاح في المنصة', to: '/lessons' },
  { Icon: MessageCircle, title: 'المحادثات', text: 'التواصل مع الجهات والمستخدمين المتاحين لك', to: '/conversations' },
  { Icon: IdCard, title: 'توثيق الحساب', text: 'عرض حالة توثيق حساب المؤسسة واستكمال البيانات', to: '/verify' },
  { Icon: LifeBuoy, title: 'الدعم', text: 'إرسال استفسار أو طلب مساعدة إلى إدارة المنصة', to: '/support' },
]

export default function InstitutionDashboard() {
  const navigate = useNavigate()
  const user = getUser()
  const { slug, loading: institutionLoading } = useInstitution()
  const isJabalia = slug === 'jabalia'
  const [summary, setSummary] = useState(null)
  const [summaryLoading, setSummaryLoading] = useState(false)
  const [summaryError, setSummaryError] = useState('')

  useEffect(() => {
    if (!slug) return undefined
    let active = true
    setSummaryLoading(true)
    setSummaryError('')
    fetchInstitutionManagementReport(slug)
      .then((data) => { if (active) setSummary(data?.summary || null) })
      .catch((error) => { if (active) setSummaryError(error.message || 'تعذر تحميل مؤشرات المؤسسة') })
      .finally(() => { if (active) setSummaryLoading(false) })
    return () => { active = false }
  }, [slug])
  const actions = isJabalia ? QUICK_ACTIONS.filter(({ to }) => !['/institution/schools', '/lessons', '/support'].includes(to)) : QUICK_ACTIONS

  return (
    <div className="role-page role-institution">
      <main className="container container-wide role-dashboard institution-dashboard-v2">
        <section className="role-hero">
          <div className="role-hero-copy">
            <span className="role-eyebrow"><Building2 size={17} /> لوحة المؤسسة التعليمية</span>
            <h1>أهلاً، {user?.name || 'المؤسسة التعليمية'}</h1>
            <p>{isJabalia ? 'إدارة المدرسة ومتابعة المعلمين والطلاب والحضور من لوحة واحدة.' : 'استخدم الأدوات المتاحة للمؤسسة للوصول إلى المحتوى، البحث والتواصل.'}</p>
            <div className="role-hero-actions">
              {!isJabalia && <button className="btn" onClick={() => navigate('/institution/schools')}><School size={17} /> إدارة المدارس</button>}
              <button className="btn outline" onClick={() => navigate('/conversations')}><MessageCircle size={17} /> المحادثات</button>
            </div>
          </div>
          <div className="role-hero-mark" aria-hidden="true"><Building2 size={68} /></div>
        </section>

        {isJabalia && (
          <section className="institution-panel">
            <div className="section-heading compact">
              <div>
                <h2>ملخص المدرسة</h2>
                <p>أرقام مباشرة من سجلات المؤسسة، وليست قيماً تقديرية.</p>
              </div>
              <button className="btn outline" type="button" disabled={summaryLoading || institutionLoading} onClick={() => {
                if (!slug) return
                setSummaryLoading(true)
                fetchInstitutionManagementReport(slug)
                  .then((data) => setSummary(data?.summary || null))
                  .catch((error) => setSummaryError(error.message || 'تعذر تحديث المؤشرات'))
                  .finally(() => setSummaryLoading(false))
              }}>تحديث</button>
            </div>
            {summaryLoading && <p role="status">جارِ تحميل الإحصائيات…</p>}
            {summaryError && <p className="state error" role="alert">{summaryError}</p>}
            {!summaryLoading && summary && (
              <div className="academic-setup-summary">
                <span>المعلمون النشطون: <b>{summary.active_teachers ?? '—'}</b></span>
                <span>ملفات الطلاب: <b>{summary.student_files ?? '—'}</b></span>
                <span>التسجيلات النشطة: <b>{summary.active_enrollments ?? '—'}</b></span>
                <span>جلسات الحضور: <b>{summary.attendance_sessions ?? '—'}</b></span>
              </div>
            )}
            {!summaryLoading && !summary && !summaryError && <p>لا توجد مؤشرات متاحة حالياً.</p>}
          </section>
        )}

        <section className="institution-panel">
          <div className="section-heading compact">
            <div>
              <h2>{isJabalia ? 'اختصارات الإدارة' : 'أدوات المؤسسة'}</h2>
              <p>الوصول السريع إلى المهام اليومية المسموح بها.</p>
            </div>
          </div>
          <div className="institution-actions">
            {actions.map(({ Icon, title, text, to }) => (
              <button key={title} onClick={() => navigate(to)}>
                <span><Icon /></span>
                <span><b>{title}</b><small>{text}</small></span>
                <ArrowLeft size={18} />
              </button>
            ))}
          </div>
        </section>

        <section className="institution-panel activity-panel">
          <div className="section-heading compact">
            <div>
              <h2>بيانات المؤسسة</h2>
              <p>لن نعرض أعداد أعضاء أو حالات أو جلسات قبل ربطها بمؤسسة محددة في قاعدة البيانات.</p>
            </div>
          </div>
          <div className="state">
            استخدم «إدارة المدارس» لإدخال بيانات مدرسة التجربة الرسمية ومتابعة جاهزية تشغيلها.
          </div>
        </section>
      </main>
    </div>
  )
}
