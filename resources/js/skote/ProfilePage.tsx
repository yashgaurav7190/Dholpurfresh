import UniqueId from "@/skote/UniqueId";
import { useEffect, useState, type ReactNode } from "react";
import api, { apiErrorMessage } from "@/lib/api";
import PageMeta from "../components/common/PageMeta";
import PageBreadcrumb from "../components/common/PageBreadCrumb";
import DataTable from "./DataTable";
import { routeBadge } from "./personColumns";
import SecurityCard from "./SecurityCard";
import { useAccount } from "./SkoteShell";
import { ErrorAlert, formatNumber, initials, LoadingCard, type Tone } from "./widgets";

/**
 * "My Profile" for every area: a header card (name, role, status, key figures),
 * personal information beside the Security card (password, 2FA, passkeys), and a
 * full-width recent-activity table.
 */
type Area = "admin" | "sub-admin" | "supervisor";

interface Profile {
  _id: number;
  uniqueId?: string;
  name: string;
  nickName?: string | null;
  email: string;
  phoneNo?: string;
  role: string;
  zone?: string | null;
  vendorId?: string | null;
  supervisorId?: string | null;
  supervisorRoutes?: (string | number)[];
  address?: { addressLine?: string | null; city?: string | null; state?: string | null; pincode?: string | null };
  disabled?: boolean;
  lastLogin?: string | null;
  createdAt?: string | null;
}

interface Stat {
  label: string;
  value: ReactNode;
  icon: string;
  tone: Tone;
}

interface HistoryEvent {
  _id: number;
  createdAt: string;
  message: string | null;
  actionType: string;
  targetType: string | null;
}

const ROLE_LABELS: Record<string, string> = {
  SuperAdmin: "Super Admin",
  Admin: "Admin",
  SubAdmin: "Sub Admin",
  Supervisor: "Supervisor",
  Vendor: "Vendor",
};

const ACTION_TONE: Record<string, string> = {
  CREATE: "success",
  UPDATE: "info",
  DELETE: "danger",
  DISABLE: "danger",
  ENABLE: "success",
  LOGIN: "primary",
  LOGOUT: "secondary",
  ACCESS: "secondary",
};

function formatDateTime(value?: string | null) {
  if (!value) return "—";
  return new Intl.DateTimeFormat("en-IN", { dateStyle: "medium", timeStyle: "short" }).format(new Date(value));
}

function formatDate(value?: string | null) {
  if (!value) return "—";
  return new Intl.DateTimeFormat("en-IN", { dateStyle: "medium" }).format(new Date(value));
}

async function loadStats(area: Area): Promise<Stat[]> {
  if (area === "admin") {
    const { data } = await api.get("/api/admin/get-dashboard-details");
    return [
      { label: "Sub Admins", value: formatNumber(data.users?.subAdmin?.total), icon: "bx-user-pin", tone: "primary" },
      { label: "Supervisors", value: formatNumber(data.users?.supervisor?.total), icon: "bx-user-voice", tone: "info" },
      { label: "Vendors", value: formatNumber(data.users?.vendor?.total), icon: "bx-store", tone: "success" },
    ];
  }
  if (area === "sub-admin") {
    const { data } = await api.get("/api/sub-admin/get-dashboard-details");
    return [
      { label: "Supervisors", value: formatNumber(data.allSupervisorCount), icon: "bx-user-voice", tone: "info" },
      { label: "Vendors", value: formatNumber(data.allVendorsCount), icon: "bx-store", tone: "success" },
      { label: "Milk uploaded", value: `${formatNumber(data.totalmilkWeightSum, 2)} L`, icon: "bx-droplet", tone: "primary" },
    ];
  }
  const { data } = await api.get("/api/supervisor/get-dashboard-details");
  return [
    { label: "My routes", value: formatNumber(data.supervisorRoutes?.length ?? 0), icon: "bx-map-alt", tone: "info" },
    { label: "Vendors", value: formatNumber(data.allVendorsCount), icon: "bx-store", tone: "success" },
    { label: "Milk collected", value: `${formatNumber(data.milkWeightSum, 2)} L`, icon: "bx-droplet", tone: "primary" },
  ];
}

