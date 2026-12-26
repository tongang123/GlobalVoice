const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000').replace(/\/+$/, '');
const TOKEN_KEY = 'linguaflow_auth_token';
const VISITOR_KEY = 'linguaflow_visitor_id';

export function getToken() {
  try {
    return localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

export function setToken(token) {
  try {
    localStorage.setItem(TOKEN_KEY, token);
  } catch {
    // Ignore storage errors in restricted environments
  }
}

export function clearToken() {
  try {
    localStorage.removeItem(TOKEN_KEY);
  } catch {
    // Ignore storage errors
  }
}

export function getVisitorId() {
  try {
    let id = localStorage.getItem(VISITOR_KEY);
    if (!id) {
      id =
        typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
          ? crypto.randomUUID()
          : `v-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
      localStorage.setItem(VISITOR_KEY, id);
    }
    return id;
  } catch {
    return 'anonymous-visitor';
  }
}

function buildHeaders(extra = {}) {
  const headers = {
    Accept: 'application/json',
    'X-Visitor-Id': getVisitorId(),
    ...extra,
  };
  const token = getToken();
  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }
  return headers;
}

async function parseError(response) {
  try {
    const data = await response.json();
    if (data?.errors) {
      const firstKey = Object.keys(data.errors)[0];
      if (firstKey && Array.isArray(data.errors[firstKey]) && data.errors[firstKey][0]) {
        return data.errors[firstKey][0];
      }
    }
    if (data?.message) {
      return data.message;
    }
  } catch {
    // Non-JSON error body
  }
  return `Request failed with status ${response.status}`;
}

async function requestJson(path, options = {}) {
  const response = await fetch(`${API_BASE_URL}${path}`, {
    ...options,
    headers: buildHeaders({
      ...(options.body ? { 'Content-Type': 'application/json' } : {}),
      ...(options.headers || {}),
    }),
  });

  if (!response.ok) {
    const message = await parseError(response);
    const error = new Error(message);
    error.status = response.status;
    throw error;
  }

  return response.json();
}

export function getHealth() {
  return requestJson('/api/health');
}

export function registerUser(payload) {
  return requestJson('/api/auth/register', {
    method: 'POST',
    body: JSON.stringify(payload),
  });
}

export function loginUser(payload) {
  return requestJson('/api/auth/login', {
    method: 'POST',
    body: JSON.stringify(payload),
  });
}

export function getMe() {
  return requestJson('/api/auth/me');
}

export function logoutUser() {
  return requestJson('/api/auth/logout', { method: 'POST' });
}

export function translateText({ text, source_lang, target_lang, tone }) {
  return requestJson('/api/translate/text', {
    method: 'POST',
    body: JSON.stringify({ text, source_lang, target_lang, tone }),
  });
}

export async function translateDocument({ file, source_lang, target_lang, tone }) {
  const formData = new FormData();
  formData.append('file', file);
  formData.append('source_lang', source_lang);
  formData.append('target_lang', target_lang);
  formData.append('tone', tone);

  const response = await fetch(`${API_BASE_URL}/api/translate/document`, {
    method: 'POST',
    headers: buildHeaders(),
    body: formData,
  });

  if (!response.ok) {
    const message = await parseError(response);
    const error = new Error(message);
    error.status = response.status;
    throw error;
  }

  const blob = await response.blob();
  const disposition = response.headers.get('Content-Disposition') || '';
  const match = disposition.match(/filename\*?=(?:UTF-8''|")?([^";\n]+)/i);
  const filename = match ? decodeURIComponent(match[1].replace(/"$/g, '')) : `translated_${file.name}`;

  return {
    blob,
    filename,
    provider: response.headers.get('X-Translation-Provider') || 'demo',
    demoMode: response.headers.get('X-Demo-Mode') === 'true',
  };
}

export function getAdminStats() {
  return requestJson('/api/admin/stats');
}
