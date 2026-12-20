import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import { Outlet, useLocation } from "react-router";
import api, { clearToken } from "@/lib/api";
import Footer from "./Footer";
import Sidebar from "./Sidebar";
import Topbar from "./Topbar";
import { filterMenu, type Area, type MenuSection } from "./menus";
import { SidebarProvider, useSidebar } from "../context/SidebarContext";

export interface ShellAccount {
  user: { _id: number; name: string; email: string; role: string };
  permissions: string[];
}

const AccountContext = createContext<ShellAccount | null>(null);

/** The signed-in account (name, role, permissions) inside a Skote layout. */
export function useAccount() {
  return useContext(AccountContext);
}

const AREAS: Record<Area, { label: string; home: string; profile: string; signIn: string }> = {
  admin: { label: "Admin Panel", home: "/admin", profile: "/admin/profile", signIn: "/admin/signin" },
  "sub-admin": { label: "Sub Admin Panel", home: "/sub-admin", profile: "/sub-admin/profile", signIn: "/sub-admin/signin" },
  supervisor: { label: "Supervisor Panel", home: "/supervisor", profile: "/supervisor/profile", signIn: "/supervisor/signin" },
};

const DESKTOP = 992;

/**
 * Skote vertical layout (Staterkit): dark sidebar, light topbar, content,
 * footer. Sidebar state is driven by React through the body classes the
 * theme CSS expects (`vertical-collpsed` on desktop, `sidebar-enable` on
 * mobile) instead of the theme's jQuery/metisMenu scripts.
 */
export default function SkoteShell(props: { area: Area; menu: MenuSection[] }) {
  // SidebarContext still carries the SubAdmin header search text that the
  // milk and sales report tables filter on.
  return (
    <SidebarProvider>
      <Shell {...props} />
    </SidebarProvider>
  );
}

function Shell({ area, menu }: { area: Area; menu: MenuSection[] }) {
  const config = AREAS[area];
  const { searchText, setSearchText } = useSidebar();
  const { pathname } = useLocation();
  const [account, setAccount] = useState<ShellAccount | null>(null);
  const [collapsed, setCollapsed] = useState(() => localStorage.getItem("df-sidebar") === "collapsed");
  const [mobileOpen, setMobileOpen] = useState(false);

  useEffect(() => {
    api
      .post("/api/auth")
      .then((res) => setAccount({ user: res.data.user, permissions: res.data.permissions ?? [] }))
      .catch(() => setAccount(null));
  }, []);

  useEffect(() => {
    const body = document.body;
    body.setAttribute("data-sidebar", "dark");
    body.classList.toggle("vertical-collpsed", collapsed);
    body.classList.toggle("sidebar-enable", mobileOpen);
    return () => {
      body.classList.remove("vertical-collpsed", "sidebar-enable");
    };
  }, [collapsed, mobileOpen]);

  // Close the mobile menu after navigating.
  useEffect(() => setMobileOpen(false), [pathname]);

  const toggleMenu = useCallback(() => {
    if (window.innerWidth >= DESKTOP) {
      setCollapsed((value) => {
        localStorage.setItem("df-sidebar", value ? "expanded" : "collapsed");
        return !value;
      });
    } else {
      setMobileOpen((value) => !value);
    }
  }, []);

  const logout = useCallback(async () => {
    try {
      await api.post("/api/auth/logout");
    } catch {
      // The token is dropped locally either way.
    }
    clearToken(area);
    window.location.href = config.signIn;
  }, [area, config.signIn]);

  const sections = useMemo(() => {
    if (!account) return [];
    const granted = new Set(account.permissions);
    return filterMenu(menu, (permission) => !permission || granted.has(permission));
  }, [account, menu]);

  return (
    <AccountContext.Provider value={account}>
      <div id="layout-wrapper">
        <Topbar
          homePath={config.home}
          profilePath={config.profile}
          areaLabel={config.label}
          account={account}
          onToggleMenu={toggleMenu}
          onLogout={logout}
          search={area === "sub-admin" ? { value: searchText, onChange: setSearchText, placeholder: "Search reports…" } : undefined}
        />
        <Sidebar sections={sections} />
        {mobileOpen && <div className="df-backdrop" onClick={() => setMobileOpen(false)} />}
        <div className="main-content">
          <div className="page-content">
            <div className="container-fluid">
              <Outlet />
            </div>
          </div>
          <Footer />
        </div>
      </div>
    </AccountContext.Provider>
  );
}
