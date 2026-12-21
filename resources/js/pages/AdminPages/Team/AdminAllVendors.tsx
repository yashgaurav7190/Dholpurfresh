import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import PageMeta from "../../../components/common/PageMeta";
import Toast from "@/skote/Toast";
import { Modal } from "../../../components/ui/modal";
import DataTable from "@/skote/DataTable";
import { contactColumn, nameColumn, routeBadge, uniqueIdColumn } from "@/skote/personColumns";
import { recordStatusColumn, useRecordActions } from "@/skote/recordActions";
import api, { apiErrorMessage } from "@/lib/api";
import { ErrorAlert, LoadingCard, StatCard } from "@/skote/widgets";
import { useAccount } from "@/skote/SkoteShell";
import { compactAddressColumn, subAdminColumn, useAdminList, useSubAdminFilter, type TeamMember } from "./teamShared";
import { EditVendorModal, type EditableVendor } from "../../SubAdminPages/AllVendors/VendorsList";

interface VendorRow extends TeamMember {
  vendorId: string;
  route: string | number | null;
  /** The vendor's supervisor; for vendors without one, those who see it by route. */
  supervisors?: { _id: number; name: string; supervisorId: string }[];
}

/** Admin: every vendor with its Sub Admin and the supervisors who see it. */
export default function AdminAllVendors() {
  const records = useRecordActions<VendorRow>({ type: "vendors", label: (r) => r.name, disableHint: "They are signed out and can't sign in until enabled again." });
  const [editing, setEditing] = useState<VendorRow | null>(null);
  const [saving, setSaving] = useState(false);
  const [saveError, setSaveError] = useState("");
  const [saved, setSaved] = useState("");
  const { rows, error, load } = useAdminList<VendorRow>("/api/admin/get-all-vendors", "vendors", records.showDeleted);
  const { filtered, controls } = useSubAdminFilter(rows);
  const [coverage, setCoverage] = useState("");
  const account = useAccount();
  const { version } = records;
  const [enableAllOpen, setEnableAllOpen] = useState(false);
  const [enablingAll, setEnablingAll] = useState(false);
  const [enableAllError, setEnableAllError] = useState("");

  useEffect(() => {
    if (version > 0) load();
  }, [version, load]);

  const canManage = !!account?.permissions.includes("vendors.manage");
  const canOnboard = !!account?.permissions.includes("team.onboard-any");

  const visible = useMemo(
    () => filtered.filter((v) => !coverage || (coverage === "none" ? !v.supervisors?.length : !!v.supervisors?.length)),
    [filtered, coverage],
  );
  const active = rows ?? [];
  const uncovered = active.filter((v) => !v.supervisors?.length).length;
  const unlinked = active.filter((v) => !v.subAdmin).length;

  const disabledCount = records.showDeleted ? 0 : active.filter((v) => v.disabled).length;
  const canEnableAll = !!account?.permissions.includes("vendors.enable-all") && !records.showDeleted;

  const enableAll = async () => {
    setEnablingAll(true);
    setEnableAllError("");
    try {
      const res = await api.post("/api/super-admin/vendors/enable-all");
      setEnableAllOpen(false);
      setSaved(res.data.message);
      await load();
    } catch (err) {
      setEnableAllError(apiErrorMessage(err, "Could not enable the vendors."));
    } finally {
      setEnablingAll(false);
    }
  };

  const startEdit = (row: VendorRow) => {
    setSaveError("");
    setEditing(row);
  };

  const save = async (updated: EditableVendor) => {
    setSaving(true);
    setSaveError("");
    try {
      await api.put(`/api/sub-admin/update-vendor/${updated._id}`, updated, { headers: { "X-Sub-Admin-Id": "" } });
      setEditing(null);
      setSaved("Vendor updated successfully!");
      await load();
    } catch (err) {
      setSaveError(apiErrorMessage(err, "Failed to update the vendor."));
    } finally {
      setSaving(false);
    }
  };

  return (
    <>
      <PageMeta title="All Vendors | DholpurFresh" description="All vendors with their Sub Admin and supervisors" />
      <PageBreadcrumb pageTitle="All Vendors" />

      {error && <ErrorAlert message={error} onRetry={load} />}
      {!rows && !error && <LoadingCard />}

      {rows && (
        <>
          <div className="row">
            <div className="col-md-4 mb-4">
              <StatCard label={records.showDeleted ? "Deleted vendors" : "Vendors"} value={active.length} icon="bx-store" />
            </div>
            <div className="col-md-4 mb-4">
              <StatCard label="Without a supervisor" value={uncovered} icon="bx-error" tone={uncovered ? "warning" : "success"} hint="Edit the vendor to choose one." />
            </div>
            <div className="col-md-4 mb-4">
              <StatCard label="Not linked to a Sub Admin" value={unlinked} icon="bx-unlink" tone={unlinked ? "danger" : "success"} />
            </div>
          </div>

          <div className="card">
            <div className="card-body">
              <div className="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                <div>
                  <h4 className="card-title">Vendors</h4>
                  <p className="card-title-desc mb-0">
                    Each vendor is under one supervisor, who belongs to a Sub Admin.
                  </p>
                </div>
                <div className="d-flex flex-wrap gap-2">
                  {canEnableAll && (
                    <button
                      type="button"
                      className="btn btn-success btn-sm"
                      disabled={disabledCount === 0}
                      onClick={() => {
                        setEnableAllError("");
                        setEnableAllOpen(true);
                      }}
                    >
                      <i className="bx bx-check-double me-1" /> Enable all vendors{disabledCount > 0 && ` (${disabledCount})`}
                    </button>
                  )}
                  {canOnboard && (
                    <Link to="/admin/onboard-vendor" className="btn btn-primary btn-sm">
                      <i className="bx bx-plus me-1" /> Onboard vendor
                    </Link>
                  )}
                </div>
              </div>
              <DataTable<VendorRow>
                id="admin-all-vendors"
                rows={visible}
                rowKey={(r) => r._id}
                emptyMessage="No vendors found."
                toolbar={
                  <div className="d-flex flex-wrap align-items-center gap-2">
                    {controls}
                    {records.toggle}
                    <select className="form-select form-select-sm w-auto" value={coverage} onChange={(e) => setCoverage(e.target.value)} aria-label="Filter by supervisor coverage">
                      <option value="">Any supervisor coverage</option>
                      <option value="covered">Has a supervisor</option>
                      <option value="none">No supervisor</option>
                    </select>
                  </div>
                }
                columns={[
                  nameColumn<VendorRow>("Vendor", (r) => `VLC ${r.vendorId}`),
                  uniqueIdColumn<VendorRow>(),
                  subAdminColumn<VendorRow>(),
                  { key: "route", header: "Route", priority: 2, value: (r) => r.route ?? "", render: (r) => routeBadge(r.route) },
                  {
                    key: "supervisors",
                    header: "Supervisor(s)",
                    priority: 1,
                    value: (r) => (r.supervisors ?? []).map((s) => `${s.name} ${s.supervisorId}`).join(" "),
                    render: (r) =>
                      r.supervisors?.length ? (
                        r.supervisors.map((s) => (
                          <span key={s._id} className="d-block">
                            {s.name} <span className="text-muted font-size-12">({s.supervisorId})</span>
                          </span>
                        ))
                      ) : (
                        <span className="badge bg-warning-subtle text-warning">No supervisor</span>
                      ),
                  },
                  contactColumn<VendorRow>(),
                  compactAddressColumn<VendorRow>(),
                  recordStatusColumn<VendorRow>(),
                  ...(canManage
                    ? [{ key: "actions", header: "Action", sortable: false, searchable: false, render: (r: VendorRow) => records.buttons(r, { onEdit: () => startEdit(r) }) }]
                    : []),
                ]}
              />
            </div>
          </div>
        </>
      )}
      {records.element}
      <Modal
        open={enableAllOpen}
        onClose={() => !enablingAll && setEnableAllOpen(false)}
        title="Enable all vendors?"
        footer={
          <>
            <button type="button" className="btn btn-light" onClick={() => setEnableAllOpen(false)} disabled={enablingAll}>
              Cancel
            </button>
            <button type="button" className="btn btn-success" onClick={enableAll} disabled={enablingAll}>
              {enablingAll && <span className="spinner-border spinner-border-sm me-1" />}
              Enable all
            </button>
          </>
        }
      >
        <p className="mb-0">
          {disabledCount} disabled vendor(s) of every Sub Admin will be enabled, whatever filter is chosen in the list. Deleted vendors are not changed.
        </p>
        {enableAllError && <div className="alert alert-danger mt-3 mb-0">{enableAllError}</div>}
      </Modal>
      <EditVendorModal
        open={!!editing}
        onClose={() => setEditing(null)}
        vendor={editing as unknown as EditableVendor | null}
        onEdit={save}
        saving={saving}
        error={saveError}
        subAdminId={editing?.subAdmin ? String(editing.subAdmin._id) : ""}
      />
      <Toast message={saved} onClose={() => setSaved("")} />
    </>
  );
}
