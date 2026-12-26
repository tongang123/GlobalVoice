import { useCallback, useEffect, useState } from 'react';
import { Loader2, RefreshCw } from 'lucide-react';
import { getAdminStats } from '../api/client';
import { getLanguageName } from '../constants/translation';

export default function AdminDashboard() {
  const [stats, setStats] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const fetchStats = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const data = await getAdminStats();
      setStats(data);
    } catch (err) {
      setError(err.message || 'Could not load admin analytics.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchStats();
  }, [fetchStats]);

  if (loading && !stats) {
    return (
      <div className="panel-card" style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
        <Loader2 size={18} className="spin" />
        <span>Loading admin analytics...</span>
      </div>
    );
  }

  if (error) {
    return (
      <div className="alert-error" role="alert">
        {error}
      </div>
    );
  }

  if (!stats) return null;

  const { summary, daily_last_7_days, by_language_pair, by_tone, users, recent_logs } = stats;
  const maxDaily = Math.max(1, ...daily_last_7_days.map((d) => d.count));
  const maxPair = Math.max(1, ...by_language_pair.map((p) => p.count));
  const maxTone = Math.max(1, ...by_tone.map((t) => t.count));

  return (
    <section>
      <div className="admin-header">
        <div>
          <h2>Admin Usage Analytics</h2>
          <p>Visible only to administrators. Tracks unique visitors, registered users, and translations.</p>
        </div>
        <button type="button" className="btn-secondary" onClick={fetchStats} disabled={loading}>
          <RefreshCw size={15} className={loading ? 'spin' : ''} />
          <span>Refresh</span>
        </button>
      </div>

      <div className="kpi-grid">
        <div className="kpi-card">
          <div className="kpi-label">Total Unique People</div>
          <div className="kpi-value">{summary.total_unique_people}</div>
          <div className="kpi-sub">
            {summary.registered_users} accounts + {summary.unique_guest_visitors} guest visitors
          </div>
        </div>

        <div className="kpi-card">
          <div className="kpi-label">Registered Accounts</div>
          <div className="kpi-value">{summary.registered_users}</div>
          <div className="kpi-sub">{summary.active_registered_users} active translating</div>
        </div>

        <div className="kpi-card">
          <div className="kpi-label">Total Translations</div>
          <div className="kpi-value">{summary.total_translations}</div>
          <div className="kpi-sub">
            {summary.text_translations} text · {summary.document_translations} documents
          </div>
        </div>

        <div className="kpi-card">
          <div className="kpi-label">Translations Today</div>
          <div className="kpi-value">{summary.today_translations}</div>
          <div className="kpi-sub">Guest visitors: {summary.unique_guest_visitors}</div>
        </div>
      </div>

      <div className="admin-panels">
        <div className="panel-card">
          <h3>Last 7 Days Activity</h3>
          <div className="chart-bars">
            {daily_last_7_days.map((day) => {
              const heightPct = Math.max(6, Math.round((day.count / maxDaily) * 100));
              return (
                <div key={day.date} className="chart-col" title={`${day.date}: ${day.count}`}>
                  <span className="chart-count">{day.count}</span>
                  <div className="chart-bar" style={{ height: `${heightPct}%` }} />
                  <span className="chart-date">{day.date.slice(5)}</span>
                </div>
              );
            })}
          </div>
        </div>

        <div className="panel-card">
          <h3>Popular Language Pairs</h3>
          {by_language_pair.length === 0 ? (
            <p className="empty-state">No translations recorded yet.</p>
          ) : (
            by_language_pair.map((pair) => (
              <div key={`${pair.source_lang}-${pair.target_lang}`} className="stat-row">
                <div className="stat-row-top">
                  <span>
                    {getLanguageName(pair.source_lang)} → {getLanguageName(pair.target_lang)}
                  </span>
                  <span>{pair.count}</span>
                </div>
                <div className="progress-track">
                  <div
                    className="progress-fill"
                    style={{ width: `${Math.round((pair.count / maxPair) * 100)}%` }}
                  />
                </div>
              </div>
            ))
          )}
        </div>

        <div className="panel-card">
          <h3>Tone Usage</h3>
          {by_tone.length === 0 ? (
            <p className="empty-state">No tone data yet.</p>
          ) : (
            by_tone.map((item) => (
              <div key={item.tone} className="stat-row">
                <div className="stat-row-top">
                  <span style={{ textTransform: 'capitalize' }}>{item.tone}</span>
                  <span>{item.count}</span>
                </div>
                <div className="progress-track">
                  <div
                    className="progress-fill"
                    style={{ width: `${Math.round((item.count / maxTone) * 100)}%` }}
                  />
                </div>
              </div>
            ))
          )}
        </div>
      </div>

      <div className="panel-card">
        <h3>Registered Users ({users.length})</h3>
        <div className="table-wrap">
          <table className="data-table">
            <thead>
              <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th>Translations</th>
                <th>Joined</th>
              </tr>
            </thead>
            <tbody>
              {users.map((u) => (
                <tr key={u.id}>
                  <td>{u.name}</td>
                  <td>{u.email}</td>
                  <td style={{ textTransform: 'capitalize' }}>{u.role}</td>
                  <td>{u.translations_count}</td>
                  <td>{u.created_at ? new Date(u.created_at).toLocaleDateString() : '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      <div className="panel-card">
        <h3>Recent Translations (Latest 20)</h3>
        {recent_logs.length === 0 ? (
          <p className="empty-state">No translation activity yet.</p>
        ) : (
          <div className="table-wrap">
            <table className="data-table">
              <thead>
                <tr>
                  <th>User / Visitor</th>
                  <th>Type</th>
                  <th>Languages</th>
                  <th>Tone</th>
                  <th>Chars</th>
                  <th>Provider</th>
                </tr>
              </thead>
              <tbody>
                {recent_logs.map((log) => (
                  <tr key={log.id}>
                    <td>{log.user_name || `Guest (${log.visitor_id.slice(0, 8)})`}</td>
                    <td>
                      {log.type}
                      {log.file_extension ? ` (.${log.file_extension})` : ''}
                    </td>
                    <td>
                      {log.source_lang.toUpperCase()} → {log.target_lang.toUpperCase()}
                    </td>
                    <td style={{ textTransform: 'capitalize' }}>{log.tone}</td>
                    <td>{log.char_count}</td>
                    <td>{log.provider}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </section>
  );
}
