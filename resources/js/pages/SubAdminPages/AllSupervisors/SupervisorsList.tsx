import { useEffect, useState } from "react";
import api from "@/lib/api";
import DataTable from "@/skote/DataTable";
import { addressColumns, contactColumn, nameColumn, routeBadge, statusColumn, uniqueIdColumn } from "@/skote/personColumns";
import { useRecordActions } from "@/skote/recordActions";
import MultiSelect from "../../../components/form/MultiSelect";
import { FormField, IconInput, MaxLengthInput } from "@/skote/form";
import Toast from "@/skote/Toast";
import { Modal } from "../../../components/ui/modal";

// Supervisor entity type
export interface EditableSupervisor {
  _id: string;
  name: string;
  supervisorId: string;
  email: string;
  phoneNo: string;
  disabled?: boolean;
  address: {
    addressLine: string;
    city: string;
    state: string;
    pincode: string;
  };
  supervisorRoutes: (string | number)[];
}

type Supervisor = EditableSupervisor;

/** Also used in the Admin area. */
export function EditSupervisorModal({
  open,
  onClose,
  supervisor,
  onEdit,
  saving,
  error,
}: {
  open: boolean;
  onClose: () => void;
  supervisor: Supervisor | null;
  onEdit: (updated: Supervisor) => void;
  saving: boolean;
  error?: string | null;
}) {
  const [form, setForm] = useState<Supervisor | null>(null);
  const [routes, setRoutes] = useState<string[]>([]);
  const [routesOptions, setRoutesOptions] = useState<{ value: string; text: string; disabled: boolean }[]>([]);
  const [loadingRoutes, setLoadingRoutes] = useState<boolean>(false);

  useEffect(() => {
    if (supervisor) {
      setForm({ ...supervisor });
      setRoutes(
        Array.isArray(supervisor.supervisorRoutes)
          ? supervisor.supervisorRoutes
              .filter((r) => typeof r === "string" || typeof r === "number")
              .map((r) => String(r))
          : []
      );
    } else {
      setForm(null);
      setRoutes([]);
    }
  }, [supervisor, open]);

  useEffect(() => {
    async function loadRoutes() {
      setLoadingRoutes(true);
      try {
        const response = await api.get(
          `/api/sub-admin/get-all-routes`,
          {
            headers: {
              "Content-Type": "application/json",
            },
          }
        );
        if (response.status === 200 && Array.isArray(response.data.routes)) {
          setRoutesOptions(
            response.data.routes.map((route: any) => ({
              value: String(route.route),
              text: `Route ${route.route}`,
              disabled: Boolean(route.disabled),
            }))
          );
        } else {
          setRoutesOptions([]);
        }
      } catch {
        setRoutesOptions([]);
      }
      setLoadingRoutes(false);
    }
    loadRoutes();
  }, []);

  // Field editing logic
  const handleChange = (label: keyof Supervisor, value: any) =>
    setForm((f) => (f ? { ...f, [label]: value } : f));

  const handleAddressChange = (label: keyof Supervisor["address"], value: string) =>
    setForm((f) =>
      f ? { ...f, address: { ...f.address, [label]: value } } : f
    );

  const handleRoutesChange = (selected: string[]) => {
    setRoutes(selected);
    setForm((f) =>
      f ? { ...f, supervisorRoutes: selected.map((r) => isNaN(Number(r)) ? r : Number(r)) } : f
    );
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (form) {
      // only filter out undefined/null; leave string/number as is
      const safeRoutes = routes
        .filter((r) => r && (typeof r === "string" || typeof r === "number"))
        .map((r) => isNaN(Number(r)) ? r : Number(r));
      onEdit({ ...form, supervisorRoutes: safeRoutes });
    }
  };

  if (!form) return null;

  return (
    <Modal
      open={open}
      onClose={onClose}
      title="Edit Supervisor"
      size="lg"
      footer={
        <>
          <button type="button" className="btn btn-light" onClick={onClose} disabled={saving}>
            Cancel
          </button>
          <button type="submit" form="edit-supervisor-form" className="btn btn-primary" disabled={saving}>
            {saving ? <span className="spinner-border spinner-border-sm me-1" /> : <i className="bx bx-save me-1" />}
            Save Changes
          </button>
        </>
      }
    >
      <form id="edit-supervisor-form" onSubmit={handleSubmit} autoComplete="off">
        <div className="row">
          <div className="col-md-6">
            <FormField label="Name" htmlFor="es-name" required>
              <IconInput id="es-name" icon="bx-user" value={form.name} onChange={(e) => handleChange("name", e.target.value)} required autoFocus />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField label="Supervisor Id" htmlFor="es-id" required hint="Exactly 6 digits.">
              <IconInput id="es-id" icon="bx-id-card" inputMode="numeric" maxLength={6} value={form.supervisorId} onChange={(e) => handleChange("supervisorId", e.target.value.replace(/\D/g, ""))} required />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField label="Email" htmlFor="es-email" required>
              <IconInput id="es-email" icon="bx-envelope" type="email" value={form.email} onChange={(e) => handleChange("email", e.target.value)} required />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField label="Phone No." htmlFor="es-phone" required hint="10 digits, optionally with +91.">
              <IconInput id="es-phone" icon="bx-phone" value={form.phoneNo} onChange={(e) => handleChange("phoneNo", e.target.value)} required />
            </FormField>
          </div>
          <div className="col-12">
            <FormField label="Routes" hint={loadingRoutes ? "Loading routes…" : undefined}>
              <MultiSelect options={routesOptions.filter((o) => !o.disabled || routes.includes(o.value)).map(({ value, text }) => ({ value, text }))} value={routes} onChange={handleRoutesChange} placeholder="Select route(s)..." />
            </FormField>
          </div>
        </div>
        <h5 className="font-size-14 mb-3 mt-1">Address</h5>
        <div className="row">
          <div className="col-12">
            <FormField label="Address Line" htmlFor="es-address">
              <MaxLengthInput id="es-address" maxLength={190} threshold={20} value={form.address?.addressLine ?? ""} onChange={(e) => handleAddressChange("addressLine", e.target.value)} />
            </FormField>
          </div>
          <div className="col-md-4">
            <FormField label="City" htmlFor="es-city">
              <input id="es-city" className="form-control" value={form.address?.city ?? ""} onChange={(e) => handleAddressChange("city", e.target.value)} />
            </FormField>
          </div>
          <div className="col-md-4">
            <FormField label="State" htmlFor="es-state">
              <input id="es-state" className="form-control" value={form.address?.state ?? ""} onChange={(e) => handleAddressChange("state", e.target.value)} />
            </FormField>
          </div>
          <div className="col-md-4">
            <FormField label="Pin Code" htmlFor="es-pin">
              <input id="es-pin" className="form-control" inputMode="numeric" maxLength={6} value={form.address?.pincode ?? ""} onChange={(e) => handleAddressChange("pincode", e.target.value.replace(/\D/g, ""))} />
            </FormField>
          </div>
        </div>
        {error && <div className="alert alert-danger mb-0">{error}</div>}
      </form>
    </Modal>
  );
}

