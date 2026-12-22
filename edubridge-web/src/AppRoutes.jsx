import { lazy, Suspense } from 'react'
import RouteLoadBoundary from './components/RouteLoadBoundary'
import { Navigate, Route, Routes, useLocation } from 'react-router-dom'
import { getToken, getUser } from './api'
import { dashboardFor } from './roleRoutes'
import { CHILD_ROLES, CONSULTATION_ROLES, STAFF_SEARCH_ROLES, isPortalPathForRole } from './portalRoutes'
import RolePortalLayout from './layouts/RolePortalLayout'
import HomePage from './pages/Public/HomePage'
import { useVerification, VerificationRequired } from './verification'
import { canOpenUnverifiedPath } from './verificationPolicy'

import './styles/routes.css'

const StudentDashboard = lazy(() => import('./pages/Dashboards/StudentDashboard'))
const SchoolWorkspacePage = lazy(() => import('./pages/Dashboards/SchoolWorkspacePage'))
const SchoolInvitationPage = lazy(() => import('./pages/Dashboards/SchoolInvitationPage'))
const LoginPage = lazy(() => import('./pages/Auth/LoginPage'))
const SchoolAccountSetupPage = lazy(() => import('./pages/Auth/SchoolAccountSetupPage'))
const ForgotPasswordPage = lazy(() => import('./pages/Auth/ForgotPasswordPage'))
const ResetPasswordPage = lazy(() => import('./pages/Auth/ResetPasswordPage'))
const ChildrenPage = lazy(() => import('./pages/Children/ChildrenPage'))
const ChildLessonsPage = lazy(() => import('./pages/Children/ChildLessonsPage'))
const ChildProgressPage = lazy(() => import('./pages/Children/ChildProgressPage'))
const LessonsPage = lazy(() => import('./pages/Learning/LessonsPage'))
const AdminPage = lazy(() => import('./pages/Dashboards/Admin/AdminPage'))
const TeacherDashboard = lazy(() => import('./pages/Dashboards/Teacher/TeacherDashboard'))
const SpecialistDashboard = lazy(() => import('./pages/Dashboards/SpecialistDashboard'))
const ParentDashboard = lazy(() => import('./pages/Dashboards/Parent/ParentDashboard'))
const ChildDetailsPage = lazy(() => import('./pages/Children/ChildDetailsPage'))
const ChildFormPage = lazy(() => import('./pages/Children/ChildFormPage'))
const NotificationsPage = lazy(() => import('./pages/Communication/NotificationsPage'))
const SearchPage = lazy(() => import('./pages/Account/SearchPage'))
const VerifyIdentityPage = lazy(() => import('./pages/Account/VerifyIdentityPage'))
const ProfilePage = lazy(() => import('./pages/Account/ProfilePage'))
const VerificationsPage = lazy(() => import('./pages/Account/VerificationsPage'))
const SupportPage = lazy(() => import('./pages/Support/SupportPage'))
const MinistryPage = lazy(() => import('./pages/Dashboards/MinistryPage'))
const ConsultationsPage = lazy(() => import('./pages/Support/ConsultationsPage'))
const EducationalGamesPage = lazy(() => import('./pages/Children/EducationalGamesPage'))
const AccessibilityPage = lazy(() => import('./pages/Children/AccessibilityPage'))
const AccessibilityOverviewPage = lazy(() => import('./pages/Children/AccessibilityOverviewPage'))
const ConversationsPage = lazy(() => import('./pages/Communication/ConversationsPage'))
const InstitutionDashboard = lazy(() => import('./pages/Dashboards/InstitutionDashboard'))
const InstitutionSchoolsPage = lazy(() => import('./pages/Dashboards/InstitutionSchoolsPage'))
const InstitutionAcademicPage = lazy(() => import('./pages/Dashboards/InstitutionAcademicPage'))
const TeacherTimetablePage = lazy(() => import('./pages/Dashboards/Teacher/TeacherTimetablePage'))
const TeacherTeachingSubmissionsPage = lazy(() => import('./pages/Dashboards/Teacher/TeacherTeachingSubmissionsPage'))
const InstitutionTeachingSubmissionsPage = lazy(() => import('./pages/Dashboards/InstitutionTeachingSubmissionsPage'))
const JabaliaArchivePage = lazy(() => import('./pages/Dashboards/JabaliaArchivePage'))
const JabaliaGradebookPage = lazy(() => import('./pages/Dashboards/JabaliaGradebookPage'))
const JabaliaExamSchedulePage = lazy(() => import('./pages/Dashboards/JabaliaExamSchedulePage'))
const TeacherBehaviorReportsPage = lazy(() => import('./pages/Dashboards/Teacher/TeacherBehaviorReportsPage'))
const InstitutionBehaviorReportsPage = lazy(() => import('./pages/Dashboards/InstitutionBehaviorReportsPage'))
const InstitutionHealthNotesPage = lazy(() => import('./pages/Dashboards/InstitutionHealthNotesPage'))
const InstitutionTeachersPage = lazy(() => import('./pages/Dashboards/InstitutionTeachersPage'))
const InstitutionStudentsPage = lazy(() => import('./pages/Dashboards/InstitutionStudentsPage'))
const InstitutionAttendancePage = lazy(() => import('./pages/Dashboards/InstitutionAttendancePage'))
const InstitutionTimetablePage = lazy(() => import('./pages/Dashboards/InstitutionTimetablePage'))
const InstitutionSubstitutionsPage = lazy(() => import('./pages/Dashboards/InstitutionSubstitutionsPage'))
const InstitutionReportsPage = lazy(() => import('./pages/Dashboards/InstitutionReportsPage'))
const TeacherInvitationPage = lazy(() => import('./pages/Dashboards/TeacherInvitationPage'))
const HomeworkPage = lazy(() => import('./pages/Learning/HomeworkPage'))
const WeeklyReportsPage = lazy(() => import('./pages/Learning/WeeklyReportsPage'))
const LearningSupportPage = lazy(() => import('./pages/Support/LearningSupportPage'))
const CareTeamPage = lazy(() => import('./pages/Support/CareTeamPage'))
const CaseDiscussionsPage = lazy(() => import('./pages/Support/CaseDiscussionsPage'))
const SpecialistWorkflowPage = lazy(() => import('./pages/Support/SpecialistWorkflowPage'))
const ParentLessonsPage = lazy(() => import('./pages/Learning/ParentLessonsPage'))

