import { useEffect, useState } from "react";
import api from "@/lib/api";
import DataTable from "@/skote/DataTable";
import { addressColumns, contactColumn, nameColumn, routeBadge, statusColumn, uniqueIdColumn } from "@/skote/personColumns";
import { useRecordActions } from "@/skote/recordActions";
import { FormField, IconInput, MaxLengthInput, Select2 } from "@/skote/form";
import Toast from "@/skote/Toast";
import { Modal } from "../../../components/ui/modal";

// Vendor interface
export interface EditableVendor {
  _id: string;
  name: string;
  vendorId: string;
  email: string;
  phoneNo: string;
  address: {
    addressLine: string;
    city: string;
    state: string;
    pincode: string;
  };
  route: string;
  assignedSupervisorId?: number | null;
  assignedSupervisor?: { _id: number; name: string; supervisorId: string } | null;
  disabled?: boolean; // Added for enabled/disabled status
}

type Vendor = EditableVendor;

/** Also used in the Admin area, which passes the vendor's `subAdminId`. */
export function EditVendorModal({
  open,
  onClose,
  vendor,
  onEdit,
  saving,
  subAdminId,
  error,
}: {
  open: boolean;
  onClose: () => void;
  vendor: Vendor | null;
  onEdit: (updated: Vendor) => void;
  saving: boolean;
  subAdminId?: string;
  error?: string | null;
}) {
  const [form, setForm] = useState<Vendor | null>(null);
  const [supervisors, setSupervisors] = useState<{ _id: number; name: string; supervisorId: string; supervisorRoutes?: (string | number)[]; disabled?: boolean }[]>([]);

  useEffect(() => {
    setForm(vendor ? { ...vendor, address: { ...vendor.address } } : null);
  }, [vendor, open]);

  useEffect(() => {
    if (!open) return;
    api
      .get("/api/sub-admin/get-all-supervisors", subAdminId === undefined ? undefined : { headers: { "X-Sub-Admin-Id": subAdminId } })
      .then((res) => setSupervisors(res.data.supervisors ?? []))
      .catch(() => setSupervisors([]));
  }, [open, subAdminId]);

  const handleChange = (label: keyof Vendor, value: string) => setForm((f) => (f ? { ...f, [label]: value } : f));
  const handleAddressChange = (label: keyof Vendor["address"], value: string) =>
    setForm((f) => (f ? { ...f, address: { ...f.address, [label]: value } } : f));

  if (!form) return null;

  const supervisor = supervisors.find((s) => s._id === form.assignedSupervisorId);
  const routes = supervisor?.supervisorRoutes ?? [];

  return (
    <Modal
      open={open}
      onClose={onClose}
      title="Edit Vendor"
      size="lg"
      footer={
        <>
          <button type="button" className="btn btn-light" onClick={onClose} disabled={saving}>
            Cancel
          </button>
          <button type="submit" form="edit-vendor-form" className="btn btn-primary" disabled={saving || !supervisor || form.route === "" || form.route === null}>
            {saving ? <span className="spinner-border spinner-border-sm me-1" /> : <i className="bx bx-save me-1" />}
            Save Changes
          </button>
        </>
      }
    >
      <form
        id="edit-vendor-form"
        autoComplete="off"
        onSubmit={(e) => {
          e.preventDefault();
          onEdit(form);
        }}
      >
        <div className="row">
          <div className="col-md-6">
            <FormField label="Name" htmlFor="ev-name" required>
              <IconInput id="ev-name" icon="bx-user" value={form.name} onChange={(e) => handleChange("name", e.target.value)} required autoFocus />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField label="Vendor Id" htmlFor="ev-id" required hint="Exactly 6 digits.">
              <IconInput id="ev-id" icon="bx-barcode" inputMode="numeric" maxLength={6} value={form.vendorId} onChange={(e) => handleChange("vendorId", e.target.value.replace(/\D/g, ""))} required />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField label="Email" htmlFor="ev-email" required>
              <IconInput id="ev-email" icon="bx-envelope" type="email" value={form.email} onChange={(e) => handleChange("email", e.target.value)} required />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField label="Phone No." htmlFor="ev-phone" required hint="10 digits or +91XXXXXXXXXX.">
              <IconInput id="ev-phone" icon="bx-phone" value={form.phoneNo} onChange={(e) => handleChange("phoneNo", e.target.value)} required />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField label="Supervisor" htmlFor="ev-supervisor" required hint="The supervisor this vendor is under.">
              <Select2
                id="ev-supervisor"
                options={supervisors.filter((s) => !s.disabled || s._id === form.assignedSupervisorId).map((s) => ({ value: String(s._id), label: `${s.name} (${s.supervisorId})` }))}
                value={form.assignedSupervisorId ? String(form.assignedSupervisorId) : ""}
                placeholder="Select a supervisor"
                onChange={(v) => {
                  const next = supervisors.find((s) => String(s._id) === v);
                  const keepsRoute = next?.supervisorRoutes?.some((r) => String(r) === String(form.route));
                  setForm({ ...form, assignedSupervisorId: next?._id ?? null, route: keepsRoute ? form.route : "" });
                }}
              />
            </FormField>
          </div>
          <div className="col-md-6">
            <FormField label="Route" required hint={supervisor ? "Routes of the chosen supervisor." : "Choose the supervisor first."}>
              <Select2
                disabled={!supervisor}
                options={routes.map((r) => ({ value: String(r), label: `Route ${r}` }))}
                value={form.route === undefined || form.route === null ? "" : String(form.route)}
                placeholder="Select a route"
                onChange={(v) => handleChange("route", v)}
              />
            </FormField>
          </div>
        </div>
        <h5 className="font-size-14 mb-3 mt-1">Address</h5>
        <div className="row">
          <div className="col-12">
            <FormField label="Address Line" htmlFor="ev-address">
              <MaxLengthInput id="ev-address" maxLength={190} threshold={20} value={form.address?.addressLine ?? ""} onChange={(e) => handleAddressChange("addressLine", e.target.value)} />
            </FormField>
          </div>
          <div className="col-md-4">
            <FormField label="City" htmlFor="ev-city">
              <input id="ev-city" className="form-control" value={form.address?.city ?? ""} onChange={(e) => handleAddressChange("city", e.target.value)} />
            </FormField>
          </div>
          <div className="col-md-4">
            <FormField label="State" htmlFor="ev-state">
              <input id="ev-state" className="form-control" value={form.address?.state ?? ""} onChange={(e) => handleAddressChange("state", e.target.value)} />
            </FormField>
          </div>
          <div className="col-md-4">
            <FormField label="Pin Code" htmlFor="ev-pin">
              <input id="ev-pin" className="form-control" inputMode="numeric" maxLength={6} value={form.address?.pincode ?? ""} onChange={(e) => handleAddressChange("pincode", e.target.value.replace(/\D/g, ""))} />
            </FormField>
          </div>
        </div>
        {error && <div className="alert alert-danger mb-0">{error}</div>}
      </form>
    </Modal>
  );
}