export default function SupervisorsList() {
  const [supervisors, setSupervisors] = useState<Supervisor[]>([]);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);
  const [editModalOpen, setEditModalOpen] = useState(false);
  const [editingSupervisor, setEditingSupervisor] = useState<Supervisor | null>(null);
  const [saving, setSaving] = useState(false);
  const [refreshFlag, setRefreshFlag] = useState(0);

  // New: State for toast
  const [toast, setToast] = useState<{ message: string; type?: "success" | "error" } | null>(null);

  const records = useRecordActions<Supervisor>({ type: "supervisors", label: (s) => s.name, disableHint: "They are signed out and can't sign in until enabled again." });

  useEffect(() => {
    const fetchSupervisors = async () => {
      setLoading(true);
      try {
        const res = await api.get(
          `/api/sub-admin/get-all-supervisors`,
          {
            
          }
        );
        setSupervisors(
          Array.isArray(res.data.supervisors)
            ? res.data.supervisors
            : Array.isArray(res.data.vendors)
            ? res.data.vendors
            : []
        );
      } catch (err: any) {
        setError(
          err?.response?.data?.message ||
            "Failed to fetch supervisors. Please try again."
        );
        setSupervisors([]);
      } finally {
        setLoading(false);
      }
    };
    fetchSupervisors();
  }, [refreshFlag, records.version]);


  const handleOpenEdit = (supervisor: Supervisor) => {
    setError(null);
    setEditingSupervisor(supervisor);
    setEditModalOpen(true);
  };

  const handleEditSupervisor = async (updated: Supervisor) => {
    setSaving(true);
    setError(null);
    try {
      // Ensure supervisorRoutes contains only string or number, send as is
      const cleanSupervisor = {
        ...updated,
        supervisorRoutes: Array.isArray(updated.supervisorRoutes)
          ? updated.supervisorRoutes.map((r) =>
              typeof r === "string" && !isNaN(Number(r)) ? Number(r) : r
            )
          : [],
      };
      await api.put(
        `/api/sub-admin/update-supervisor/${cleanSupervisor._id}`,
        cleanSupervisor,
        {
          headers: {
            "Content-Type": "application/json",
          },
        }
      );
      setEditModalOpen(false);
      setEditingSupervisor(null);
      setRefreshFlag((v) => v + 1);
      // Show success toast on update
      setToast({ message: "Supervisor updated successfully!", type: "success" });
    } catch (err: any) {
      setError(
        err?.response?.data?.message ||
          "Failed to update supervisor. Please try again."
      );
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="card">
      <div className="card-body">
      {/* Toast notification */}
      {toast && toast.message && (
        <Toast
          message={toast.message}
          type={toast.type}
          onClose={() => setToast(null)}
        />
      )}
      {error && <div className="alert alert-danger">{error}</div>}
      <DataTable<Supervisor>
        id="sub-admin-supervisors"
        rows={supervisors}
        loading={loading}
        rowKey={(s) => s._id}
        searchPlaceholder="Name, email, phone, ID, route…"
        emptyMessage="No supervisors found."
        columns={[
          nameColumn<Supervisor>(),
          uniqueIdColumn<Supervisor>(),
          { key: "supervisorId", header: "Supervisor Id" },
          {
            key: "supervisorRoutes",
            header: "Routes",
            priority: 2,
            value: (s) => (Array.isArray(s.supervisorRoutes) ? s.supervisorRoutes.map(String).join(", ") : ""),
            render: (s) => (
              <div className="d-flex flex-wrap gap-1">
                {(Array.isArray(s.supervisorRoutes) ? s.supervisorRoutes : []).map((r) => (
                  <span key={String(r)}>{routeBadge(r)}</span>
                ))}
              </div>
            ),
          },
          contactColumn<Supervisor>(),
          ...addressColumns<Supervisor>(),
          statusColumn<Supervisor>(),
          {
            key: "actions",
            header: "Action",
            sortable: false,
            searchable: false,
            render: (supervisor) => records.buttons(supervisor, { onEdit: () => handleOpenEdit(supervisor) }),
          },
        ]}
      />
      </div>
      {records.element}
      <EditSupervisorModal
        open={editModalOpen}
        onClose={() => {
          setEditModalOpen(false);
          setEditingSupervisor(null);
        }}
        supervisor={editingSupervisor}
        onEdit={handleEditSupervisor}
        saving={saving}
        error={error}
      />
    </div>
  );
}
