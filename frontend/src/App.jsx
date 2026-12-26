import { useEffect, useState } from 'react';
import Navbar from './components/Navbar';
import TextTranslator from './components/TextTranslator';
import DocumentTranslator from './components/DocumentTranslator';
import { getHealth } from './api/client';

export default function App() {
  const [activeTab, setActiveTab] = useState('text');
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

  return (
    <div className="app-shell">
      <Navbar
        activeTab={activeTab}
        onSelectTab={setActiveTab}
        user={null}
        onOpenAuth={() => {}}
        onLogout={() => {}}
        demoMode={providerInfo.demoMode}
        provider={providerInfo.provider}
      />

      <main className="main-container">
        <div className="hero-header">
          <h1>Translate naturally across languages &amp; tones</h1>
          <p>
            Instant text, voice-to-text, and formatted .txt / .docx translation across English,
            Khmer, Spanish, French, Chinese, and Japanese.
          </p>
        </div>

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
      </main>
    </div>
  );
}
