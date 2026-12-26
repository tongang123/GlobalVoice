import { BarChart3, FileText, Languages, LogIn, LogOut, ShieldCheck, Type } from 'lucide-react';

export default function Navbar({
  activeTab,
  onSelectTab,
  user,
  onOpenAuth,
  onLogout,
  demoMode,
  provider,
}) {
  const isAdmin = user?.role === 'admin';

  return (
    <header className="navbar">
      <div className="navbar-inner">
        <div className="brand">
          <div className="brand-icon">
            <Languages size={20} />
          </div>
          <div>
            <span className="brand-title">LinguaFlow</span>
            {demoMode && (
              <span className="badge-demo" title="Plug your API key into backend/.env to enable live AI translations">
                Demo Mode
              </span>
            )}
            {!demoMode && provider && (
              <span className="badge-live">{provider}</span>
            )}
          </div>
        </div>

        <nav className="nav-tabs" aria-label="Main navigation">
          <button
            type="button"
            className={`nav-tab ${activeTab === 'text' ? 'active' : ''}`}
            onClick={() => onSelectTab('text')}
          >
            <Type size={16} />
            <span>Text</span>
          </button>

          <button
            type="button"
            className={`nav-tab ${activeTab === 'document' ? 'active' : ''}`}
            onClick={() => onSelectTab('document')}
          >
            <FileText size={16} />
            <span>Documents</span>
          </button>

          {isAdmin && (
            <button
              type="button"
              className={`nav-tab nav-tab-admin ${activeTab === 'admin' ? 'active' : ''}`}
              onClick={() => onSelectTab('admin')}
            >
              <BarChart3 size={16} />
              <span>Admin</span>
            </button>
          )}
        </nav>

        <div className="nav-auth">
          {user ? (
            <div className="user-pill">
              <span className="user-avatar">{user.name?.charAt(0)?.toUpperCase() || 'U'}</span>
              <span className="user-name">{user.name}</span>
              {isAdmin && (
                <span className="role-chip" title="Administrator">
                  <ShieldCheck size={13} />
                  Admin
                </span>
              )}
              <button
                type="button"
                className="icon-btn"
                onClick={onLogout}
                title="Sign out"
                aria-label="Sign out"
              >
                <LogOut size={16} />
              </button>
            </div>
          ) : (
            <button type="button" className="btn-secondary" onClick={onOpenAuth}>
              <LogIn size={16} />
              <span>Sign In</span>
            </button>
          )}
        </div>
      </div>
    </header>
  );
}