export default function VendorsList() {
  const [vendors, setVendors] = useState<Vendor[]>([]);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);

  // Edit modal state
  const [editModalOpen, setEditModalOpen] = useState(false);
  const [editingVendor, setEditingVendor] = useState<Vendor | null>(null);
  const [saving, setSaving] = useState(false);

  // Toast
  const [toast, setToast] = useState<{ message: string; type?: "success" | "error" } | null>(null);

  // Filter
  const [refreshFlag, setRefreshFlag] = useState(0);

  const records = useRecordActions<Vendor>({ type: "vendors", label: (v) => v.name, disableHint: "They are signed out and can't sign in until enabled again." });

  useEffect(() => {
    const fetchVendors = async () => {
      setLoading(true);
      try {
        // Fetch vendors from new route
        const res = await api.get(
          `/api/sub-admin/get-all-vendors`,
          {
            
          }
        );
        setVendors(res.data.vendors || []);
      } catch (err: any) {
        console.error("Error fetching vendors:", err);
        setError(
          err.response?.data?.message ||
            "Failed to fetch vendors. Please try again."
        );
        setVendors([]);
      } finally {
        setLoading(false);
      }
    };

    fetchVendors();
  }, [refreshFlag, records.version]);


  const handleOpenEdit = (vendor: Vendor) => {
    setError(null);
    setEditingVendor(vendor);
    setEditModalOpen(true);
  };

  const handleEditVendor = async (updated: Vendor) => {
    setSaving(true);
    setError(null);
    try {
      // Update vendor using new route
      await api.put(
        `/api/sub-admin/update-vendor/${updated._id}`,
        updated,
        {
          headers: {
            "Content-Type": "application/json",
          },
        }
      );
      setEditModalOpen(false);
      setEditingVendor(null);
      setRefreshFlag((v) => v + 1);
      setToast({ message: "Vendor updated successfully!", type: "success" });
    } catch (err: any) {
      setError(
        err?.response?.data?.message ||
          "Failed to update vendor. Please try again."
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
      <DataTable<Vendor>
        id="sub-admin-vendors"
        rows={vendors}
        loading={loading}
        rowKey={(v) => v._id}
        searchPlaceholder="Name, email, phone, vendor ID, route…"
        emptyMessage="No vendors found."
        columns={[
          nameColumn<Vendor>(),
          uniqueIdColumn<Vendor>(),
          { key: "vendorId", header: "Vendor Id" },
          {
            key: "supervisor",
            header: "Supervisor",
            value: (v) => (v.assignedSupervisor ? `${v.assignedSupervisor.name} ${v.assignedSupervisor.supervisorId}` : ""),
            render: (v) =>
              v.assignedSupervisor ? (
                <>
                  <span className="d-block">{v.assignedSupervisor.name}</span>
                  <span className="text-muted font-size-12">{v.assignedSupervisor.supervisorId}</span>
                </>
              ) : (
                <span className="badge bg-warning-subtle text-warning">Not assigned</span>
              ),
          },
          { key: "route", header: "Route", render: (v) => routeBadge(v.route) },
          contactColumn<Vendor>(),
          ...addressColumns<Vendor>(),
          statusColumn<Vendor>(),
          {
            key: "actions",
            header: "Action",
            sortable: false,
            searchable: false,
            render: (vendor) => records.buttons(vendor, { onEdit: () => handleOpenEdit(vendor) }),
          },
        ]}
      />
      </div>
      {records.element}
      {/* Edit Modal */}
      <EditVendorModal
        open={editModalOpen}
        onClose={() => {
          setEditModalOpen(false);
          setEditingVendor(null);
        }}
        vendor={editingVendor}
        onEdit={handleEditVendor}
        saving={saving}
        error={error}
      />
    </div>
  );
}
