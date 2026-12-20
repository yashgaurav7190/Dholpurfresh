import { useCallback, useEffect, useMemo, useState } from "react";
import api, { apiErrorMessage } from "@/lib/api";
import PageMeta from "../../components/common/PageMeta";
import PageBreadcrumb from "../../components/common/PageBreadCrumb";
import { ErrorAlert, LoadingCard } from "@/skote/widgets";

interface RoleRow {
  name: string;
  permissions: string[];
}

interface PermissionRow {
  name: string;
  label: string;
}

const ROLE_LABELS: Record<string, string> = {
  SuperAdmin: "Super Admin",
  Admin: "Admin",
  SubAdmin: "Sub Admin",
  Supervisor: "Supervisor",
  Vendor: "Vendor",
};

const GROUPS: { title: string; prefixes: string[] }[] = [
  { title: "Shared", prefixes: ["profile.", "password.", "security."] },
  {
    title: "Admin area",
    prefixes: ["dashboard.admin", "maintenance.", "routes.manage", "sub-admins.", "users.", "issued-assets.manage", "fixed-inventory.manage", "history.view-all"],
  },
  { title: "Super Admin", prefixes: ["admins.", "permissions.", "login-settings."] },
  {
    title: "Sub Admin area",
    prefixes: ["dashboard.sub-admin", "vendors.", "supervisors.", "routes.view", "milk-", "sales-", "assets-", "issued-assets.view-own", "fixed-inventory.use", "history.view-own"],
  },
  { title: "Supervisor area", prefixes: ["dashboard.supervisor", "supervisor."] },
  { title: "Vendor (mobile)", prefixes: ["vendor."] },
];

/** Super Admin: which permissions each role holds. Saved per role. */
export default function Permissions() {
  const [roles, setRoles] = useState<RoleRow[] | null>(null);
  const [catalog, setCatalog] = useState<PermissionRow[]>([]);
  const [locked, setLocked] = useState<Record<string, string[]>>({});
  const [draft, setDraft] = useState<Record<string, Set<string>>>({});
  const [error, setError] = useState<string | null>(null);
  const [savingRole, setSavingRole] = useState<string | null>(null);
  const [notice, setNotice] = useState<{ ok: boolean; text: string } | null>(null);

  const load = useCallback(async () => {
    setError(null);
    try {
      const res = await api.get("/api/super-admin/roles");
      setRoles(res.data.roles);
      setCatalog(res.data.permissions);
      setLocked(res.data.locked ?? {});
      setDraft(Object.fromEntries(res.data.roles.map((r: RoleRow) => [r.name, new Set(r.permissions)])));
    } catch (err) {
      setError(apiErrorMessage(err, "Failed to load roles."));
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const grouped = useMemo(
    () =>
      GROUPS.map((group) => ({
        title: group.title,
        items: catalog.filter((p) => group.prefixes.some((prefix) => p.name.startsWith(prefix))),
      })).filter((g) => g.items.length > 0),
    [catalog],
  );

  const isDirty = (role: string) => {
    const original = roles?.find((r) => r.name === role)?.permissions ?? [];
    const current = draft[role] ?? new Set();
    return original.length !== current.size || original.some((p) => !current.has(p));
  };

  const toggle = (role: string, permission: string) => {
    if (locked[role]?.includes(permission)) return;
    setDraft((prev) => {
      const next = new Set(prev[role]);
      if (next.has(permission)) next.delete(permission);
      else next.add(permission);
      return { ...prev, [role]: next };
    });
  };

  const save = async (role: string) => {
    setSavingRole(role);
    setNotice(null);
    try {
      await api.put(`/api/super-admin/roles/${role}`, { permissions: Array.from(draft[role] ?? []) });
      setNotice({ ok: true, text: `Permissions for ${ROLE_LABELS[role] ?? role} saved. Users get them on their next page load.` });
      await load();
    } catch (err) {
      setNotice({ ok: false, text: apiErrorMessage(err, "Could not save permissions.") });
    } finally {
      setSavingRole(null);
    }
  };

  return (
    <>
      <PageMeta title="Roles & Permissions | DholpurFresh" description="Role permissions" />
      <PageBreadcrumb pageTitle="Roles & Permissions" />

      {notice && (
        <div className={`alert ${notice.ok ? "alert-success" : "alert-danger"}`} role="alert">
          {notice.text}
        </div>
      )}
      {error && <ErrorAlert message={error} onRetry={load} />}
      {!roles && !error && <LoadingCard />}

      {roles && (
        <div className="card">
          <div className="card-body">
            <h4 className="card-title">Permission matrix</h4>
            <p className="card-title-desc">
              Tick what each role may do, then save that role's column. The server enforces these on every request.
              Admin and permission management can't be removed from Super Admin.
            </p>
            <div className="table-responsive">
              <table className="table table-sm align-middle table-bordered mb-0 df-perm-table">
                <thead className="table-light">
                  <tr>
                    <th>Permission</th>
                    {roles.map((role) => (
                      <th key={role.name} className="text-center">
                        {ROLE_LABELS[role.name] ?? role.name}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {grouped.map((group) => (
                    <PermissionGroup
                      key={group.title}
                      title={group.title}
                      items={group.items}
                      roles={roles}
                      draft={draft}
                      locked={locked}
                      onToggle={toggle}
                    />
                  ))}
                </tbody>
                <tfoot>
                  <tr>
                    <td />
                    {roles.map((role) => (
                      <td key={role.name} className="text-center">
                        <button
                          type="button"
                          className="btn btn-primary btn-sm"
                          disabled={!isDirty(role.name) || savingRole !== null}
                          onClick={() => save(role.name)}
                        >
                          {savingRole === role.name ? <span className="spinner-border spinner-border-sm" /> : "Save"}
                        </button>
                      </td>
                    ))}
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>
      )}
    </>
  );
}

function PermissionGroup({
  title,
  items,
  roles,
  draft,
  locked,
  onToggle,
}: {
  title: string;
  items: PermissionRow[];
  roles: RoleRow[];
  draft: Record<string, Set<string>>;
  locked: Record<string, string[]>;
  onToggle: (role: string, permission: string) => void;
}) {
  return (
    <>
      <tr className="df-perm-group">
        <td colSpan={roles.length + 1}>{title}</td>
      </tr>
      {items.map((permission) => (
        <tr key={permission.name}>
          <td>
            <div className="fw-medium">{permission.label}</div>
            <code className="font-size-11">{permission.name}</code>
          </td>
          {roles.map((role) => {
            const isLocked = locked[role.name]?.includes(permission.name);
            return (
              <td key={role.name} className="text-center">
                <input
                  type="checkbox"
                  className="form-check-input"
                  checked={draft[role.name]?.has(permission.name) ?? false}
                  disabled={isLocked}
                  title={isLocked ? "Always granted" : undefined}
                  onChange={() => onToggle(role.name, permission.name)}
                  aria-label={`${ROLE_LABELS[role.name] ?? role.name}: ${permission.label}`}
                />
              </td>
            );
          })}
        </tr>
      ))}
    </>
  );
}
