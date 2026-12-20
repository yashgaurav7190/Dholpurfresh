import { FileDropzone, FormField, IconInput, MaxLengthInput, Select2, TouchSpin } from "@/skote/form";
import { useState } from "react";
import Alert from "../../../components/ui/alert/Alert";
import api from "@/lib/api";
import {
  ASSET_FIELDS,
  NUMERIC_FIELD_KEYS,
  TEXT_FIELDS,
} from "../../AdminPages/IssuedAssets/utils";

// ---------------- TYPES ----------------
type AssetFieldKey = keyof typeof ASSET_FIELDS;

interface AlertState {
  isEnable: boolean;
  variant: "success" | "error" | "warning" | "info";
  title: string;
  message: string;
  detailedErrors?: (string | object)[];
}

// A record is identified by VLC Code + RT No: one VLC can hold one entry per
// RT No, and re-saving the same pair updates that entry.
type AssetReport = {
  _id?: string;
  vlcCode: string;
  rtNo?: string;
  vlcName?: string;
  remark?: string;
} & Partial<Record<AssetFieldKey, number | string>>;

interface Vendor {
  _id?: string;
  vendorId: string;
  name?: string;
}

type UploadResultType =
  | null
  | {
      variant: "success" | "error";
      msg: string;
      detailedErrors?: (string | object)[];
    };

// Empty form: the two identifier fields, every asset count at 0, blank remark.
const getEmptyForm = (): AssetReport => ({
  vlcCode: "",
  rtNo: "",
  vlcName: "",
  ...(Object.fromEntries(
    NUMERIC_FIELD_KEYS.map((key) => [key, 0])
  ) as Record<AssetFieldKey, number>),
  remark: "",
});

// ----------------- USER FRIENDLY ERROR FORMATTER --------------------
// Show the readable asset name whenever the server reports a raw field key
function assetLabel(field: string): string {
  return ASSET_FIELDS[field as AssetFieldKey] || field.toUpperCase();
}

function formatDetailedError(detail: any): string {
  // If it's a JSON string, try to parse
  if (typeof detail === "string") {
    try {
      const obj = JSON.parse(detail);
      if (isBulkRowError(obj)) {
        return renderBulkRow(obj);
      }
      if (typeof obj === "object" && obj.error && obj.field && obj.asked !== undefined && obj.available !== undefined) {
        return `For <b>${assetLabel(obj.field)}</b>: <b>Asked</b> ${obj.asked}, <b>but only</b> ${obj.available} <b>available</b>`;
      } else if (typeof obj === "object" && obj.error) {
        return obj.error;
      }
    } catch {
      return detail;
    }
  }
  if (
    typeof detail === "object" &&
    detail !== null
  ) {
    // Handle row-level bulk error {row, vlcCode, details: [...]}
    if (isBulkRowError(detail)) {
      return renderBulkRow(detail);
    }
    if (detail.error && detail.field && detail.asked !== undefined && detail.available !== undefined) {
      return `For <b>${assetLabel(detail.field)}</b>: <b>Asked</b> ${detail.asked}, <b>but only</b> ${detail.available} <b>available</b>`;
    }
    if (detail.error) {
      return detail.error;
    }
  }
  // Fallback
  return typeof detail === "string" ? detail : JSON.stringify(detail);
}

// Helper to check if detail matches the row-level bulk error format
function isBulkRowError(obj: any): boolean {
  return (
    typeof obj === "object" &&
    obj !== null &&
    typeof obj.row === "number" &&
    ("vlcCode" in obj) &&
    Array.isArray(obj.details)
  );
}

// Render the row-level bulk error into a string
function renderBulkRow(obj: any): string {
  let header = `<b>Row ${obj.row} (VLC Code: ${obj.vlcCode}):</b>`;
  let detailsHtml = "";
  if (Array.isArray(obj.details)) {
    detailsHtml =
      `<ul class="ml-4 mb-1">` +
      obj.details
        .map((item: any) => {
          let msg = "";
          if (item.error) {
            msg += item.error;
          }
          if (item.details) {
            msg += "<br/>" + item.details;
          }
          return `<li>${msg}</li>`;
        })
        .join("") +
      `</ul>`;
  }
  return header + "<br/>" + detailsHtml;
}

// Parse the server's detailedErrors payload (array or object of arrays)
function parseDetailedErrors(payload: any): (string | object)[] | undefined {
  const toEntry = (detail: any) => {
    if (typeof detail === "string") {
      try {
        return JSON.parse(detail);
      } catch {
        return detail;
      }
    }
    return detail;
  };

  if (Array.isArray(payload)) {
    return payload.map(toEntry);
  }
  if (payload && typeof payload === "object") {
    return Object.values(payload).flat().map(toEntry);
  }
  return undefined;
}

