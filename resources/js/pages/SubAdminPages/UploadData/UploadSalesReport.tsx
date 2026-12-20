import { asFileEvent, DatePicker, FileDropzone, FormField, IconInput, MaxLengthInput, TouchSpin } from "@/skote/form";
import Alert from "../../../components/ui/alert/Alert";
import { useState } from "react";
import api from "@/lib/api";

interface AlertState {
  isEnable: boolean;
  variant: "success" | "error" | "warning" | "info";
  title: string;
  message: string;
}

export default function UploadSalesSheet() {
  const [file, setFile] = useState<File | null>(null);
  const [formData, setFormData] = useState({
    vlcUploaderCode: "",
    itemCode: "",
    itemName: "",
    quantity: "",
    docDate: "",
  });
  const [loading, setLoading] = useState(false);
  const [alert, setAlert] = useState<AlertState>({
    isEnable: false,
    variant: "info",
    title: "",
    message: "",
  });

  // 📌 Handle file input
  const handleFileChange = (event: React.ChangeEvent<HTMLInputElement>) => {
    const selectedFile = event.target.files?.[0];

    if (selectedFile) {
      const allowedTypes = [
        "application/vnd.ms-excel", // .xls
        "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", // .xlsx
      ];

      if (allowedTypes.includes(selectedFile.type)) {
        setFile(selectedFile);
        // Clear any previous file-related alerts if a valid file is selected
        setAlert({
          isEnable: false,
          variant: "info",
          title: "",
          message: "",
        });
      } else {
        setFile(null); // Reset file state
        setAlert({
          isEnable: true,
          variant: "error",
          title: "Invalid File Type",
          message: "❌ Only Excel files (.xls, .xlsx) are allowed.",
        });
        // Optionally clear the input field value to allow re-selection of the same file
        event.target.value = "";
      }
    } else {
      setFile(null); // If no file is selected (e.g., user cancels selection)
      // Clear any file-related alerts
      setAlert({
        isEnable: false,
        variant: "info",
        title: "",
        message: "",
      });
    }
  };

  // 📌 Upload Excel File
  const handleUploadExcel = async () => {
    if (!file) {
      setAlert({
        isEnable: true,
        variant: "warning",
        title: "Missing File",
        message: "⚠️ Please select an Excel file before uploading.",
      });
      return;
    }

    const data = new FormData();
    data.append("file", file);

    try {
      setLoading(true);

      const res = await api.post(
        `/api/sub-admin/upload-sales-report`,
        data,
        {
          headers: {
            "Content-Type": "multipart/form-data",
          },
        }
      );

      setAlert({
        isEnable: true,
        variant: "success",
        title: "Upload Successful",
        message: `${res.data.message} (${res.data.rowsLength} rows saved)`,
      });
    } catch (err: any) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Upload Failed",
        message:
          err.response?.data?.error || "❌ Failed to upload sales report.",
      });
    } finally {
      setLoading(false);
    }
  };

  // 📌 Handle form field change
  const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    setFormData({ ...formData, [e.target.name]: e.target.value });
  };

  // 📌 Save Manual Entry
  const handleSaveEntry = async () => {
    const { itemCode, itemName, vlcUploaderCode, quantity, docDate } = formData;

    if (!itemCode || !itemName || !vlcUploaderCode || !quantity || !docDate) {
      setAlert({
        isEnable: true,
        variant: "warning",
        title: "Validation Error",
        message: "⚠️ All fields are required.",
      });
      return;
    }

    try {
      setLoading(true);

      const res = await api.post(
        `/api/sub-admin/add-sales-report`,
        { itemCode, itemName, vlcUploaderCode, quantity, docDate },
        {
          
        }
      );

      setAlert({
        isEnable: true,
        variant: "success",
        title: "Entry Saved",
        message: res.data.message,
      });

      // reset form
      setFormData({
        vlcUploaderCode: "",
        itemCode: "",
        itemName: "",
        quantity: "",
        docDate: "",
      });
    } catch (err: any) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Save Failed",
        message: err.response?.data?.error || "❌ Failed to save sales report.",
      });
    } finally {
      setLoading(false);
    }
  };

  const setField = (name: keyof typeof formData, value: string) => setFormData((prev) => ({ ...prev, [name]: value }));

  return (
    <>
      {alert.isEnable && (
        <div className="mb-3">
          <Alert variant={alert.variant as any} title={alert.title} message={alert.message} />
        </div>
      )}
      <div className="row">
        <div className="col-xl-5">
          <div className="card">
            <div className="card-body">
              <h4 className="card-title">Upload sales register</h4>
              <p className="card-title-desc">Sales export (.xlsx) with Document_date, VLC Uploader Code, Item Code, Item Name and Quantity.</p>
              <FileDropzone file={file} onChange={(f) => handleFileChange(asFileEvent(f))} disabled={loading} />
              <div className="d-grid mt-3">
                <button type="button" className="btn btn-primary waves-effect waves-light" onClick={handleUploadExcel} disabled={loading || !file}>
                  {loading ? <span className="spinner-border spinner-border-sm me-1" /> : <i className="bx bx-upload me-1" />}
                  Upload
                </button>
              </div>
              <div className="text-center mt-3">
                <a href="/sample-reports/Sales_Sample_Report.xlsx" download className="font-size-13">
                  <i className="bx bx-download me-1" />
                  Download sales sample report
                </a>
              </div>
            </div>
          </div>
        </div>

        <div className="col-xl-7">
          <div className="card">
            <div className="card-body">
              <h4 className="card-title">Record entry</h4>
              <p className="card-title-desc">Add a single sales record.</p>
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  handleSaveEntry();
                }}
              >
                <div className="row">
                  <div className="col-md-6">
                    <FormField label="Vendor Code" htmlFor="s-vlc" required>
                      <IconInput id="s-vlc" icon="bx-barcode" name="vlcUploaderCode" placeholder="123456" value={formData.vlcUploaderCode} onChange={handleChange} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Document Date" required>
                      <DatePicker value={formData.docDate} max={new Date().toISOString().slice(0, 10)} onChange={(v) => setField("docDate", v)} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Item Code" htmlFor="s-code" required>
                      <input id="s-code" className="form-control" name="itemCode" placeholder="e.g. CF01" value={formData.itemCode} onChange={handleChange} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Item Name" htmlFor="s-name" required>
                      <MaxLengthInput id="s-name" name="itemName" maxLength={120} threshold={20} placeholder="e.g. Cattle Feed" value={formData.itemName} onChange={handleChange} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Quantity" required>
                      <TouchSpin value={formData.quantity} decimals={2} step={1} placeholder="1" onChange={(v) => setField("quantity", v)} />
                    </FormField>
                  </div>
                </div>
                <div className="d-flex justify-content-end">
                  <button type="submit" className="btn btn-primary waves-effect waves-light" disabled={loading}>
                    <i className="bx bx-save me-1" /> Save Entry
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
    </>
  );
}
