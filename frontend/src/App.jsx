import { useEffect, useState } from 'react';
import Navbar from './components/Navbar';
import TextTranslator from './components/TextTranslator';
import DocumentTranslator from './components/DocumentTranslator';
import AdminDashboard from './components/AdminDashboard';
import AuthModal from './components/AuthModal';
import { useAuth } from './context/AuthContext';
import { getHealth } from './api/client';

export default function App() {
  const { user, isAdmin, logout } = useAuth();
  const [activeTab, setActiveTab] = useState('text');
  const [authModalOpen, setAuthModalOpen] = useState(false);
  const [sourceLang, setSourceLang] = useState('en');
  const [targetLang, setTargetLang] = useState('km');
  const [tone, setTone] = useState('formal');
  const [providerInfo, setProviderInfo] = useState({ provider: 'demo', demoMode: true });

  useEffect(() => {
    getHealth()
      .then((res) => {
        setProviderInfo({ provider: res.provider, demoMode: Boolean(res.demo_mode) });
      })
      .catch(() => {
        // Backend offline during initial render; will surface on translate
      });
  }, []);

  useEffect(() => {
    if (activeTab === 'admin' && !isAdmin) {
      setActiveTab('text');
    }
  }, [activeTab, isAdmin]);

  const handleLogout = async () => {
    await logout();
    setActiveTab('text');
  };

  return (
    <div className="app-shell">
      <Navbar
        activeTab={activeTab}
        onSelectTab={setActiveTab}
        user={user}
        onOpenAuth={() => setAuthModalOpen(true)}
        onLogout={handleLogout}
        demoMode={providerInfo.demoMode}
        provider={providerInfo.provider}
      />

      <main className="main-container">
        {activeTab !== 'admin' && (
          <div className="hero-header">
            <h1>Translate naturally across languages &amp; tones</h1>
            <p>
              Instant text, voice-to-text, and formatted .txt / .docx translation across English,
              Khmer, Spanish, French, Chinese, and Japanese.
            </p>
          </div>
        )}

        {activeTab === 'text' && (
          <TextTranslator
            sourceLang={sourceLang}
            setSourceLang={setSourceLang}
            targetLang={targetLang}
            setTargetLang={setTargetLang}
            tone={tone}
            setTone={setTone}
            onProviderInfo={setProviderInfo}
          />
        )}

        {activeTab === 'document' && (
          <DocumentTranslator
            sourceLang={sourceLang}
            setSourceLang={setSourceLang}
            targetLang={targetLang}
            setTargetLang={setTargetLang}
            tone={tone}
            setTone={setTone}
            onProviderInfo={setProviderInfo}
          />
        )}

        {activeTab === 'admin' && isAdmin && <AdminDashboard />}
      </main>

      <AuthModal isOpen={authModalOpen} onClose={() => setAuthModalOpen(false)} />
    </div>
  );
}