// ---------------- COMPONENT ----------------
export default function ManageAssets() {

  const [alert, setAlert] = useState<AlertState>({
    isEnable: false,
    variant: "info",
    title: "",
    message: "",
    detailedErrors: undefined,
  });

  const [formData, setFormData] = useState<AssetReport>(getEmptyForm());

  const [vlcSearch, setVlcSearch] = useState("");
  const [vlcOptions, setVlcOptions] = useState<Vendor[]>([]);
  const [selectedAsset, setSelectedAsset] = useState<AssetReport | null>(null);
  // Every record the selected VLC already has, one per RT No
  const [vlcRecords, setVlcRecords] = useState<AssetReport[]>([]);
  const [selectedVendorName, setSelectedVendorName] = useState("");
  const [loading, setLoading] = useState(false);

  // Bulk upload
  const [isUploading, setIsUploading] = useState(false);
  const [uploadResult, setUploadResult] = useState<UploadResultType>(null);

  // Ref for file input (hidden file input)

  // ---------------- HANDLERS ----------------
  const handleChange = (field: string, value: string) => {
    const isNumericField = NUMERIC_FIELD_KEYS.includes(field as AssetFieldKey);
    setFormData((prev) => {
      if (isNumericField) {
        return { ...prev, [field]: value === "" ? "" : Number(value) };
      }
      return { ...prev, [field]: value };
    });
  };

  // Search every vendor by vendor id (or name), not just the VLCs that
  // already have an asset record.
  const handleSearch = async (query: string) => {
    setVlcSearch(query);
    if (query.length < 2) {
      setVlcOptions([]);
      return;
    }
    try {
      setLoading(true);
      const res = await api.get(`/api/sub-admin/search-vendors`, {
        params: { search: query, limit: 10 },
        
      });
      setVlcOptions(res.data.data || []);
    } catch (error) {
      console.error("Error searching vendors:", error);
      setVlcOptions([]);
    } finally {
      setLoading(false);
    }
  };

  // Load one of the VLC's existing records into the form for editing
  const loadRecord = (record: AssetReport, vendorName?: string) => {
    setSelectedAsset(record);
    // Merge onto an empty form so every input stays controlled even when the
    // stored record predates one of the fields.
    setFormData({
      ...getEmptyForm(),
      ...record,
      vlcName: record.vlcName || vendorName || "",
    });
  };

  // Picking a vendor loads its asset record if one exists (edit mode),
  // otherwise it starts a blank form pre-filled with the vendor (create mode).
  // A VLC may hold several records — one per RT No — so all of them are kept
  // and offered in a selector.
  const handleSelectVendor = async (vendor: Vendor) => {
    setVlcOptions([]);
    setVlcSearch(vendor.vendorId);
    setAlert((prev) => ({ ...prev, isEnable: false }));

    const prefilled: AssetReport = {
      ...getEmptyForm(),
      vlcCode: vendor.vendorId,
      vlcName: vendor.name || "",
    };

    setSelectedVendorName(vendor.name || "");

    try {
      setLoading(true);
      const res = await api.get(
        `/api/sub-admin/get-asset-by-vlc-code`,
        {
          params: { vlcCode: vendor.vendorId },
          
        }
      );

      const records: AssetReport[] = res.data?.records || [];
      setVlcRecords(records);

      if (records.length > 0) {
        loadRecord(records[0], vendor.name);
      } else {
        setSelectedAsset(null);
        setFormData(prefilled);
      }
    } catch (error) {
      console.error("Error loading asset record:", error);
      setVlcRecords([]);
      setSelectedAsset(null);
      setFormData(prefilled);
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Error",
        message:
          "Could not check for an existing asset record for this VLC. Saving may fail if one already exists.",
      });
    } finally {
      setLoading(false);
    }
  };

  // Start a new RT entry for the VLC that is already selected
  const handleNewRtEntry = () => {
    setSelectedAsset(null);
    setFormData({
      ...getEmptyForm(),
      vlcCode: formData.vlcCode,
      vlcName: formData.vlcName,
    });
  };

  const handleNewRecord = () => {
    setSelectedAsset(null);
    setFormData(getEmptyForm());
    setVlcSearch("");
    setVlcRecords([]);
    setSelectedVendorName("");
  };

  const handleSaveEntry = async () => {
    try {
      let res;
      if (selectedAsset) {
        res = await api.post(
          `/api/sub-admin/update-assets-report`,
          formData,
          {
            
          }
        );
        setAlert({
          isEnable: true,
          variant: "success",
          title: "Success",
          message: "Asset updated successfully ✅",
        });
      } else {
        res = await api.post(
          `/api/sub-admin/add-assets-report`,
          formData,
          {
            
          }
        );
        setAlert({
          isEnable: true,
          variant: "success",
          title: "Success",
          message: "New asset added successfully ✅",
        });
      }
      const saved = res.data.data;
      if (saved) {
        setSelectedAsset(saved);
        setFormData({ ...getEmptyForm(), ...saved });
        // Keep the RT selector in step with what was just saved
        setVlcRecords((prev) => {
          const others = prev.filter((r) => r._id !== saved._id);
          return [...others, saved].sort((a, b) =>
            (a.rtNo || "").localeCompare(b.rtNo || "")
          );
        });
      } else {
        setSelectedAsset(saved);
      }
    } catch (error: any) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Error",
        message:
          error?.response?.data?.message ||
          error?.response?.data?.error ||
          "Failed to save asset",
        detailedErrors: parseDetailedErrors(
          error?.response?.data?.detailedErrors
        ),
      });
    }
  };

  // ------------ Bulk Excel Upload (with explicit upload button) ---------------
  // Store selected file for upload
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [uploadKey, setUploadKey] = useState(0);

  // On upload button click
  const handleUploadButtonClick = async () => {
    if (!selectedFile) {
      setUploadResult({ variant: "error", msg: "Please select an Excel file to upload." });
      return;
    }

    setIsUploading(true);
    try {
      const upForm = new FormData();
      upForm.append("file", selectedFile);

      const res = await api.post(
        `/api/sub-admin/upload-assets-excel`,
        upForm,
        {
          headers: {
            "Content-Type": "multipart/form-data",
          },
        }
      );

      setUploadResult({
        variant: "success",
        msg: res?.data?.message || "Bulk asset upload was successful.",
        detailedErrors: undefined,
      });
      setSelectedFile(null);
      setUploadKey((k) => k + 1);
    } catch (err: any) {
      setUploadResult({
        variant: "error",
        msg:
          err?.response?.data?.message ||
          err?.response?.data?.error ||
          "Failed to upload the Excel sheet",
        detailedErrors: parseDetailedErrors(
          err?.response?.data?.detailedErrors
        ),
      });
    } finally {
      setIsUploading(false);
    }
  };

  // ---------------- RENDER ----------------
  return (
    <div className="row">
      <div className="col-xl-8">
        <div className="card">
          <div className="card-body">
            <div className="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
              <div>
                <h4 className="card-title">Manage assets</h4>
                <p className="card-title-desc mb-0">Pick a VLC to load its record, or fill the form to create one.</p>
              </div>
              <div className="d-flex align-items-center gap-2 df-vlc-search">
                <Select2
                  options={vlcOptions.map((v) => ({ value: String(v._id), label: `${v.vendorId} - ${v.name}` }))}
                  value=""
                  placeholder="Search VLC code or vendor…"
                  onQueryChange={handleSearch}
                  loading={loading}
                  noResultsText={vlcSearch.trim().length >= 2 ? `No vendor found for "${vlcSearch.trim()}".` : "Type at least 2 characters"}
                  onChange={(id) => {
                    const vendor = vlcOptions.find((v) => String(v._id) === id);
                    if (vendor) handleSelectVendor(vendor);
                  }}
                />
                {selectedAsset && (
                  <button type="button" className="btn btn-soft-primary text-nowrap" onClick={handleNewRecord}>
                    <i className="bx bx-plus me-1" /> New Record
                  </button>
                )}
              </div>
            </div>

            {alert.isEnable && (
              <div className="mb-3">
                <Alert
                  variant={alert.variant as any}
                  title={alert.title}
                  message={String(alert.message) +
              (alert.detailedErrors && alert.detailedErrors.length > 0
                ? "\n" + alert.detailedErrors.map((errMsg) => `- ${formatDetailedError(errMsg).replace(/<[^>]+>/g, "")}`).join("\n")
                : "")}
                />
              </div>
            )}

            {/* A VLC can have several RT No entries: choose which one to edit. */}
            {vlcRecords.length > 1 && (
              <div className="d-flex flex-wrap align-items-center gap-2 mb-3">
                <span className="text-muted">This VLC has {vlcRecords.length} entries:</span>
                <div className="btn-group btn-group-sm" role="group">
                  {vlcRecords.map((record) => (
                    <button
                      key={record._id}
                      type="button"
                      onClick={() => loadRecord(record, selectedVendorName)}
                      className={`btn ${selectedAsset?._id === record._id ? "btn-primary" : "btn-outline-primary"}`}
                    >
                      RT {record.rtNo || "—"}
                    </button>
                  ))}
                </div>
                <button type="button" onClick={handleNewRtEntry} className="btn btn-sm btn-light">
                  <i className="bx bx-plus me-1" /> New RT entry
                </button>
              </div>
            )}

            <form
              onSubmit={(e) => {
                e.preventDefault();
                handleSaveEntry();
              }}
            >
              <div className="row">
                {/* VLC Code + RT No identify the record, so they lock once an entry is loaded. */}
                <div className="col-md-4">
                  <FormField label="VLC Code" htmlFor="ma-vlc" required>
                    <IconInput
                      id="ma-vlc"
                      icon="bx-barcode"
                      placeholder="e.g. 123456"
                      value={formData.vlcCode ?? ""}
                      disabled={!!selectedAsset}
                      onChange={(e) => handleChange("vlcCode", e.target.value)}
                    />
                  </FormField>
                </div>
                <div className="col-md-3">
                  <FormField label="RT No" htmlFor="ma-rt">
                    <input id="ma-rt" className="form-control" placeholder="e.g. 12" value={formData.rtNo ?? ""} disabled={!!selectedAsset} onChange={(e) => handleChange("rtNo", e.target.value)} />
                  </FormField>
                </div>
                <div className="col-md-5">
                  <FormField label="VLC Name" htmlFor="ma-name">
                    <input id="ma-name" className="form-control" placeholder="e.g. Vendor A" value={formData.vlcName ?? ""} onChange={(e) => handleChange("vlcName", e.target.value)} />
                  </FormField>
                </div>
              </div>

              <h5 className="font-size-14 mb-3">
                <i className="bx bx-package me-1" /> Quantities
              </h5>
              <div className="row">
                {NUMERIC_FIELD_KEYS.map((field) => (
                  <div className="col-sm-6 col-lg-4" key={field}>
                    <FormField label={ASSET_FIELDS[field]} htmlFor={`ma-${field}`}>
                      <TouchSpin id={`ma-${field}`} value={formData[field] ?? ""} placeholder="0" onChange={(v) => handleChange(field, v)} />
                    </FormField>
                  </div>
                ))}
              </div>

              {TEXT_FIELDS.map((field) => (
                <FormField key={field} label="Remark" htmlFor={`ma-${field}`}>
                  <MaxLengthInput
                    id={`ma-${field}`}
                    textarea
                    rows={3}
                    maxLength={500}
                    threshold={50}
                    placeholder="Remarks or notes…"
                    value={formData[field] ?? ""}
                    onChange={(e: React.ChangeEvent<HTMLInputElement & HTMLTextAreaElement>) => handleChange(field, e.target.value)}
                  />
                </FormField>
              ))}

              <div className="d-flex justify-content-end">
                <button type="submit" className="btn btn-primary waves-effect waves-light">
                  <i className="bx bx-save me-1" /> {selectedAsset ? "Update Entry" : "Save Entry"}
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <div className="col-xl-4">
        <div className="card">
          <div className="card-body">
            <h4 className="card-title">Bulk assets upload</h4>
            <p className="card-title-desc">Upload many VLC records at once from an Excel sheet.</p>
            {uploadResult && (
              <div className="mb-3">
                <Alert variant={uploadResult.variant as any} title={uploadResult.variant === "success" ? "Success" : "Error"} message={String(uploadResult.msg) +
              (uploadResult.detailedErrors && uploadResult.detailedErrors.length > 0
                ? "\n" + uploadResult.detailedErrors.map((errMsg) => `- ${formatDetailedError(errMsg).replace(/<[^>]+>/g, "")}`).join("\n")
                : "")} />
              </div>
            )}
            <FileDropzone
              file={selectedFile}
              disabled={isUploading}
              resetKey={uploadKey}
              onChange={(file) => {
                setUploadResult(null);
                if (file && !/\.xlsx?$/i.test(file.name)) {
                  setUploadResult({ variant: "error", msg: "Please upload a valid Excel file (.xlsx, .xls)" });
                  setSelectedFile(null);
                  return;
                }
                setSelectedFile(file);
              }}
            />
            <div className="d-grid mt-3">
              <button type="button" className="btn btn-primary waves-effect waves-light" onClick={handleUploadButtonClick} disabled={isUploading || !selectedFile}>
                {isUploading ? <span className="spinner-border spinner-border-sm me-1" /> : <i className="bx bx-upload me-1" />}
                Upload
              </button>
            </div>
            <div className="text-center mt-3">
              <a href="/sample-reports/sample-assets-report.xlsx" download className="font-size-13">
                <i className="bx bx-download me-1" />
                Download sample Excel template
              </a>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
