import { useRef, useState } from 'react';
import {
  ArrowLeftRight,
  CheckCircle2,
  Download,
  FileText,
  Loader2,
  Sparkles,
  UploadCloud,
  X,
} from 'lucide-react';
import { LANGUAGES, TONES } from '../constants/translation';
import { translateDocument } from '../api/client';

const MAX_FILE_BYTES = 5 * 1024 * 1024;
const ALLOWED_EXT = ['txt', 'docx'];

export default function DocumentTranslator({
  sourceLang,
  setSourceLang,
  targetLang,
  setTargetLang,
  tone,
  setTone,
  onProviderInfo,
}) {
  const [selectedFile, setSelectedFile] = useState(null);
  const [dragging, setDragging] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [successMsg, setSuccessMsg] = useState('');
  const inputRef = useRef(null);

  const validateAndSetFile = (file) => {
    setError('');
    setSuccessMsg('');
    if (!file) return;

    const ext = file.name.split('.').pop()?.toLowerCase() || '';
    if (!ALLOWED_EXT.includes(ext)) {
      setSelectedFile(null);
      setError('Only .txt and .docx files are supported.');
      return;
    }

    if (file.size > MAX_FILE_BYTES) {
      setSelectedFile(null);
      setError('File is too large. Maximum allowed size is 5 MB.');
      return;
    }

    setSelectedFile(file);
  };

  const handleDrop = (e) => {
    e.preventDefault();
    setDragging(false);
    const file = e.dataTransfer?.files?.[0];
    validateAndSetFile(file);
  };

  const handleSwap = () => {
    setSourceLang(targetLang);
    setTargetLang(sourceLang);
  };

  const handleTranslateDownload = async () => {
    if (!selectedFile) {
      setError('Please select a .txt or .docx file first.');
      return;
    }

    setLoading(true);
    setError('');
    setSuccessMsg('');

    try {
      const { blob, filename, provider, demoMode } = await translateDocument({
        file: selectedFile,
        source_lang: sourceLang,
        target_lang: targetLang,
        tone,
      });

      const url = window.URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = filename;
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);

      if (onProviderInfo) {
        onProviderInfo({ provider, demoMode });
      }
      setSuccessMsg(`Downloaded "${filename}" successfully.`);
    } catch (err) {
      setError(err.message || 'Document translation failed.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <section className="translator-section">
      <div className="controls-bar">
        <div className="lang-selectors">
          <div className="select-wrap">
            <label htmlFor="doc-source-lang" className="sr-only">Source Language</label>
            <select
              id="doc-source-lang"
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
            title="Swap languages"
          >
            <ArrowLeftRight size={18} />
          </button>

          <div className="select-wrap">
            <label htmlFor="doc-target-lang" className="sr-only">Target Language</label>
            <select
              id="doc-target-lang"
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

        <div className="tone-group" role="group" aria-label="Document translation tone">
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
              >
                {t.label}
              </button>
            ))}
          </div>
        </div>
      </div>

      <div className="doc-card">
        <div
          className={`dropzone ${dragging ? 'dragging' : ''}`}
          onDragOver={(e) => {
            e.preventDefault();
            setDragging(true);
          }}
          onDragLeave={() => setDragging(false)}
          onDrop={handleDrop}
          onClick={() => inputRef.current?.click()}
        >
          <input
            ref={inputRef}
            id="document-upload"
            type="file"
            accept=".txt,.docx"
            aria-label="Upload document"
            className="sr-only"
            onChange={(e) => validateAndSetFile(e.target.files?.[0])}
          />
          <div className="dropzone-icon">
            <UploadCloud size={32} />
          </div>
          <h3>Drop your .txt or .docx file here</h3>
          <p>or click to browse from your computer (max 5 MB). Word document styles are preserved.</p>
        </div>

        {selectedFile && (
          <div className="file-preview">
            <div className="file-info">
              <FileText size={20} className="file-icon" />
              <div>
                <div className="file-name">{selectedFile.name}</div>
                <div className="file-size">{(selectedFile.size / 1024).toFixed(1)} KB</div>
              </div>
            </div>
            <button
              type="button"
              className="icon-btn"
              onClick={() => {
                setSelectedFile(null);
                setSuccessMsg('');
                if (inputRef.current) inputRef.current.value = '';
              }}
              aria-label="Remove file"
            >
              <X size={16} />
            </button>
          </div>
        )}

        <div className="doc-actions">
          <button
            type="button"
            className="btn-primary btn-lg"
            onClick={handleTranslateDownload}
            disabled={!selectedFile || loading}
          >
            {loading ? (
              <>
                <Loader2 size={18} className="spin" />
                <span>Translating Document...</span>
              </>
            ) : (
              <>
                <Download size={18} />
                <span>Translate &amp; Download</span>
              </>
            )}
          </button>
        </div>

        {error && (
          <div className="alert-error" role="alert">
            {error}
          </div>
        )}

        {successMsg && (
          <div className="alert-success" role="status">
            <CheckCircle2 size={16} />
            <span>{successMsg}</span>
          </div>
        )}
      </div>
    </section>
  );
}
