import { useCallback, useEffect, useState } from "react";
import { Link } from "react-router";
import api, { apiErrorMessage } from "@/lib/api";
import PageMeta from "../../../components/common/PageMeta";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import { useAccount } from "@/skote/SkoteShell";
import { ActiveInactiveChart, ErrorAlert, formatNumber, LoadingCard, StatCard, WelcomeCard } from "@/skote/widgets";

interface Counts {
  total: number;
  active: number;
  inactive: number;
}

interface DashboardData {
  users: { subAdmin: Counts; supervisor: Counts; vendor: Counts };
  allRoutesCount: number;
}

const ROLE_LABELS: Record<string, string> = { SuperAdmin: "Super Admin", Admin: "Admin" };

export default function Home() {
  const account = useAccount();
  const [data, setData] = useState<DashboardData | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setError(null);
    try {
      const res = await api.get("/api/admin/get-dashboard-details");
      setData({ users: res.data.users, allRoutesCount: res.data.allRoutesCount ?? 0 });
    } catch (err) {
      setError(apiErrorMessage(err, "Failed to fetch dashboard details."));
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const rows = data
    ? [
        { label: "Sub Admins", icon: "bx-user-pin", tone: "primary" as const, ...data.users.subAdmin },
        { label: "Supervisors", icon: "bx-user-voice", tone: "info" as const, ...data.users.supervisor },
        { label: "Vendors", icon: "bx-store", tone: "success" as const, ...data.users.vendor },
      ]
    : [];

  return (
    <>
      <PageMeta title="Dashboard | DholpurFresh" description="Admin dashboard" />
      <PageBreadcrumb pageTitle="Dashboard" />

      {error && <ErrorAlert message={error} onRetry={load} />}
      {!data && !error && <LoadingCard />}

      {data && (
        <>
          <div className="row">
            <div className="col-xl-4 mb-4">
              <WelcomeCard
                name={account?.user.name}
                role={ROLE_LABELS[account?.user.role ?? ""] ?? "Admin"}
                subtitle="DholpurFresh admin panel"
                stats={[
                  { label: "Routes", value: formatNumber(data.allRoutesCount) },
                  { label: "Sub Admins", value: formatNumber(data.users.subAdmin.total) },
                ]}
                action={
                  <Link to="/admin/onboard-sub-admin" className="btn btn-primary btn-sm">
                    Onboard Sub Admin <i className="mdi mdi-arrow-right ms-1" />
                  </Link>
                }
              />
            </div>
            <div className="col-xl-8">
              <div className="row">
                {rows.map((row) => (
                  <div className="col-md-4 mb-4" key={row.label}>
                    <StatCard
                      label={`Total ${row.label}`}
                      value={formatNumber(row.total)}
                      icon={row.icon}
                      tone={row.tone}
                      hint={
                        <>
                          <span className="text-success fw-medium">{formatNumber(row.active)} active</span>
                          <span className="mx-1">·</span>
                          <span className="text-danger fw-medium">{formatNumber(row.inactive)} inactive</span>
                        </>
                      }
                    />
                  </div>
                ))}
              </div>
              <div className="card">
                <div className="card-body">
                  <h4 className="card-title mb-3">Accounts by status</h4>
                  <ActiveInactiveChart groups={rows.map((r) => ({ label: r.label, active: r.active, inactive: r.inactive }))} />
                </div>
              </div>
            </div>
          </div>

          <div className="row">
            <div className="col-lg-8 mb-4">
              <div className="card h-100">
                <div className="card-body">
                  <h4 className="card-title mb-3">Account health</h4>
                  <div className="table-responsive">
                    <table className="table align-middle table-nowrap mb-0">
                      <thead className="table-light">
                        <tr>
                          <th>Role</th>
                          <th>Total</th>
                          <th>Active</th>
                          <th>Inactive</th>
                          <th style={{ width: "35%" }}>Active share</th>
                        </tr>
                      </thead>
                      <tbody>
                        {rows.map((row) => {
                          const pct = row.total ? Math.round((row.active / row.total) * 100) : 0;
                          return (
                            <tr key={row.label}>
                              <td>
                                <span className={`badge rounded-pill bg-${row.tone}-subtle text-${row.tone} font-size-12`}>
                                  <i className={`bx ${row.icon} me-1`} />
                                  {row.label}
                                </span>
                              </td>
                              <td className="fw-semibold">{formatNumber(row.total)}</td>
                              <td className="text-success">{formatNumber(row.active)}</td>
                              <td className="text-danger">{formatNumber(row.inactive)}</td>
                              <td>
                                <div className="d-flex align-items-center gap-2">
                                  <div className="progress progress-sm flex-grow-1">
                                    <div className={`progress-bar bg-${row.tone}`} style={{ width: `${pct}%` }} />
                                  </div>
                                  <span className="text-muted font-size-12">{pct}%</span>
                                </div>
                              </td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
            <div className="col-lg-4 mb-4">
              <div className="card h-100">
                <div className="card-body">
                  <h4 className="card-title mb-3">Quick links</h4>
                  <div className="list-group list-group-flush">
                    {[
                      { to: "/admin/all-sub-admins", icon: "bx-user-pin", label: "All Sub Admins" },
                      { to: "/admin/tree-formation", icon: "bx-sitemap", label: "Tree Formation" },
                      { to: "/admin/issued-assets-report", icon: "bx-package", label: "Issued Assets" },
                      { to: "/admin/manage-routes", icon: "bx-map-alt", label: "Manage Routes" },
                      { to: "/admin/history", icon: "bx-history", label: "History" },
                    ].map((link) => (
                      <Link key={link.to} to={link.to} className="list-group-item list-group-item-action d-flex align-items-center">
                        <i className={`bx ${link.icon} font-size-18 text-primary me-3`} />
                        {link.label}
                        <i className="mdi mdi-chevron-right ms-auto text-muted" />
                      </Link>
                    ))}
                  </div>
                </div>
              </div>
            </div>
          </div>
        </>
      )}
    </>
  );
}
