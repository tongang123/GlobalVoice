import { render, screen, waitFor, fireEvent } from '@testing-library/react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import App from '../../App';
import { AuthProvider } from '../../context/AuthContext';
import * as api from '../../api/client';

vi.mock('../../api/client', () => ({
  getToken: vi.fn(),
  setToken: vi.fn(),
  clearToken: vi.fn(),
  getMe: vi.fn(),
  getHealth: vi.fn().mockResolvedValue({ status: 'ok', provider: 'demo', demo_mode: true }),
  getAdminStats: vi.fn(),
  loginUser: vi.fn(),
  registerUser: vi.fn(),
  logoutUser: vi.fn(),
  translateText: vi.fn(),
  translateDocument: vi.fn(),
}));

describe('Admin-only visibility and dashboard', () => {
  beforeEach(() => vi.clearAllMocks());

  it('hides Admin tab for regular users', async () => {
    api.getToken.mockReturnValue('user-token');
    api.getMe.mockResolvedValue({
      user: { id: 2, name: 'Vanna', email: 'v@example.com', role: 'user' },
    });

    render(
      <AuthProvider>
        <App />
      </AuthProvider>
    );

    await waitFor(() => expect(screen.getByText('Vanna')).toBeInTheDocument());
    expect(screen.queryByRole('button', { name: /admin/i })).not.toBeInTheDocument();
  });

  it('shows Admin tab only for admin users and renders usage analytics', async () => {
    api.getToken.mockReturnValue('admin-token');
    api.getMe.mockResolvedValue({
      user: { id: 1, name: 'Admin', email: 'admin@example.com', role: 'admin' },
    });
    api.getAdminStats.mockResolvedValue({
      summary: {
        total_unique_people: 12,
        registered_users: 5,
        active_registered_users: 4,
        unique_guest_visitors: 7,
        total_translations: 42,
        text_translations: 35,
        document_translations: 7,
        today_translations: 8,
      },
      by_language_pair: [{ source_lang: 'en', target_lang: 'km', count: 20 }],
      by_tone: [{ tone: 'formal', count: 25 }],
      daily_last_7_days: [{ date: '2026-12-26', count: 8 }],
      recent_logs: [],
      users: [
        {
          id: 1,
          name: 'Admin',
          email: 'admin@example.com',
          role: 'admin',
          translations_count: 3,
          created_at: '2026-12-26T00:00:00Z',
        },
      ],
    });

    render(
      <AuthProvider>
        <App />
      </AuthProvider>
    );

    const adminTab = await screen.findByRole('button', { name: /admin/i });
    fireEvent.click(adminTab);

    await waitFor(() => {
      expect(screen.getByText('12')).toBeInTheDocument();
      expect(screen.getByText('42')).toBeInTheDocument();
      expect(screen.getByText('admin@example.com')).toBeInTheDocument();
    });
  });

  it('keeps stored auth token on transient 503 error and clears it only on 401', async () => {
    api.getToken.mockReturnValue('valid-token');
    const coldStartErr = new Error('Service Unavailable');
    coldStartErr.status = 503;
    api.getMe.mockRejectedValueOnce(coldStartErr);

    render(
      <AuthProvider>
        <App />
      </AuthProvider>
    );

    await waitFor(() => expect(api.getMe).toHaveBeenCalled());
    expect(api.clearToken).not.toHaveBeenCalled();
  });
});
