import { useState } from 'react';
import {
  ArrowLeftRight,
  Check,
  Copy,
  Loader2,
  Mic,
  MicOff,
  Sparkles,
  Trash2,
} from 'lucide-react';
import { LANGUAGES, TONES, getSpeechLang } from '../constants/translation';
import { translateText } from '../api/client';
import { useSpeechRecognition } from '../hooks/useSpeechRecognition';

const MAX_CHARS = 10000;

export default function TextTranslator({
  sourceLang,
  setSourceLang,
  targetLang,
  setTargetLang,
  tone,
  setTone,
  onProviderInfo,
}) {
  const [sourceText, setSourceText] = useState('');
  const [targetText, setTargetText] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [copied, setCopied] = useState(false);
  const [meta, setMeta] = useState(null);

  const speech = useSpeechRecognition({
    lang: getSpeechLang(sourceLang),
    onTranscript: (spoken) => {
      setSourceText((prev) => (prev ? `${prev} ${spoken}` : spoken).slice(0, MAX_CHARS));
    },
  });

  const handleSwap = () => {
    setSourceLang(targetLang);
    setTargetLang(sourceLang);
    setSourceText(targetText);
    setTargetText(sourceText);
    setError('');
  };

  const handleTranslate = async () => {
    if (!sourceText.trim()) {
      setError('Please enter some text to translate.');
      return;
    }

    setLoading(true);
    setError('');

    try {
      const result = await translateText({
        text: sourceText,
        source_lang: sourceLang,
        target_lang: targetLang,
        tone,
      });
      setTargetText(result.translated_text);
      setMeta({ provider: result.provider, demoMode: result.demo_mode });
      if (onProviderInfo) {
        onProviderInfo({ provider: result.provider, demoMode: result.demo_mode });
      }
    } catch (err) {
      setError(err.message || 'Translation failed. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  const handleCopy = async () => {
    if (!targetText) return;
    try {
      await navigator.clipboard.writeText(targetText);
      setCopied(true);
      setTimeout(() => setCopied(false), 1800);
    } catch {
      setError('Could not copy to clipboard.');
    }
  };

  return (
    <section className="translator-section">
      <div className="controls-bar">
        <div className="lang-selectors">
          <div className="select-wrap">
            <label htmlFor="source-lang" className="sr-only">Source Language</label>
            <select
              id="source-lang"
              value={sourceLang}
              onChange={(e) => setSourceLang(e.target.value)}
              className="lang-select"
            >
              {LANGUAGES.map((lang) => (
                <option key={lang.code} value={lang.code}>
                  {lang.name} ({lang.native})
                </option>
              ))}
            </select>
          </div>

          <button
            type="button"
            className="swap-btn"
            onClick={handleSwap}
            aria-label="Swap languages"
            title="Swap languages and text"
          >
            <ArrowLeftRight size={18} />
          </button>

          <div className="select-wrap">
            <label htmlFor="target-lang" className="sr-only">Target Language</label>
            <select
              id="target-lang"
              value={targetLang}
              onChange={(e) => setTargetLang(e.target.value)}
              className="lang-select"
            >
              {LANGUAGES.map((lang) => (
                <option key={lang.code} value={lang.code}>
                  {lang.name} ({lang.native})
                </option>
              ))}
            </select>
          </div>
        </div>

        <div className="tone-group" role="group" aria-label="Translation tone">
          <span className="tone-label">
            <Sparkles size={14} />
            Tone
          </span>
          <div className="tone-pills">
            {TONES.map((t) => (
              <button
                key={t.id}
                type="button"
                className={`tone-pill ${tone === t.id ? 'active' : ''}`}
                onClick={() => setTone(t.id)}
                title={t.description}
              >
                {t.label}
              </button>
            ))}
          </div>
        </div>
      </div>

      <div className="editor-grid">
        <div className="editor-card">
          <div className="editor-card-header">
            <span className="editor-label">Source Text</span>
            <div className="editor-actions">
              <button
                type="button"
                className={`mic-btn ${speech.isListening ? 'listening' : ''}`}
                onClick={speech.toggle}
                disabled={!speech.isSupported}
                aria-label="Voice input"
                title={
                  speech.isSupported
                    ? speech.isListening
                      ? 'Stop voice input'
                      : 'Speak to transcribe'
                    : 'Voice input is not supported in this browser (try Chrome or Edge)'
                }
              >
                {speech.isSupported ? <Mic size={16} /> : <MicOff size={16} />}
                <span>{speech.isListening ? 'Listening...' : 'Voice'}</span>
              </button>

              {sourceText && (
                <button
                  type="button"
                  className="icon-btn"
                  onClick={() => {
                    setSourceText('');
                    setTargetText('');
                    setError('');
                  }}
                  aria-label="Clear source text"
                  title="Clear"
                >
                  <Trash2 size={16} />
                </button>
              )}
            </div>
          </div>

          <textarea
            className="editor-textarea"
            placeholder="Enter text to translate, or click Voice to speak..."
            value={sourceText}
            onChange={(e) => setSourceText(e.target.value.slice(0, MAX_CHARS))}
            rows={8}
          />

          <div className="editor-footer">
            <span className="char-count">
              {sourceText.length.toLocaleString()} / {MAX_CHARS.toLocaleString()}
            </span>
            <button
              type="button"
              className="btn-primary"
              onClick={handleTranslate}
              disabled={loading || !sourceText.trim()}
            >
              {loading ? (
                <>
                  <Loader2 size={16} className="spin" />
                  <span>Translating...</span>
                </>
              ) : (
                <span>Translate</span>
              )}
            </button>
          </div>
        </div>

        <div className="editor-card editor-card-target">
          <div className="editor-card-header">
            <span className="editor-label">Translation</span>
            <button
              type="button"
              className={`copy-btn ${copied ? 'copied' : ''}`}
              onClick={handleCopy}
              disabled={!targetText}
              aria-label="Copy translation"
            >
              {copied ? <Check size={15} /> : <Copy size={15} />}
              <span>{copied ? 'Copied!' : 'Copy'}</span>
            </button>
          </div>

          <textarea
            className="editor-textarea editor-textarea-output"
            placeholder="Translation will appear here..."
            value={targetText}
            readOnly
            rows={8}
          />

          <div className="editor-footer">
            <span className="provider-hint">
              {meta
                ? meta.demoMode
                  ? 'Demo mode active — add TRANSLATION_API_KEY in backend/.env for live AI translation'
                  : `Translated via ${meta.provider}`
                : 'Ready to translate'}
            </span>
          </div>
        </div>
      </div>

      {(error || speech.error) && (
        <div className="alert-error" role="alert">
          {error || speech.error}
        </div>
      )}
    </section>
  );
}
