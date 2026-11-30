import { getUser } from './api'
import { resolveInstitutionSlug } from './institutionContext'
import HashNavigation from './components/HashNavigation'
import TopBar from './components/TopBar/TopBar'
import AssistantWidget from './components/Noor/AssistantWidget'
import VoiceCommandWidget from './components/VoiceCommandWidget/VoiceCommandWidget'
import AppRoutes from './AppRoutes'
import { VerificationProvider, useVerification } from './verification'
import './role-portal.css'

export default function App() {
  return <VerificationProvider><VerifiedApp /></VerificationProvider>
}

function VerifiedApp() {
  const { verified: identityVerified } = useVerification()
  const verified = identityVerified || getUser()?.role === 'parent'
  const isJabalia = resolveInstitutionSlug() === 'jabalia'
  return (
    <div>
      <TopBar />
      <HashNavigation />
      <AppRoutes />
      {!isJabalia && verified && <AssistantWidget />}
      {!isJabalia && verified && <VoiceCommandWidget />}
    </div>
  )
}
