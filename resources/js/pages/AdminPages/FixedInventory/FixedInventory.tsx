import { useEffect, useState } from "react";
import { FileDropzone, FormField, Select2, TouchSpin } from "@/skote/form";
import api from "@/lib/api";
import { RecordStatus, useRecordActions } from "@/skote/recordActions";
import RecordsTable from "@/skote/RecordsTable";
import { useLocation } from "react-router";

type Item = { _id?: number; itemName: string; issuedQuantity: number; disabled?: boolean; deleted?: boolean };
type UploadedRow = Record<string, string | number>;

export default function FixedInventory() {
  const location = useLocation();
  const [subAdmins, setSubAdmins] = useState<any[]>([]);
  const [subAdminId, setSubAdminId] = useState(location.state?.subAdminId || "");
  const [items, setItems] = useState<Item[]>([{ itemName: "", issuedQuantity: 0 }]);
  const [uploadedRows, setUploadedRows] = useState<UploadedRow[]>([]);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [file, setFile] = useState<File | null>(null);
  const [uploadKey, setUploadKey] = useState(0);

  useEffect(() => {
    api.get(`/api/admin/get-all-sub-admins`, {
      
    }).then((response) => setSubAdmins(response.data.subadmins || []))
      .catch(() => setError("Failed to load SubAdmins."));
  }, []);

  const records = useRecordActions<Item>({
    type: "fixed-inventory-items",
    label: (i) => i.itemName,
    disableHint: "The Sub Admin can't record usage of this item until it is enabled again.",
  });

  const loadInventory = async (id: string) => {
    setSubAdminId(id);
    setMessage("");
    setError("");
    if (!id) return;
    const response = await api.get(`/api/admin/fixed-inventory`, {
      params: { subAdminId: id, ...records.params },
      
    });
    setItems(response.data.data.items || [{ itemName: "", issuedQuantity: 0 }]);
    setUploadedRows(response.data.data.uploadedRows || []);
  };

  useEffect(() => {
    if (subAdminId) loadInventory(String(subAdminId)).catch(() => setError("Failed to load Fixed Inventory."));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [records.version, records.showDeleted]);

  const save = async () => {
    try {
      setError("");
      const response = await api.post(`/api/admin/fixed-inventory`, { subAdminId, items: items.map(({ itemName, issuedQuantity }) => ({ itemName, issuedQuantity })) }, {
        
      });
      setItems(response.data.data.items);
      setUploadedRows(response.data.data.uploadedRows || []);
      setMessage("Fixed Inventory issued successfully.");
    } catch (requestError: any) {
      setError(requestError.response?.data?.message || "Failed to issue Fixed Inventory.");
    }
  };

  const upload = async () => {
    if (!file || !subAdminId) return;
    try {
      const formData = new FormData();
      formData.append("file", file);
      formData.append("subAdminId", subAdminId);
      const response = await api.post(`/api/admin/fixed-inventory/upload`, formData, {
        headers: { "Content-Type": "multipart/form-data" },
      });
      setItems(response.data.data.items);
      setMessage("Fixed Inventory Excel uploaded successfully.");
      setFile(null);
      setUploadKey((k) => k + 1);
    } catch (requestError: any) { setError(requestError.response?.data?.message || "Failed to upload Fixed Inventory Excel."); }
  };

  return (
    <div className="row">
      <div className="col-xl-8">
        <div className="card">
          <div className="card-body">
            <h4 className="card-title">Issue fixed inventory</h4>
            <p className="card-title-desc">Pick a Sub Admin, then issue or update the quantity of each fixed item.</p>

            <FormField label="Sub Admin" required>
              <Select2
                value={String(subAdminId ?? "")}
                onChange={(id) => loadInventory(id).catch(() => setError("Failed to load Fixed Inventory."))}
                placeholder="Select Sub Admin"
                options={subAdmins.map((subAdmin) => ({ value: String(subAdmin._id), label: `${subAdmin.name} (${subAdmin.email})` }))}
              />
            </FormField>

            <div className="mb-2">{records.toggle}</div>
            <div className="table-responsive">
              <table className="table table-striped align-middle mb-0">
                <thead className="table-light">
                  <tr>
                    <th>Item</th>
                    <th className="df-qty-col">Issued quantity</th>
                    <th>Status</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  {items.filter((item) => item.itemName).length === 0 && (
                    <tr>
                      <td colSpan={4} className="text-center text-muted df-empty-row">
                        {subAdminId && records.showDeleted ? "No deleted items." : subAdminId ? "No fixed items yet. Upload the master list on the right." : "Select a Sub Admin to load the fixed items."}
                      </td>
                    </tr>
                  )}
                  {items.map((item, index) =>
                    item.itemName ? (
                      <tr key={index}>
                        <td className="fw-medium">{item.itemName}</td>
                        <td>
                          <TouchSpin
                            value={item.issuedQuantity}
                            disabled={item.deleted}
                            onChange={(v) =>
                              setItems(items.map((current, itemIndex) => (itemIndex === index ? { ...current, issuedQuantity: Number(v) || 0 } : current)))
                            }
                          />
                        </td>
                        <td>
                          <RecordStatus disabled={item.disabled} deleted={item.deleted} />
                        </td>
                        <td>{item._id !== undefined && records.buttons(item)}</td>
                      </tr>
                    ) : null,
                  )}
                </tbody>
              </table>
            </div>

            {message && <div className="alert alert-success mt-3 mb-0">{message}</div>}
            {error && <div className="alert alert-danger mt-3 mb-0">{error}</div>}

            <div className="d-flex justify-content-end mt-3">
              <button type="button" className="btn btn-primary w-md" onClick={save} disabled={!subAdminId || records.showDeleted}>
                <i className="bx bx-save me-1" />
                Save inventory
              </button>
            </div>
          </div>
        </div>
      </div>

      <div className="col-xl-4">
        <div className="card">
          <div className="card-body">
            <h4 className="card-title">Master list upload</h4>
            <p className="card-title-desc">Upload the fixed inventory XLSX for the selected Sub Admin.</p>
            <FileDropzone file={file} onChange={setFile} disabled={!subAdminId} resetKey={uploadKey} />
            <button type="button" className="btn btn-primary w-100 mt-3" onClick={upload} disabled={!subAdminId || !file}>
              <i className="bx bx-upload me-1" />
              Upload inventory Excel
            </button>
          </div>
        </div>
      </div>

      <div className="col-12">
        <div className="card">
          <div className="card-body">
            <h4 className="card-title">Fixed inventory master list</h4>
            <p className="card-title-desc">The complete list used in the issue form.</p>
            {uploadedRows.length > 0 ? (
              <RecordsTable id="admin-fixed-inventory-master" compact={false} records={uploadedRows} emptyMessage="No rows in the uploaded list." renderCell={(col, row) => String(row[col] || "-")} />
            ) : (
              <p className="text-muted mb-0">Upload the master XLSX for the selected Sub Admin to load the fixed inventory list.</p>
            )}
          </div>
        </div>
      </div>
      {records.element}
    </div>
  );
}