const LessonEditorPage = lazy(() => import('./pages/Learning/LessonEditorPage'))

function Protected({ children }) {
  const location = useLocation()
  const { verified: identityVerified } = useVerification()
  const verified = identityVerified || ['parent', 'student'].includes(getUser()?.role)
  if (!getToken()) return <Navigate to="/login" replace />
  if (!verified && !canOpenUnverifiedPath(location.pathname)) return <VerificationRequired />
  return children
}

function RoleProtected({ roles, children }) {
  if (!getToken()) return <Navigate to="/login" replace />
  const user = getUser()
  if (!user || !roles.includes(user.role)) return <Navigate to={dashboardFor(user)} replace />
  return <Protected>{children}</Protected>
}

function DashboardRedirect() {
  if (!getToken()) return <Navigate to="/login" replace />
  return <Navigate to={dashboardFor(getUser())} replace />
}

// Jabalia (docs/adr/0001): pages removed from each role's portal redirect to
// its home. The API enforces the same boundaries; this only keeps the UI tidy.
const JABALIA_BLOCKED_FEATURES = {
  teacher: new Set(['school', 'schools', 'lessons', 'homeworks', 'parent-lessons', 'support', 'director']),
  institution: new Set(['school', 'schools', 'lessons', 'homeworks', 'parent-lessons', 'support', 'teacher-timetable']),
}

function JabaliaFeatureGuard({ feature, children }) {
  const user = getUser()
  if (JABALIA_BLOCKED_FEATURES[user?.role]?.has(feature)) {
    return <Navigate to={dashboardFor(user)} replace />
  }
  return children
}

function HomeRedirect() {
  if (!getToken()) return <HomePage />
  return <Navigate to={dashboardFor(getUser())} replace />
}

function GuestOnly({ children }) {
  if (getToken()) return <Navigate to={dashboardFor(getUser())} replace />
  return children
}

function Page({ children }) {
  const { verified: identityVerified } = useVerification()
  const verified = identityVerified || ['parent', 'student'].includes(getUser()?.role)
  const user = getUser()
  const location = useLocation()
  const useRoleShell = verified && Boolean(user?.role)
    && isPortalPathForRole(location.pathname, user.role)

  if (useRoleShell) return <RolePortalLayout>{children}</RolePortalLayout>
  return <main className="container">{children}</main>
}

function RolePage({ roles, children }) {
  return <RoleProtected roles={roles}><Page>{children}</Page></RoleProtected>
}

