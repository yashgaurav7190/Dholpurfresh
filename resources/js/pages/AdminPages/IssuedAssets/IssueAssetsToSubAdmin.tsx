import { LoadingCard } from "@/skote/widgets";
import { FormField, MaxLengthInput, TouchSpin } from "@/skote/form";
import { useState, useEffect } from "react";
import api from "@/lib/api";
import { useLocation } from "react-router";
import Alert from "../../../components/ui/alert/Alert";
import {
  NUMERIC_FIELD_KEYS,
  TEXT_FIELDS,
  getInitialAssetState,
  ASSET_FIELDS,
} from "./utils";

interface AlertState {
  isEnable: boolean;
  variant: "success" | "error" | "warning" | "info";
  title: string;
  message: string;
}

interface AssetReport {
  _id?: string;
  subAdminId: string;
  [key: string]: string | number | undefined;
}

interface FixedInventoryItem {
  itemName: string;
  issuedQuantity: number;
  usedQuantity: number;
}

export default function IssueAssetsToSubAdmin() {
  const location = useLocation();
  const subAdminId: string = location.state?.subAdminId || "";

  const [alert, setAlert] = useState<AlertState>({
    isEnable: false,
    variant: "info",
    title: "",
    message: "",
  });

  const [formData, setFormData] = useState<AssetReport>(
    getInitialAssetState(subAdminId)
  );
  const [usedAssetsOfSubAdmin, setUsedAssetsOfSubAdmin] = useState<AssetReport>(
    getInitialAssetState(subAdminId)
  );
  const [selectedAsset, setSelectedAsset] = useState<AssetReport | null>(null);
  const [loading, setLoading] = useState<boolean>(false);
  const [fixedItems, setFixedItems] = useState<FixedInventoryItem[]>([]);
  const [fixedLoading, setFixedLoading] = useState(false);

  useEffect(() => {
    const fetchAssetReport = async () => {
      if (!subAdminId) return;

      setLoading(true);

      try {
        const { data } = await api.get(
          `/api/admin/get-issued-assets-report`,
          {
            params: { subAdminId },
            
          }
        );

        const existingAsset = data?.data;
        const usedAssets = data?.usedAssetsOfSubAdmin;

        setSelectedAsset(existingAsset || null);
        setFormData(existingAsset || getInitialAssetState(subAdminId));
        setUsedAssetsOfSubAdmin(
          usedAssets || getInitialAssetState(subAdminId)
        );

        const fixedInventory = await api.get(
          `/api/admin/fixed-inventory`,
          {
            params: { subAdminId },
            
          },
        );
        setFixedItems(fixedInventory.data.data?.items || []);
      } catch (error) {
        console.error("Error fetching asset report:", error);
        setAlert({
          isEnable: true,
          variant: "error",
          title: "Error",
          message: "Failed to load asset report.",
        });
      } finally {
        setLoading(false);
      }
    };

    fetchAssetReport();
  }, [subAdminId]);

  const handleChange = (field: string, value: string) => {
    const isNumericField = NUMERIC_FIELD_KEYS.includes(field as keyof typeof ASSET_FIELDS);
    if (isNumericField) {
      setFormData((prev) => ({
        ...prev,
        [field]: value === "" ? "" : Number(value),
      }));
    } else {
      setFormData((prev) => ({ ...prev, [field]: value }));
    }
  };

  const handleSaveFixedInventory = async () => {
    try {
      setFixedLoading(true);
      const response = await api.post(
        `/api/admin/fixed-inventory`,
        { subAdminId, items: fixedItems.map(({ itemName, issuedQuantity }) => ({ itemName, issuedQuantity })) }
      );
      setFixedItems(response.data.data.items || []);
      setAlert({ isEnable: true, variant: "success", title: "Success", message: "Fixed Inventory updated successfully." });
    } catch (error: any) {
      setAlert({ isEnable: true, variant: "error", title: "Error", message: error.response?.data?.message || "Failed to update Fixed Inventory." });
    } finally {
      setFixedLoading(false);
    }
  };

  const validateBeforeSave = (): boolean => {
    // Validate numeric fields
    for (const field of NUMERIC_FIELD_KEYS) {
      const used = Number(usedAssetsOfSubAdmin[field] || 0);
      const newValue = Number(formData[field] || 0);
      if (newValue < used) {
        setAlert({
          isEnable: true,
          variant: "error",
          title: "Validation Error",
          message: `Cannot set ${ASSET_FIELDS[field]} below already used value (${used})`,
        });
        return false;
      }
    }

    return true;
  };

  const handleSaveEntry = async () => {
    if (!validateBeforeSave()) return;
    setLoading(true);
    try {
      const dataToSend = { ...formData, subAdminId };
      const endpoint = selectedAsset && selectedAsset._id
        ? `/api/admin/update-issued-assets`
        : `/api/admin/add-issued-assets`;

      const res = await api.post(endpoint, dataToSend, {
        
      });

      setSelectedAsset(res.data.data);
      setFormData(res.data.data);
      setAlert({
        isEnable: true,
        variant: "success",
        title: "Success",
        message: selectedAsset
          ? "Issued Asset updated successfully ✅"
          : "Assets Issued successfully ✅",
      });
    } catch (error) {
      const errorMessage = error instanceof Error ? error.message : "Failed to save asset";
      const responseMessage = (error as { response?: { data?: { message?: string } } })?.response?.data?.message;
      
      console.error("Save error:", error);
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Error",
        message: responseMessage || errorMessage,
      });
    } finally {
      setLoading(false);
    }
  };

  if (loading && !selectedAsset)
    return <LoadingCard />;

  return (
    <div className="card">
      <div className="card-body">
        <h4 className="card-title">Manage issued assets</h4>
        <p className="card-title-desc">
          Set how many of each asset this Sub Admin holds. Quantities can't go below what they've already handed to VLCs.
        </p>

        {alert.isEnable && (
          <div className="mb-3">
            <Alert variant={alert.variant} title={alert.title} message={alert.message} />
          </div>
        )}

        <div className="row">
          <div className="col-md-6">
            <FormField label="Sub Admin ID" htmlFor="issue-subadmin">
              <input id="issue-subadmin" className="form-control" value={subAdminId ?? ""} readOnly disabled />
            </FormField>
          </div>
        </div>

        <h5 className="font-size-14 mb-3">
          <i className="bx bx-package me-1" /> Assets
        </h5>
        <div className="row">
          {NUMERIC_FIELD_KEYS.map((field) => {
            const used = Number(usedAssetsOfSubAdmin[field] || 0);
            const total = Number(formData[field] || 0);
            const percentage = total > 0 ? Math.min((used / total) * 100, 100) : 0;
            const tone = percentage < 60 ? "success" : percentage < 90 ? "warning" : "danger";
            return (
              <div className="col-md-6 col-xl-4" key={field}>
                <div className="border rounded p-3 mb-3">
                  <div className="d-flex justify-content-between align-items-center mb-2">
                    <label className="form-label mb-0" htmlFor={`asset-${field}`}>
                      {ASSET_FIELDS[field]}
                    </label>
                    <span className="badge bg-light text-body font-size-11">
                      Used {used} / {total}
                    </span>
                  </div>
                  <TouchSpin id={`asset-${field}`} value={formData[field] ?? ""} min={used} onChange={(v) => handleChange(field, v)} />
                  <div className="progress progress-sm mt-2" role="progressbar" aria-valuenow={percentage} aria-valuemin={0} aria-valuemax={100}>
                    <div className={`progress-bar bg-${tone}`} style={{ width: `${percentage}%` }} />
                  </div>
                </div>
              </div>
            );
          })}
        </div>

        {TEXT_FIELDS.length > 0 && (
          <div className="row">
            {TEXT_FIELDS.map((field) => (
              <div className={field === "remark" ? "col-12" : "col-md-6"} key={field}>
                <FormField label={field.charAt(0).toUpperCase() + field.slice(1)} htmlFor={`text-${field}`}>
                  <MaxLengthInput
                    id={`text-${field}`}
                    textarea={field === "remark"}
                    rows={3}
                    maxLength={500}
                    threshold={50}
                    value={formData[field] || ""}
                    placeholder={field === "remark" ? "Remarks or notes…" : `Enter ${field}…`}
                    onChange={(e: React.ChangeEvent<HTMLInputElement & HTMLTextAreaElement>) => handleChange(field, e.target.value)}
                  />
                </FormField>
              </div>
            ))}
          </div>
        )}

        <div className="d-flex justify-content-end mb-4">
          <button type="button" className="btn btn-primary waves-effect waves-light" onClick={handleSaveEntry} disabled={loading}>
            {loading ? <span className="spinner-border spinner-border-sm me-1" /> : <i className="bx bx-save me-1" />}
            {selectedAsset ? "Update Entry" : "Save Entry"}
          </button>
        </div>

        {fixedItems.length > 0 && (
          <div className="border-top pt-4">
            <h5 className="font-size-14 mb-1">
              <i className="bx bx-archive me-1" /> Fixed inventory
            </h5>
            <p className="text-muted mb-3">Issue quantities from the fixed master inventory list.</p>
            <div className="table-responsive">
              <table className="table table-striped align-middle mb-0">
                <thead className="table-light">
                  <tr>
                    <th>Item</th>
                    <th>Used</th>
                    <th>Remaining</th>
                    <th style={{ width: 220 }}>Issued</th>
                  </tr>
                </thead>
                <tbody>
                  {fixedItems.map((item, index) => (
                    <tr key={item.itemName}>
                      <td className="fw-medium">{item.itemName}</td>
                      <td>{item.usedQuantity}</td>
                      <td>{item.issuedQuantity - item.usedQuantity}</td>
                      <td>
                        <TouchSpin
                          value={item.issuedQuantity}
                          min={item.usedQuantity}
                          onChange={(v) =>
                            setFixedItems((current) =>
                              current.map((entry, entryIndex) => (entryIndex === index ? { ...entry, issuedQuantity: Number(v || 0) } : entry)),
                            )
                          }
                        />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="d-flex justify-content-end mt-3">
              <button type="button" className="btn btn-success waves-effect waves-light" onClick={handleSaveFixedInventory} disabled={fixedLoading}>
                {fixedLoading ? <span className="spinner-border spinner-border-sm me-1" /> : <i className="bx bx-save me-1" />}
                Save Fixed Inventory
              </button>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
