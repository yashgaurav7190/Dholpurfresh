import { useEffect, useState } from "react";
import { Link } from "react-router";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import PageMeta from "../../../components/common/PageMeta";
import Toast from "@/skote/Toast";
import DataTable from "@/skote/DataTable";
import { contactColumn, nameColumn, routeBadge, uniqueIdColumn } from "@/skote/personColumns";
import { recordStatusColumn, useRecordActions } from "@/skote/recordActions";
import api, { apiErrorMessage } from "@/lib/api";
import { ErrorAlert, LoadingCard, StatCard } from "@/skote/widgets";
import { useAccount } from "@/skote/SkoteShell";
import { compactAddressColumn, subAdminColumn, useAdminList, useSubAdminFilter, type TeamMember } from "./teamShared";
import { EditSupervisorModal, type EditableSupervisor } from "../../SubAdminPages/AllSupervisors/SupervisorsList";

interface SupervisorRow extends TeamMember {
  supervisorId: string;
  supervisorRoutes?: (string | number)[];
  /** Vendors under this supervisor. */
  vendorCount?: number;
}

/** Admin: every supervisor with their Sub Admin, routes and vendor count. */
export default function AdminAllSupervisors() {
  const records = useRecordActions<SupervisorRow>({ type: "supervisors", label: (r) => r.name, disableHint: "They are signed out and can't sign in until enabled again." });
  const [editing, setEditing] = useState<SupervisorRow | null>(null);
  const [saving, setSaving] = useState(false);
  const [saveError, setSaveError] = useState("");
  const [saved, setSaved] = useState("");
  // The Node API returned this list under "vendors"; kept for compatibility.
  const { rows, error, load } = useAdminList<SupervisorRow>("/api/admin/get-all-supervisors", "vendors", records.showDeleted);
  const { filtered, controls } = useSubAdminFilter(rows);
  const account = useAccount();
  const { version } = records;

  useEffect(() => {
    if (version > 0) load();
  }, [version, load]);

  const canManage = !!account?.permissions.includes("supervisors.manage");
  const canOnboard = !!account?.permissions.includes("team.onboard-any");

  const active = rows ?? [];
  const withoutRoutes = active.filter((s) => !s.supervisorRoutes?.length).length;
  const unlinked = active.filter((s) => !s.subAdmin).length;

  const startEdit = (row: SupervisorRow) => {
    setSaveError("");
    setEditing(row);
  };

  const save = async (updated: EditableSupervisor) => {
    setSaving(true);
    setSaveError("");
    try {
      await api.put(`/api/sub-admin/update-supervisor/${updated._id}`, updated, { headers: { "X-Sub-Admin-Id": "" } });
      setEditing(null);
      setSaved("Supervisor updated successfully!");
      await load();
    } catch (err) {
      setSaveError(apiErrorMessage(err, "Failed to update the supervisor."));
    } finally {
      setSaving(false);
    }
  };

  return (
    <>
      <PageMeta title="All Supervisors | DholpurFresh" description="All supervisors with their Sub Admin and routes" />
      <PageBreadcrumb pageTitle="All Supervisors" />

      {error && <ErrorAlert message={error} onRetry={load} />}
      {!rows && !error && <LoadingCard />}

      {rows && (
        <>
          <div className="row">
            <div className="col-md-4 mb-4">
              <StatCard label={records.showDeleted ? "Deleted supervisors" : "Supervisors"} value={active.length} icon="bx-user-voice" />
            </div>
            <div className="col-md-4 mb-4">
              <StatCard label="Without routes" value={withoutRoutes} icon="bx-map-alt" tone={withoutRoutes ? "warning" : "success"} hint="They see no vendors until routes are assigned." />
            </div>
            <div className="col-md-4 mb-4">
              <StatCard label="Not linked to a Sub Admin" value={unlinked} icon="bx-unlink" tone={unlinked ? "danger" : "success"} />
            </div>
          </div>

          <div className="card">
            <div className="card-body">
              <div className="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                <div>
                  <h4 className="card-title">Supervisors</h4>
                  <p className="card-title-desc mb-0">Each supervisor belongs to a Sub Admin and has the vendors under them.</p>
                </div>
                {canOnboard && (
                  <Link to="/admin/onboard-supervisor" className="btn btn-primary btn-sm">
                    <i className="bx bx-plus me-1" /> Onboard supervisor
                  </Link>
                )}
              </div>
              <DataTable<SupervisorRow>
                id="admin-all-supervisors"
                rows={filtered}
                rowKey={(r) => r._id}
                emptyMessage="No supervisors found."
                toolbar={<div className="d-flex flex-wrap align-items-center gap-2">{controls}{records.toggle}</div>}
                columns={[
                  nameColumn<SupervisorRow>("Supervisor", (r) => `ID ${r.supervisorId}`),
                  uniqueIdColumn<SupervisorRow>(),
                  subAdminColumn<SupervisorRow>(),
                  {
                    key: "routes",
                    header: "Routes",
                    priority: 1,
                    value: (r) => (r.supervisorRoutes ?? []).join(" "),
                    render: (r) =>
                      r.supervisorRoutes?.length ? (
                        <div className="d-flex flex-wrap gap-1">
                          {r.supervisorRoutes.map((route) => (
                            <span key={String(route)}>{routeBadge(route)}</span>
                          ))}
                        </div>
                      ) : (
                        <span className="badge bg-warning-subtle text-warning">No routes</span>
                      ),
                  },
                  {
                    key: "vendorCount",
                    header: "Vendors",
                    align: "center",
                    value: (r) => r.vendorCount ?? 0,
                    render: (r) => (
                      <span className={`badge rounded-pill font-size-12 ${r.vendorCount ? "bg-info-subtle text-info" : "bg-light text-muted"}`}>{r.vendorCount ?? 0}</span>
                    ),
                  },
                  contactColumn<SupervisorRow>(),
                  compactAddressColumn<SupervisorRow>(),
                  recordStatusColumn<SupervisorRow>(),
                  ...(canManage
                    ? [{ key: "actions", header: "Action", sortable: false, searchable: false, render: (r: SupervisorRow) => records.buttons(r, { onEdit: () => startEdit(r) }) }]
                    : []),
                ]}
              />
            </div>
          </div>
        </>
      )}
      {records.element}
      <EditSupervisorModal
        open={!!editing}
        onClose={() => setEditing(null)}
        supervisor={editing as unknown as EditableSupervisor | null}
        onEdit={save}
        saving={saving}
        error={saveError}
      />
      <Toast message={saved} onClose={() => setSaved("")} />
    </>
  );
}