export default function AppRoutes() {
  const location = useLocation()
  return (
    <RouteLoadBoundary key={location.pathname}>
      <Suspense fallback={<main className="container route-load-state" role="status" aria-live="polite" dir="rtl">جارِ تحميل الصفحة…</main>}>
        <Routes>
          <Route path="/school" element={<JabaliaFeatureGuard feature="school"><Protected><Page><SchoolWorkspacePage /></Page></Protected></JabaliaFeatureGuard>} />
          <Route path="/school/invitation" element={<Page><SchoolInvitationPage /></Page>} />
          <Route path="/school-account/setup" element={<Page><SchoolAccountSetupPage /></Page>} />
          <Route path="/login" element={<GuestOnly><LoginPage /></GuestOnly>} />
          {/* Accounts are provisioned by the school director only; public sign-up does not exist. */}
          <Route path="/register" element={<Navigate to="/login" replace />} />
          <Route path="/forgot-password" element={<GuestOnly><ForgotPasswordPage /></GuestOnly>} />
          <Route path="/reset-password" element={<GuestOnly><ResetPasswordPage /></GuestOnly>} />
          <Route path="/dashboard" element={<DashboardRedirect />} />
          <Route path="/about" element={<Navigate to="/" replace />} />
          <Route path="/" element={<HomeRedirect />} />

          <Route path="/student" element={<RolePage roles={['student']}><StudentDashboard /></RolePage>} />
          <Route path="/parent" element={<RolePage roles={['parent']}><ParentDashboard /></RolePage>} />
          <Route path="/teacher/invitation" element={<TeacherInvitationPage />} />
          <Route path="/teacher" element={<RolePage roles={['teacher']}><TeacherDashboard /></RolePage>} />
          <Route path="/teacher/teaching-submissions" element={<RolePage roles={['teacher']}><TeacherTeachingSubmissionsPage /></RolePage>} />
          <Route path="/teacher/gradebook" element={<RolePage roles={['teacher']}><JabaliaGradebookPage mode="teacher" /></RolePage>} />
          <Route path="/teacher/homeroom-marks" element={<RolePage roles={['teacher']}><JabaliaGradebookPage mode="homeroom" /></RolePage>} />
          <Route path="/teacher/behavior-reports" element={<RolePage roles={['teacher']}><TeacherBehaviorReportsPage /></RolePage>} />
          <Route path="/teacher/timetable" element={<JabaliaFeatureGuard feature="teacher-timetable"><RolePage roles={['teacher']}><TeacherTimetablePage /></RolePage></JabaliaFeatureGuard>} />
          <Route path="/specialist" element={<RolePage roles={['specialist']}><SpecialistDashboard /></RolePage>} />
          <Route path="/admin" element={<RolePage roles={['admin']}><AdminPage /></RolePage>} />
          <Route path="/institution" element={<RolePage roles={['institution']}><InstitutionDashboard /></RolePage>} />
          <Route path="/institution/schools" element={<JabaliaFeatureGuard feature="schools"><RolePage roles={['institution']}><InstitutionSchoolsPage /></RolePage></JabaliaFeatureGuard>} />
          <Route path="/institution/academic" element={<RolePage roles={['institution']}><InstitutionAcademicPage /></RolePage>} />
          <Route path="/institution/settings" element={<RolePage roles={['institution']}><InstitutionAcademicPage settings /></RolePage>} />
          <Route path="/institution/archive" element={<RolePage roles={['institution']}><JabaliaArchivePage /></RolePage>} />
          <Route path="/institution/exams" element={<RolePage roles={['institution']}><JabaliaExamSchedulePage /></RolePage>} />
          <Route path="/institution/marks" element={<RolePage roles={['institution']}><JabaliaGradebookPage mode="director" /></RolePage>} />
          <Route path="/institution/behavior-reports" element={<RolePage roles={['institution']}><InstitutionBehaviorReportsPage /></RolePage>} />
          <Route path="/institution/health-notes" element={<RolePage roles={['institution']}><InstitutionHealthNotesPage /></RolePage>} />
          <Route path="/institution/reports" element={<RolePage roles={['institution']}><InstitutionReportsPage /></RolePage>} />
          <Route path="/institution/substitutions" element={<RolePage roles={['institution']}><InstitutionSubstitutionsPage /></RolePage>} />
          <Route path="/institution/teaching-submissions" element={<RolePage roles={['institution']}><InstitutionTeachingSubmissionsPage /></RolePage>} />
          <Route path="/institution/timetable" element={<RolePage roles={['institution']}><InstitutionTimetablePage /></RolePage>} />
          <Route path="/institution/attendance" element={<RolePage roles={['institution']}><InstitutionAttendancePage /></RolePage>} />
          <Route path="/institution/students" element={<RolePage roles={['institution']}><InstitutionStudentsPage /></RolePage>} />
          <Route path="/institution/teachers" element={<RolePage roles={['institution']}><InstitutionTeachersPage /></RolePage>} />
          <Route path="/ministry" element={<RolePage roles={['ministry']}><MinistryPage /></RolePage>} />

          <Route path="/notifications" element={<Protected><Page><NotificationsPage /></Page></Protected>} />
          <Route path="/conversations" element={<Protected><Page><ConversationsPage /></Page></Protected>} />
          <Route path="/lessons/new" element={<JabaliaFeatureGuard feature="lessons"><RolePage roles={['teacher', 'specialist', 'admin']}><LessonEditorPage /></RolePage></JabaliaFeatureGuard>} />
          <Route path="/lessons" element={<JabaliaFeatureGuard feature="lessons"><Protected><Page><LessonsPage /></Page></Protected></JabaliaFeatureGuard>} />
          <Route path="/verify" element={<Protected><Page><VerifyIdentityPage /></Page></Protected>} />
          <Route path="/profile" element={<Protected><Page><ProfilePage /></Page></Protected>} />
          <Route path="/support" element={<JabaliaFeatureGuard feature="support"><Protected><Page><SupportPage /></Page></Protected></JabaliaFeatureGuard>} />

          <Route path="/children" element={<RolePage roles={CHILD_ROLES}><ChildrenPage /></RolePage>} />
          <Route path="/children/new" element={<RolePage roles={['parent']}><ChildFormPage /></RolePage>} />
          <Route path="/children/:childId" element={<RolePage roles={CHILD_ROLES}><ChildDetailsPage /></RolePage>} />
          <Route path="/children/:childId/edit" element={<RolePage roles={CHILD_ROLES}><ChildFormPage /></RolePage>} />
          <Route path="/children/:childId/lessons" element={<JabaliaFeatureGuard feature="lessons"><RolePage roles={CHILD_ROLES}><ChildLessonsPage /></RolePage></JabaliaFeatureGuard>} />
          <Route path="/children/:childId/progress" element={<RolePage roles={CHILD_ROLES}><ChildProgressPage /></RolePage>} />
          <Route path="/children/:childId/games" element={<RolePage roles={CHILD_ROLES}><EducationalGamesPage /></RolePage>} />
          <Route path="/children/:childId/accessibility" element={<RolePage roles={['specialist']}><AccessibilityPage /></RolePage>} />
          <Route path="/accessibility" element={<RolePage roles={['specialist']}><AccessibilityOverviewPage /></RolePage>} />

          <Route path="/search" element={<RolePage roles={STAFF_SEARCH_ROLES}><SearchPage /></RolePage>} />
          <Route path="/consultations" element={<RolePage roles={CONSULTATION_ROLES}><ConsultationsPage /></RolePage>} />
          <Route path="/homeworks" element={<JabaliaFeatureGuard feature="homeworks"><RolePage roles={['parent','teacher','specialist','admin']}><HomeworkPage /></RolePage></JabaliaFeatureGuard>} />
          <Route path="/weekly-reports" element={<RolePage roles={['parent','teacher','specialist','admin']}><WeeklyReportsPage /></RolePage>} />
          <Route path="/learning-support" element={<RolePage roles={['parent','specialist','admin']}><LearningSupportPage /></RolePage>} />
          <Route path="/care-team" element={<RolePage roles={['parent','teacher','specialist','admin']}><CareTeamPage /></RolePage>} />
          <Route path="/case-discussions" element={<RolePage roles={['teacher','specialist','admin']}><CaseDiscussionsPage /></RolePage>} />
          <Route path="/specialist-workflow" element={<RolePage roles={['specialist','admin']}><SpecialistWorkflowPage /></RolePage>} />
          <Route path="/parent-lessons" element={<JabaliaFeatureGuard feature="parent-lessons"><RolePage roles={CHILD_ROLES}><ParentLessonsPage /></RolePage></JabaliaFeatureGuard>} />
          <Route path="/admin/verifications" element={<RolePage roles={['admin']}><VerificationsPage /></RolePage>} />

          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </Suspense>
    </RouteLoadBoundary>
  )
}