export default function ProfilePage({ area }: { area: Area }) {
  const account = useAccount();
  const [profile, setProfile] = useState<Profile | null>(null);
  const [stats, setStats] = useState<Stat[] | null>(null);
  const [events, setEvents] = useState<HistoryEvent[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const canManageSecurity = account?.permissions.includes("security.manage") ?? false;
  const historyEndpoint = area === "admin" ? "/api/admin/history" : area === "sub-admin" ? "/api/sub-admin/history" : null;

  useEffect(() => {
    api
      .get(`/api/${area}/get-profile-details`)
      .then((res) => setProfile(res.data.profile))
      .catch((err) => setError(apiErrorMessage(err, "Failed to load your profile.")));
    loadStats(area)
      .then(setStats)
      .catch(() => setStats([]));
  }, [area]);

  useEffect(() => {
    if (!historyEndpoint || !profile) return;
    api
      .get(historyEndpoint, { params: { actorId: profile._id, limit: 50 } })
      .then((res) =>
        setEvents((res.data.events ?? []).filter((e: HistoryEvent) => e.actionType !== "ACCESS")),
      )
      .catch(() => setEvents([]));
  }, [historyEndpoint, profile]);

  return (
    <>
      <PageMeta title="Profile | DholpurFresh" description="Your DholpurFresh profile" />
      <PageBreadcrumb pageTitle="Profile" />

      {error && <ErrorAlert message={error} />}
      {!profile && !error && <LoadingCard />}

      {profile && (
        <div className="df-stack">
          <ProfileHeader profile={profile} stats={stats} />

          {/* Wrapped so df-stack's margin doesn't replace the row's negative one */}
          <div>
            <div className="row g-4">
              <div className={canManageSecurity ? "col-xl-4" : "col-12"}>
                <PersonalInformation profile={profile} area={area} />
              </div>
              {canManageSecurity && (
                <div className="col-xl-8">
                  <SecurityCard className="h-100 mb-0" />
                </div>
              )}
            </div>
          </div>

          {historyEndpoint ? (
            <div className="card">
              <div className="card-body">
                <h4 className="card-title mb-1">Recent activity</h4>
                <p className="card-title-desc">Your latest sign-ins and changes.</p>
                <DataTable<HistoryEvent>
                  id={`${area}-profile-activity`}
                  compact
                  rows={events ?? []}
                  loading={events === null}
                  rowKey={(e) => e._id}
                  emptyMessage="No activity recorded yet."
                  columns={[
                    { key: "message", header: "Activity", render: (e) => e.message ?? "-" },
                    {
                      key: "actionType",
                      header: "Action",
                      render: (e) => {
                        const tone = ACTION_TONE[e.actionType] ?? "secondary";
                        return <span className={`badge rounded-pill font-size-11 bg-${tone}-subtle text-${tone}`}>{e.actionType}</span>;
                      },
                    },
                    { key: "targetType", header: "Target", render: (e) => e.targetType ?? "-" },
                    { key: "createdAt", header: "Date", render: (e) => <span className="text-nowrap">{formatDateTime(e.createdAt)}</span> },
                  ]}
                />
              </div>
            </div>
          ) : (
            <div className="card">
              <div className="card-body">
                <h4 className="card-title mb-4">My routes</h4>
                {(profile.supervisorRoutes ?? []).length === 0 ? (
                  <p className="text-muted mb-0">No routes are assigned to you yet.</p>
                ) : (
                  <div className="d-flex flex-wrap gap-2">
                    {(profile.supervisorRoutes ?? []).map((r) => (
                      <span key={String(r)} className="font-size-14">
                        {routeBadge(r)}
                      </span>
                    ))}
                  </div>
                )}
              </div>
            </div>
          )}
        </div>
      )}
    </>
  );
}

/** Banner with the person's name, status and last sign-in, and their key figures. */
function ProfileHeader({ profile, stats }: { profile: Profile; stats: Stat[] | null }) {
  return (
    <div className="card overflow-hidden mb-0">
      <div className="df-profile-banner bg-primary-subtle">
        <img src="/skote/images/profile-img.png" alt="" />
      </div>
      <div className="card-body pt-3">
        <div className="d-flex flex-column flex-lg-row align-items-lg-end gap-4">
          <div className="d-flex flex-column flex-sm-row align-items-sm-end gap-3 flex-grow-1 df-min-w-0">
            <div className="avatar-lg flex-shrink-0 df-profile-avatar">
              <span className="avatar-title rounded-circle bg-primary text-white font-size-24 fw-semibold">{initials(profile.name)}</span>
            </div>
            <div className="df-min-w-0">
              <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h4 className="font-size-18 mb-0 text-break">{profile.name}</h4>
                <span className="badge bg-primary-subtle text-primary">{ROLE_LABELS[profile.role] ?? profile.role}</span>
                <span className={`badge ${profile.disabled ? "bg-danger-subtle text-danger" : "bg-success-subtle text-success"}`}>
                  {profile.disabled ? "Disabled" : "Active"}
                </span>
              </div>
              <div className="d-flex flex-wrap column-gap-3 text-muted">
                <span>
                  <i className="bx bx-time-five align-middle me-1" />
                  Last sign-in: {formatDateTime(profile.lastLogin)}
                </span>
                <span>
                  <i className="bx bx-calendar align-middle me-1" />
                  Member since {formatDate(profile.createdAt)}
                </span>
              </div>
            </div>
          </div>

          {stats && stats.length > 0 && (
            <div className="df-profile-stats">
              {stats.map((s) => (
                <div key={s.label}>
                  <h4 className="font-size-18 mb-1">{s.value}</h4>
                  <p className="text-muted mb-0 text-nowrap">
                    <i className={`bx ${s.icon} text-${s.tone} align-middle me-1 d-none d-sm-inline`} />
                    {s.label}
                  </p>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}

function PersonalInformation({ profile, area }: { profile: Profile; area: Area }) {
  const { address } = profile;
  const place = [address?.city, address?.state].filter(Boolean).join(", ");
  const fullAddress = [address?.addressLine, [place, address?.pincode].filter(Boolean).join(" - ")].filter(Boolean).join(", ");
  const manager = profile.role === "SuperAdmin" ? null : area === "admin" ? "the Super Admin" : area === "sub-admin" ? "an Admin" : "your Sub Admin";

  return (
    <div className="card h-100 mb-0">
      <div className="card-body">
        <h4 className="card-title mb-1">Personal information</h4>
        <p className="card-title-desc">{manager ? `To change these details, ask ${manager}.` : "Your contact details and user ID."}</p>
        <dl className="mb-0">
          <InfoRow icon="bx-envelope" label="Email">{profile.email}</InfoRow>
          <InfoRow icon="bx-phone" label="Mobile">{profile.phoneNo || "—"}</InfoRow>
          {profile.nickName && <InfoRow icon="bx-user" label="Nick name">{profile.nickName}</InfoRow>}
          {profile.zone && <InfoRow icon="bx-map-alt" label="Zone">{profile.zone}</InfoRow>}
          {profile.supervisorId && <InfoRow icon="bx-id-card" label="Supervisor ID">{profile.supervisorId}</InfoRow>}
          <InfoRow icon="bx-map" label="Address">{fullAddress || "—"}</InfoRow>
          {profile.uniqueId && (
            <InfoRow icon="bx-fingerprint" label="Unique ID" action={<CopyButton text={profile.uniqueId} />}>
              <UniqueId id={profile.uniqueId} />
            </InfoRow>
          )}
        </dl>
      </div>
    </div>
  );
}

function InfoRow({ icon, label, action, children }: { icon: string; label: string; action?: ReactNode; children: ReactNode }) {
  return (
    <div className="df-info-row">
      <i className={`bx ${icon} font-size-18 text-primary`} aria-hidden="true" />
      <div className="flex-grow-1 df-min-w-0">
        <dt className="text-muted fw-normal font-size-12">{label}</dt>
        <dd className="mb-0 fw-medium text-break">{children}</dd>
      </div>
      {action}
    </div>
  );
}

/** Hidden where the browser has no clipboard access (plain HTTP on another host). */
function CopyButton({ text }: { text: string }) {
  const [copied, setCopied] = useState(false);
  if (!navigator.clipboard) return null;
  const copy = () =>
    navigator.clipboard.writeText(text).then(
      () => {
        setCopied(true);
        window.setTimeout(() => setCopied(false), 2000);
      },
      () => undefined,
    );
  return (
    <button type="button" className="btn btn-light btn-sm flex-shrink-0" onClick={copy} title="Copy unique ID" aria-label={copied ? "Copied" : "Copy unique ID"}>
      <i className={`bx ${copied ? "bx-check text-success" : "bx-copy"}`} />
    </button>
  );
}
