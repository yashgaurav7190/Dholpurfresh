import { useEffect, useRef, useState } from "react";
import { Link } from "react-router";
import { useTheme } from "../context/ThemeContext";
import type { ShellAccount } from "./SkoteShell";

interface TopbarProps {
  homePath: string;
  profilePath: string;
  areaLabel: string;
  account: ShellAccount | null;
  onToggleMenu: () => void;
  onLogout: () => void;
  /** Header search box (SubAdmin area: filters the milk and sales report tables). */
  search?: { value: string; onChange: (value: string) => void; placeholder: string };
}

function initials(name?: string) {
  if (!name) return "?";
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join("");
}

const ROLE_LABELS: Record<string, string> = {
  SuperAdmin: "Super Admin",
  Admin: "Admin",
  SubAdmin: "Sub Admin",
  Supervisor: "Supervisor",
  Vendor: "Vendor",
};

export default function Topbar({ homePath, profilePath, areaLabel, account, onToggleMenu, onLogout, search }: TopbarProps) {
  const { theme, toggleTheme } = useTheme();
  const [menuOpen, setMenuOpen] = useState(false);
  const [fullscreen, setFullscreen] = useState(false);
  const menuRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const close = (event: MouseEvent) => {
      if (menuRef.current && !menuRef.current.contains(event.target as Node)) setMenuOpen(false);
    };
    const onFullscreen = () => setFullscreen(Boolean(document.fullscreenElement));
    document.addEventListener("mousedown", close);
    document.addEventListener("fullscreenchange", onFullscreen);
    return () => {
      document.removeEventListener("mousedown", close);
      document.removeEventListener("fullscreenchange", onFullscreen);
    };
  }, []);

  const toggleFullscreen = () => {
    if (document.fullscreenElement) document.exitFullscreen?.();
    else document.documentElement.requestFullscreen?.();
  };

  const user = account?.user;

  return (
    <header id="page-topbar">
      <div className="navbar-header">
        <div className="d-flex">
          <div className="navbar-brand-box">
            <Link to={homePath} className="logo logo-light df-logo">
              <span className="logo-sm">
                <i className="bx bx-droplet" />
              </span>
              <span className="logo-lg">
                <i className="bx bx-droplet" />
                <span className="df-logo-text">
                  Dholpur<strong>Fresh</strong>
                </span>
              </span>
            </Link>
            <Link to={homePath} className="logo logo-dark df-logo">
              <span className="logo-sm">
                <i className="bx bx-droplet" />
              </span>
              <span className="logo-lg">
                <i className="bx bx-droplet" />
                <span className="df-logo-text">
                  Dholpur<strong>Fresh</strong>
                </span>
              </span>
            </Link>
          </div>

          <button
            type="button"
            className="btn btn-sm font-size-16 header-item df-menu-btn"
            onClick={onToggleMenu}
            aria-label="Toggle menu"
          >
            <i className="bx bx-menu" />
          </button>

          {search && (
            <form className="app-search d-none d-lg-block" onSubmit={(e) => e.preventDefault()} role="search">
              <div className="position-relative">
                <input
                  type="text"
                  className="form-control"
                  placeholder={search.placeholder}
                  value={search.value}
                  onChange={(e) => search.onChange(e.target.value)}
                  aria-label={search.placeholder}
                />
                <span className="bx bx-search-alt" />
              </div>
            </form>
          )}

          <div className="d-none d-lg-flex align-items-center ms-2">
            <span className="badge rounded-pill bg-primary-subtle text-primary font-size-12 df-area-badge">
              {areaLabel}
            </span>
          </div>
        </div>

        <div className="d-flex">
          <button
            type="button"
            className="btn header-item noti-icon d-none d-lg-inline-block"
            onClick={toggleFullscreen}
            aria-label={fullscreen ? "Exit full screen" : "Full screen"}
            title={fullscreen ? "Exit full screen" : "Full screen"}
          >
            <i className={`bx ${fullscreen ? "bx-exit-fullscreen" : "bx-fullscreen"}`} />
          </button>

          <button
            type="button"
            className="btn header-item noti-icon"
            onClick={toggleTheme}
            aria-label={theme === "dark" ? "Switch to light mode" : "Switch to dark mode"}
            title={theme === "dark" ? "Light mode" : "Dark mode"}
          >
            <i className={`bx ${theme === "dark" ? "bx-sun" : "bx-moon"}`} />
          </button>

          <div className="dropdown d-inline-block" ref={menuRef}>
            <button
              type="button"
              className="btn header-item df-user-btn"
              onClick={() => setMenuOpen((value) => !value)}
              aria-haspopup="true"
              aria-expanded={menuOpen}
            >
              <span className="avatar-xs d-inline-block align-middle">
                <span className="avatar-title rounded-circle bg-primary-subtle text-primary font-size-13 fw-semibold">
                  {initials(user?.name)}
                </span>
              </span>
              <span className="d-none d-xl-inline-block ms-2 text-start align-middle">
                <span className="d-block fw-medium df-user-name">{user?.name ?? "…"}</span>
                <span className="d-block text-muted font-size-11">{user ? ROLE_LABELS[user.role] ?? user.role : ""}</span>
              </span>
              <i className="mdi mdi-chevron-down d-none d-xl-inline-block ms-1" />
            </button>
            <div className={`dropdown-menu dropdown-menu-end ${menuOpen ? "show" : ""}`} style={{ right: 0 }}>
              <div className="df-dropdown-head">
                <div className="fw-semibold text-truncate">{user?.name}</div>
                <div className="text-muted font-size-12 text-truncate">{user?.email}</div>
              </div>
              <div className="dropdown-divider" />
              <Link className="dropdown-item" to={profilePath} onClick={() => setMenuOpen(false)}>
                <i className="bx bx-user font-size-16 align-middle me-1" /> Profile
              </Link>
              <button type="button" className="dropdown-item text-danger" onClick={onLogout}>
                <i className="bx bx-power-off font-size-16 align-middle me-1 text-danger" /> Logout
              </button>
            </div>
          </div>
        </div>
      </div>
    </header>
  );
}
