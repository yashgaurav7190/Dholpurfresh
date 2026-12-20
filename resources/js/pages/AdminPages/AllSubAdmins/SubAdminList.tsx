import { useEffect, useState } from "react";
import api from "@/lib/api";
import DataTable from "@/skote/DataTable";
import { ErrorAlert, LoadingCard, initials } from "@/skote/widgets";
import { FormField } from "@/skote/form";
import { uniqueIdColumn } from "@/skote/personColumns";
import { compactAddressColumn } from "../Team/teamShared";
import ZonePicker from "@/skote/ZonePicker";
import { recordStatusColumn, useRecordActions } from "@/skote/recordActions";
import { Modal } from "../../../components/ui/modal";
import { Link } from "react-router";

// Bootstrap form field used by the edit modal.
function LabeledInput({
  label,
  value,
  onChange,
  name,
  type = "text",
  required = false,
}: {
  label: string;
  value: string;
  onChange: (e: React.ChangeEvent<HTMLInputElement>) => void;
  name: string;
  type?: string;
  required?: boolean;
}) {
  return (
    <FormField label={label} htmlFor={`esa-${name}`} required={required}>
      <input id={`esa-${name}`} type={type} value={value} name={name} required={required} onChange={onChange} className="form-control" />
    </FormField>
  );
}

// Interface for SubAdmins
interface SubAdmins {
  _id: string;
  name: string;
  email: string;
  phoneNo: string;
  nickName: string;
  address: {
    addressLine: string;
    city: string;
    state: string;
    pincode: string;
  };
  zone: string;
  zones?: { _id: number; name: string }[];
  disabled?: boolean;
  deleted?: boolean;
}

