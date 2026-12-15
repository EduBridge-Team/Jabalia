import HashNavigation from './components/HashNavigation'
import TopBar from './components/TopBar/TopBar'
import AppRoutes from './AppRoutes'
import { VerificationProvider } from './verification'
import './role-portal.css'

export default function App() {
  return <VerificationProvider><VerifiedApp /></VerificationProvider>
}

// Jabalia has no Noor assistant and no voice commands (see docs/adr/0002).
function VerifiedApp() {
  return (
    <div>
      <TopBar />
      <HashNavigation />
      <AppRoutes />
    </div>
  )
}
