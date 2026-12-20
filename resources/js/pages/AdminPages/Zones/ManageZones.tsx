import { useCallback, useEffect, useState } from "react";
import api, { apiErrorMessage } from "@/lib/api";
import DataTable from "@/skote/DataTable";
import { recordStatusColumn, useRecordActions } from "@/skote/recordActions";
import { FormField } from "@/skote/form";
import { ErrorAlert, LoadingCard } from "@/skote/widgets";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import PageMeta from "../../../components/common/PageMeta";

interface Zone {
  _id: number;
  name: string;
  subAdminCount: number;
  disabled?: boolean;
  deleted?: boolean;
}

/** Admin: the master zone list that Sub Admins are given zones from. */
export default function ManageZones() {
  const [zones, setZones] = useState<Zone[] | null>(null);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState<{ ok: boolean; text: string } | null>(null);
  const [name, setName] = useState("");
  const [editing, setEditing] = useState<Zone | null>(null);
  const [busy, setBusy] = useState(false);

  const records = useRecordActions<Zone>({
    type: "zones",
    label: (z) => `Zone ${z.name}`,
    disableHint: "It can no longer be given to Sub Admins. Those who already have it keep it.",
  });
  const { showDeleted, version } = records;

  const load = useCallback(async () => {
    setError("");
    try {
      const res = await api.get("/api/admin/get-all-zones", { params: showDeleted ? { deleted: 1 } : {} });
      setZones(res.data.zones ?? []);
    } catch (err) {
      setError(apiErrorMessage(err, "Could not load the zones."));
    }
  }, [showDeleted]);

  useEffect(() => {
    load();
  }, [load, version]);

  const reset = () => {
    setEditing(null);
    setName("");
  };

  const run = async (action: () => Promise<{ data: { message: string } }>, fallback: string) => {
    setBusy(true);
    setNotice(null);
    try {
      const res = await action();
      setNotice({ ok: true, text: res.data.message });
      reset();
      await load();
    } catch (err) {
      setNotice({ ok: false, text: apiErrorMessage(err, fallback) });
    } finally {
      setBusy(false);
    }
  };

  const save = (e: React.FormEvent) => {
    e.preventDefault();
    run(() => (editing ? api.put(`/api/admin/edit-zone/${editing._id}`, { name }) : api.post("/api/admin/add-zone", { name })), "Could not save the zone.");
  };

  return (
    <>
      <PageMeta title="Manage Zones | DholpurFresh" description="Zones given to Sub Admins" />
      <PageBreadcrumb pageTitle="Manage Zones" />
      {notice && (
        <div className={`alert ${notice.ok ? "alert-success" : "alert-danger"}`} role="alert">
          {notice.text}
        </div>
      )}
      <div className="row">
        <div className="col-xl-4">
          <div className="card">
            <div className="card-body">
              <h4 className="card-title">{editing ? "Edit zone" : "Add zone"}</h4>
              <p className="card-title-desc">Every Sub Admin has at least one zone. Several Sub Admins can share a zone.</p>
              <form onSubmit={save}>
                <FormField label="Zone name" htmlFor="zone-name" required>
                  <input id="zone-name" className="form-control" maxLength={100} placeholder="e.g. 1" value={name} onChange={(e) => setName(e.target.value)} required />
                </FormField>
                <div className="d-flex gap-2">
                  <button type="submit" className="btn btn-primary" disabled={busy || !name.trim()}>
                    {editing ? "Save changes" : "Add zone"}
                  </button>
                  {editing && (
                    <button type="button" className="btn btn-light" onClick={reset}>
                      Cancel
                    </button>
                  )}
                </div>
              </form>
            </div>
          </div>
        </div>
        <div className="col-xl-8">
          {error && <ErrorAlert message={error} onRetry={load} />}
          {!zones && !error && <LoadingCard />}
          {zones && (
            <div className="card">
              <div className="card-body">
                <h4 className="card-title mb-3">Zones</h4>
                <DataTable<Zone>
                  id="admin-zones"
                  rows={zones}
                  rowKey={(z) => z._id}
                  emptyMessage={showDeleted ? "No deleted zones." : "No zones yet."}
                  toolbar={records.toggle}
                  columns={[
                    { key: "name", header: "Zone" },
                    { key: "subAdminCount", header: "Sub Admins", align: "center" },
                    recordStatusColumn<Zone>(),
                    {
                      key: "actions",
                      header: "Action",
                      sortable: false,
                      searchable: false,
                      render: (z) =>
                        records.buttons(z, {
                          onEdit: () => {
                            setEditing(z);
                            setName(z.name);
                          },
                        }),
                    },
                  ]}
                />
              </div>
            </div>
          )}
        </div>
      </div>
      {records.element}
    </>
  );
}