export default function SubAdminList() {
  const [subadmins, setSubAdmins] = useState<SubAdmins[]>([]);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);

  // Filtering state

  // For Edit Modal
  const [editModalOpen, setEditModalOpen] = useState(false);
  const [editingSubAdmin, setEditingSubAdmin] = useState<SubAdmins | null>(null);
  const [editValues, setEditValues] = useState({
    name: "",
    nickName: "",
    email: "",
    phoneNo: "",
    zoneIds: [] as string[],
    addressLine: "",
    city: "",
    state: "",
    pincode: "",
  });
  const [editSubmitting, setEditSubmitting] = useState(false);
  const [editError, setEditError] = useState<string | null>(null);
  const [editSuccess, setEditSuccess] = useState<string | null>(null);

  const records = useRecordActions<SubAdmins>({
    type: "sub-admins",
    label: (s) => s.name,
    disableHint: "They are signed out and can't sign in until enabled again. Their team and reports stay.",
  });
  const { showDeleted, version } = records;

  useEffect(() => {
    const fetchSubAdmins = async () => {
      try {
        const res = await api.get(
          `/api/admin/get-all-sub-admins`,
          { params: showDeleted ? { deleted: 1 } : {} }
        );
        setSubAdmins(res.data.subadmins || []);
      } catch (err: any) {
        console.error("Error fetching subadmins:", err);
        setError(
          err.response?.data?.message ||
            "Failed to fetch subadmins. Please try again."
        );
      } finally {
        setLoading(false);
      }
    };

    fetchSubAdmins();
  }, [showDeleted, version]);

  // When edit modal opens, fill the form
  const handleEditClick = (subadmin: SubAdmins) => {
    setEditingSubAdmin(subadmin);
    setEditValues({
      name: subadmin.name || "",
      nickName: subadmin.nickName || "",
      email: subadmin.email || "",
      phoneNo: subadmin.phoneNo || "",
      zoneIds: (subadmin.zones ?? []).map((z) => String(z._id)),
      addressLine: subadmin.address?.addressLine || "",
      city: subadmin.address?.city || "",
      state: subadmin.address?.state || "",
      pincode: subadmin.address?.pincode || "",
    });
    setEditError(null);
    setEditSuccess(null);
    setEditModalOpen(true);
  };

  // Save edit
  const handleEditSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setEditError(null);
    setEditSuccess(null);
    if (editValues.zoneIds.length === 0) {
      setEditError("A Sub Admin must have at least one zone.");
      return;
    }
    setEditSubmitting(true);

    try {
      const res = await api.put(
        `/api/admin/update-sub-admin/${editingSubAdmin?._id}`,
        {
          name: editValues.name,
          nickName: editValues.nickName,
          email: editValues.email,
          phoneNo: editValues.phoneNo,
          zoneIds: editValues.zoneIds.map(Number),
          addressLine: editValues.addressLine,
          city: editValues.city,
          state: editValues.state,
          pincode: editValues.pincode,
        },
        {
          
        }
      );
      setEditSuccess("Sub Admin updated successfully!");
      // Update list locally
      setSubAdmins((prev) =>
        prev.map((sa) =>
          sa._id === editingSubAdmin?._id
            ? {
                ...sa,
                ...res.data.subAdmin,
                address: {
                  addressLine: res.data.subAdmin.address?.addressLine || "",
                  city: res.data.subAdmin.address?.city || "",
                  state: res.data.subAdmin.address?.state || "",
                  pincode: res.data.subAdmin.address?.pincode || "",
                },
              }
            : sa
        )
      );
      setTimeout(() => {
        setEditModalOpen(false);
      }, 1200);
    } catch (err: any) {
      setEditError(
        err.response?.data?.message || "Failed to update Sub Admin. Please try again."
      );
    } finally {
      setEditSubmitting(false);
    }
  };

  if (loading) {
    return (
      <LoadingCard />
    );
  }

  if (error) {
    return (
      <ErrorAlert message={error} />
    );
  }

  return (
    <div className="card">
      <div className="card-body">
        <DataTable<any>
          id="admin-sub-admins"
          rows={subadmins}
          rowKey={(s) => s._id}
          searchPlaceholder="Name, email, phone, zone…"
          emptyMessage={showDeleted ? "No deleted Sub Admins." : "No sub-admins found."}
          toolbar={records.toggle}
          columns={[
            uniqueIdColumn<any>(),
            {
              key: "name",
              header: "Name & Nick Name",
              hideable: false,
              value: (s) => `${s.name ?? ""} ${s.nickName ?? ""}`,
              render: (s) => (
                <div className="d-flex align-items-center">
                  <div className="avatar-xs me-2">
                    <span className="avatar-title rounded-circle bg-primary-subtle text-primary font-size-12">
                      {initials(s.name)}
                    </span>
                  </div>
                  <div>
                    <h5 className="font-size-14 mb-0">{s.name}</h5>
                    {s.nickName && <span className="text-muted font-size-12">{s.nickName}</span>}
                  </div>
                </div>
              ),
            },
            { key: "zone", header: "Zones" },
            {
              key: "email",
              header: "Email & Phone No.",
              value: (s) => `${s.email ?? ""} ${s.phoneNo ?? ""}`,
              render: (s) => (
                <>
                  <a href={`mailto:${s.email}`} className="d-block">
                    {s.email}
                  </a>
                  <a href={`tel:${s.phoneNo}`} className="text-muted font-size-12">
                    {s.phoneNo}
                  </a>
                </>
              ),
            },
            compactAddressColumn<any>(),
            recordStatusColumn<any>(),
            {
              key: "actions",
              header: "Action",
              sortable: false,
              searchable: false,
              render: (s) =>
                records.buttons(s, {
                  onEdit: () => handleEditClick(s),
                  extra: (
                    <>
                  <Link to="/admin/issue-assets-to-sub-admin" state={{ subAdminId: s._id }} className="btn btn-sm btn-soft-info" title="Issue assets" aria-label="Issue assets">
                        <i className="bx bx-package" />
                  </Link>
                  <Link to="/admin/fixed-inventory" state={{ subAdminId: s._id }} className="btn btn-sm btn-soft-info" title="Fixed inventory" aria-label="Fixed inventory">
                        <i className="bx bx-archive" />
                  </Link>
                    </>
                  ),
                }),
            },
          ]}
        />
      </div>
      {records.element}
      {/* Edit Modal */}
      <Modal
        open={editModalOpen}
        onClose={() => setEditModalOpen(false)}
        title="Edit Sub Admin"
        footer={
          <>
            <button type="button" className="btn btn-light" onClick={() => setEditModalOpen(false)}>
              Close
            </button>
            <button type="submit" form="edit-sub-admin-form" className="btn btn-primary" disabled={editSubmitting}>
              {editSubmitting ? <span className="spinner-border spinner-border-sm me-1" /> : <i className="bx bx-save me-1" />}
              Save Changes
            </button>
          </>
        }
      >
        <form id="edit-sub-admin-form" onSubmit={handleEditSubmit}>
          <LabeledInput
            label="Name"
            name="name"
            value={editValues.name}
            onChange={(e) =>
              setEditValues((v) => ({ ...v, name: e.target.value }))
            }
            required
          />
          <LabeledInput
            label="Nick Name"
            name="nickName"
            value={editValues.nickName}
            onChange={(e) =>
              setEditValues((v) => ({ ...v, nickName: e.target.value }))
            }
          />
          <LabeledInput
            label="Email"
            name="email"
            value={editValues.email}
            type="email"
            onChange={(e) =>
              setEditValues((v) => ({ ...v, email: e.target.value }))
            }
            required
          />
          <LabeledInput
            label="Phone No"
            name="phoneNo"
            value={editValues.phoneNo}
            onChange={(e) =>
              setEditValues((v) => ({ ...v, phoneNo: e.target.value }))
            }
            required
          />
          <ZonePicker id="esa-zones" value={editValues.zoneIds} onChange={(zoneIds) => setEditValues((v) => ({ ...v, zoneIds }))} />
          <LabeledInput
            label="Address Line"
            name="addressLine"
            value={editValues.addressLine}
            onChange={(e) =>
              setEditValues((v) => ({ ...v, addressLine: e.target.value }))
            }
          />
          <LabeledInput
            label="City"
            name="city"
            value={editValues.city}
            onChange={(e) =>
              setEditValues((v) => ({ ...v, city: e.target.value }))
            }
          />
          <LabeledInput
            label="State"
            name="state"
            value={editValues.state}
            onChange={(e) =>
              setEditValues((v) => ({ ...v, state: e.target.value }))
            }
          />
          <LabeledInput
            label="Pin Code"
            name="pincode"
            value={editValues.pincode}
            onChange={(e) =>
              setEditValues((v) => ({ ...v, pincode: e.target.value }))
            }
          />
          {editError && <div className="alert alert-danger mb-0">{editError}</div>}
          {editSuccess && <div className="alert alert-success mb-0">{editSuccess}</div>}
        </form>
      </Modal>
    </div>
  );
}
