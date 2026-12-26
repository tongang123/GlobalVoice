export const LANGUAGES = [
  { code: 'en', name: 'English', native: 'English', speechLang: 'en-US' },
  { code: 'km', name: 'Khmer', native: 'ភាសាខ្មែរ', speechLang: 'km-KH' },
  { code: 'es', name: 'Spanish', native: 'Español', speechLang: 'es-ES' },
  { code: 'fr', name: 'French', native: 'Français', speechLang: 'fr-FR' },
  { code: 'zh', name: 'Chinese', native: '中文', speechLang: 'zh-CN' },
  { code: 'ja', name: 'Japanese', native: '日本語', speechLang: 'ja-JP' },
];

export const TONES = [
  { id: 'formal', label: 'Formal', description: 'Polite & respectful' },
  { id: 'casual', label: 'Casual', description: 'Natural & relaxed' },
  { id: 'business', label: 'Business', description: 'Concise & professional' },
];

export function getLanguageName(code) {
  return LANGUAGES.find((l) => l.code === code)?.name ?? code.toUpperCase();
}

export function getSpeechLang(code) {
  return LANGUAGES.find((l) => l.code === code)?.speechLang ?? 'en-US';
}
