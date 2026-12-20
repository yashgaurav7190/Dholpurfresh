import { useCallback, useEffect, useState } from "react";
import api, { apiErrorMessage } from "@/lib/api";
import PageMeta from "../../components/common/PageMeta";
import PageBreadcrumb from "../../components/common/PageBreadCrumb";
import { uniqueIdColumn } from "@/skote/personColumns";
import UserImportCard from "@/skote/UserImportCard";
import { ErrorAlert, initials, LoadingCard } from "@/skote/widgets";
import DataTable from "@/skote/DataTable";
import { recordStatusColumn, useRecordActions } from "@/skote/recordActions";

interface AdminRow {
  _id: number;
  name: string;
  email: string;
  phoneNo: string;
  role: "Admin" | "SuperAdmin";
  disabled: boolean;
  deleted?: boolean;
  lastLogin: string | null;
}

interface FormState {
  name: string;
  email: string;
  phone: string;
}

const EMPTY: FormState = { name: "", email: "", phone: "" };

function formatDate(value: string | null) {
  if (!value) return "Never";
  return new Intl.DateTimeFormat("en-IN", { dateStyle: "medium", timeStyle: "short" }).format(new Date(value));
}

/** Super Admin: create, edit, enable, disable, delete and restore Admin accounts. */
export default function Admins() {
  const [admins, setAdmins] = useState<AdminRow[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [form, setForm] = useState<FormState>(EMPTY);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState<{ ok: boolean; text: string } | null>(null);

  const records = useRecordActions<AdminRow>({ type: "admins", label: (a) => a.name, disableHint: "They are signed out and can't sign in until enabled again." });
  const { showDeleted, version } = records;

  const load = useCallback(async () => {
    setError(null);
    try {
      const res = await api.get("/api/super-admin/admins", { params: showDeleted ? { deleted: 1 } : {} });
      setAdmins(res.data.admins);
    } catch (err) {
      setError(apiErrorMessage(err, "Failed to load admins."));
    }
  }, [showDeleted]);

  useEffect(() => {
    load();
  }, [load, version]);

  const startEdit = (admin: AdminRow) => {
    setEditingId(admin._id);
    setForm({ name: admin.name, email: admin.email, phone: admin.phoneNo });
    setNotice(null);
  };

  const resetForm = () => {
    setEditingId(null);
    setForm(EMPTY);
  };

  const save = async (event: React.FormEvent) => {
    event.preventDefault();
    setSaving(true);
    setNotice(null);
    try {
      if (editingId) {
        await api.put(`/api/super-admin/admins/${editingId}`, { name: form.name, email: form.email, phoneNo: form.phone });
        setNotice({ ok: true, text: "Admin updated." });
      } else {
        await api.post("/api/super-admin/admins", { name: form.name, email: form.email, phoneNumber: form.phone });
        setNotice({ ok: true, text: "Admin created. They can sign in with an emailed OTP." });
      }
      resetForm();
      await load();
    } catch (err) {
      setNotice({ ok: false, text: apiErrorMessage(err, "Could not save the admin.") });
    } finally {
      setSaving(false);
    }
  };

  return (
    <>
      <PageMeta title="Admins | DholpurFresh" description="Manage admin accounts" />
      <PageBreadcrumb pageTitle="Admins" />

      {notice && (
        <div className={`alert ${notice.ok ? "alert-success" : "alert-danger"}`} role="alert">
          {notice.text}
        </div>
      )}

      <div className="row">
        <div className="col-xl-4 mb-4">
          <div className="card">
            <div className="card-body">
              <h4 className="card-title">{editingId ? "Edit admin" : "Add admin"}</h4>
              <p className="card-title-desc">
                {editingId ? "Update this admin's details." : "New admins sign in with an OTP sent to this email."}
              </p>
              <form onSubmit={save}>
                <div className="mb-3">
                  <label className="form-label" htmlFor="admin-name">
                    Full name
                  </label>
                  <input
                    id="admin-name"
                    className="form-control"
                    value={form.name}
                    onChange={(e) => setForm({ ...form, name: e.target.value })}
                    required
                  />
                </div>
                <div className="mb-3">
                  <label className="form-label" htmlFor="admin-email">
                    Email
                  </label>
                  <input
                    id="admin-email"
                    type="email"
                    className="form-control"
                    value={form.email}
                    onChange={(e) => setForm({ ...form, email: e.target.value })}
                    required
                  />
                </div>
                <div className="mb-3">
                  <label className="form-label" htmlFor="admin-phone">
                    Phone number
                  </label>
                  <input
                    id="admin-phone"
                    className="form-control"
                    inputMode="tel"
                    placeholder="10 digits"
                    value={form.phone}
                    onChange={(e) => setForm({ ...form, phone: e.target.value })}
                    required
                  />
                </div>
                <div className="d-flex gap-2">
                  <button type="submit" className="btn btn-primary" disabled={saving}>
                    {saving ? <span className="spinner-border spinner-border-sm" /> : editingId ? "Save changes" : "Create admin"}
                  </button>
                  {editingId && (
                    <button type="button" className="btn btn-light" onClick={resetForm}>
                      Cancel
                    </button>
                  )}
                </div>
              </form>
            </div>
          </div>
        </div>

        <div className="col-xl-8 mb-4">
          {error && <ErrorAlert message={error} onRetry={load} />}
          {!admins && !error && <LoadingCard />}
          {admins && (
            <div className="card">
              <div className="card-body">
                <h4 className="card-title">Admin accounts</h4>
                <p className="card-title-desc">Super Admin accounts are protected and can't be edited here.</p>
                <DataTable<AdminRow>
                  id="super-admin-admins"
                  rows={admins}
                  rowKey={(a) => a._id}
                  emptyMessage={showDeleted ? "No deleted admins." : "No admins yet."}
                  toolbar={records.toggle}
                  columns={[
                    {
                      key: "name",
                      header: "Admin",
                      value: (a) => `${a.name} ${a.email} ${a.phoneNo}`,
                      hideable: false,
                      render: (admin) => (
                        <div className="d-flex align-items-center">
                          <div className="avatar-xs me-2">
                            <span className="avatar-title rounded-circle bg-primary-subtle text-primary font-size-12">
                              {initials(admin.name)}
                            </span>
                          </div>
                          <div className="df-min-w-0">
                            <h5 className="font-size-14 mb-0 text-truncate">{admin.name}</h5>
                            <span className="text-muted font-size-12">
                              {admin.email} · {admin.phoneNo}
                            </span>
                          </div>
                        </div>
                      ),
                    },
                    uniqueIdColumn<AdminRow>(),
                    {
                      key: "role",
                      header: "Role",
                      priority: 2,
                      render: (admin) => (
                        <span
                          className={`badge rounded-pill font-size-12 ${
                            admin.role === "SuperAdmin" ? "bg-warning-subtle text-warning" : "bg-info-subtle text-info"
                          }`}
                        >
                          {admin.role === "SuperAdmin" ? "Super Admin" : "Admin"}
                        </span>
                      ),
                    },
                    recordStatusColumn<AdminRow>(),
                    {
                      key: "lastLogin",
                      header: "Last login",
                      priority: 3,
                      value: (a) => a.lastLogin ?? "",
                      render: (admin) => <span className="text-muted font-size-13">{formatDate(admin.lastLogin)}</span>,
                    },
                    {
                      key: "actions",
                      header: "Actions",
                      align: "end",
                      sortable: false,
                      searchable: false,
                      render: (admin) =>
                        admin.role === "Admin" ? (
                          <div className="d-inline-flex">{records.buttons(admin, { onEdit: () => startEdit(admin) })}</div>
                        ) : (
                          <span className="text-muted font-size-12">Protected</span>
                        ),
                    },
                  ]}
                />
              </div>
            </div>
          )}
        </div>
      </div>

      {records.element}

      <UserImportCard
        entity="admins"
        endpoint="/api/super-admin/admins/import"
        onImported={load}
        columns={[
          { header: "Name", required: true, example: "Asha Sharma" },
          { header: "Email", required: true, example: "admin@example.com", hint: "Required, unique" },
          { header: "Phone Number", required: true, example: "9876543210", hint: "Required, 10 digits (optionally +91 first)" },
          { header: "Nick Name", example: "Asha" },
          { header: "Address Line", example: "Main Road" },
          { header: "City", example: "Dholpur" },
          { header: "State", example: "Rajasthan" },
          { header: "Pincode", example: "328001", hint: "Optional, 6 digits" },
        ]}
      />
    </>
  );
}
