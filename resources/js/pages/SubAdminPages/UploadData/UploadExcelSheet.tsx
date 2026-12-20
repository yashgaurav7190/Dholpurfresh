import { asFileEvent, DatePicker, FileDropzone, FormField, IconInput, Select2, TouchSpin } from "@/skote/form";
import { useState } from "react";
import api from "@/lib/api";
import Alert from "../../../components/ui/alert/Alert";

// Milk Report fields from milk.report.schema.js (1-38):
// uploadedOn: Date (filled by backend)
// uploadedBy: ObjectId (filled by backend)
// docDate: Date
// shift: String
// vlcUploaderCode: String
// vlcName: String
// milkWeightLtr: Number
// fatPercentage: Number
// snfPercentage: Number

interface AlertState {
  isEnable: boolean;
  variant: "success" | "error" | "warning" | "info";
  title: string;
  message: string;
}

const initialManualForm = {
  docDate: "",
  shift: "",
  vlcUploaderCode: "",
  vlcName: "",
  milkWeightLtr: "",
  fatPercentage: "",
  snfPercentage: "",
};

export default function UploadExcelSheet() {
  const [file, setFile] = useState<File | null>(null);
  const [loading, setLoading] = useState(false);
  const [manualLoading, setManualLoading] = useState(false);

  const [alert, setAlert] = useState<AlertState>({
    isEnable: false,
    variant: "info",
    title: "",
    message: "",
  });

  const [manualForm, setManualForm] = useState<typeof initialManualForm>(initialManualForm);

  // File upload handlers (Excel)
  const handleFileChange = (event: React.ChangeEvent<HTMLInputElement>) => {
    const selectedFile = event.target.files?.[0];

    if (selectedFile) {
      const allowedTypes = [
        "application/vnd.ms-excel",
        "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
      ];

      if (allowedTypes.includes(selectedFile.type)) {
        setFile(selectedFile);
        setAlert({ isEnable: false, variant: "info", title: "", message: "" });
      } else {
        setFile(null);
        setAlert({
          isEnable: true,
          variant: "error",
          title: "Invalid File Type",
          message: "Only Excel files (.xls, .xlsx) are allowed.",
        });
      }
    } else {
      setFile(null);
      setAlert({ isEnable: false, variant: "info", title: "", message: "" });
    }
  };

  const handleUpload = async () => {
    if (!file) {
      setAlert({
        isEnable: true,
        variant: "warning",
        title: "No file selected",
        message: "Please select an Excel file to upload.",
      });
      return;
    }

    const formData = new FormData();
    formData.append("file", file);

    try {
      setLoading(true);
      setAlert({ isEnable: false, variant: "info", title: "", message: "" });


      const res = await api.post(
        `/api/sub-admin/upload-excel-file`,
        formData,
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
      console.error("Upload failed:", err);
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Upload Failed",
        message: err.response?.data?.error || "Failed to upload Excel file.",
      });
    } finally {
      setLoading(false);
    }
  };

  // Manual entry handlers
  const handleManualChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const { name, value } = e.target;
    setManualForm((prev) => ({
      ...prev,
      [name]: value,
    }));
  };

  const clearManualForm = () => setManualForm(initialManualForm);

  const handleManualSubmit = async () => {
    // Validate required fields
    if (
      !manualForm.docDate ||
      !manualForm.shift ||
      !manualForm.vlcUploaderCode ||
      !manualForm.vlcName ||
      !manualForm.milkWeightLtr ||
      !manualForm.fatPercentage ||
      !manualForm.snfPercentage
    ) {
      setAlert({
        isEnable: true,
        variant: "warning",
        title: "Missing Fields",
        message: "Please fill all required fields in the form.",
      });
      return;
    }

    try {
      setManualLoading(true);
      setAlert({ isEnable: false, variant: "info", title: "", message: "" });


      // API expects docDate as ISO date string
      const payload = {
        docDate: manualForm.docDate, // expect "YYYY-MM-DD"
        shift: manualForm.shift,
        vlcUploaderCode: manualForm.vlcUploaderCode.trim(),
        vlcName: manualForm.vlcName.trim(),
        milkWeightLtr: Number(manualForm.milkWeightLtr),
        fatPercentage: Number(manualForm.fatPercentage),
        snfPercentage: Number(manualForm.snfPercentage),
      };

      await api.post(
        `/api/sub-admin/manual-milk-report-entry`,
        payload,
        {
          
        }
      );

      setAlert({
        isEnable: true,
        variant: "success",
        title: "Entry Successful",
        message: "Milk report entry saved successfully.",
      });
      clearManualForm();
    } catch (err: any) {
      console.error("Manual save failed:", err);
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Save Failed",
        message: err.response?.data?.error || "Failed to save entry.",
      });
    } finally {
      setManualLoading(false);
    }
  };

  const setManual = (name: keyof typeof initialManualForm, value: string) => setManualForm((prev) => ({ ...prev, [name]: value }));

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
              <h4 className="card-title">Upload milk register</h4>
              <p className="card-title-desc">MCC Milk Register export (.xlsx). One Morning and one Evening upload per date.</p>
              <FileDropzone file={file} onChange={(f) => handleFileChange(asFileEvent(f))} disabled={loading} />
              <div className="d-grid mt-3">
                <button type="button" className="btn btn-primary waves-effect waves-light" onClick={handleUpload} disabled={loading || !file}>
                  {loading ? <span className="spinner-border spinner-border-sm me-1" /> : <i className="bx bx-upload me-1" />}
                  Upload
                </button>
              </div>
              <div className="text-center mt-3">
                <a href="/sample-reports/Milk_Sample_Report.xlsx" download className="font-size-13">
                  <i className="bx bx-download me-1" />
                  Download milk sample report
                </a>
              </div>
            </div>
          </div>
        </div>

        <div className="col-xl-7">
          <div className="card">
            <div className="card-body">
              <h4 className="card-title">Record entry</h4>
              <p className="card-title-desc">Add a single milk collection record.</p>
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  handleManualSubmit();
                }}
              >
                <div className="row">
                  <div className="col-md-6">
                    <FormField label="Document Date" required>
                      <DatePicker value={manualForm.docDate} max={new Date().toISOString().slice(0, 10)} onChange={(v) => setManual("docDate", v)} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Shift" required>
                      <Select2
                        searchable={false}
                        options={[
                          { value: "Morning", label: "Morning" },
                          { value: "Evening", label: "Evening" },
                        ]}
                        value={manualForm.shift}
                        placeholder="Select shift"
                        onChange={(v) => setManual("shift", v)}
                      />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Vendor Code" htmlFor="m-code" required>
                      <IconInput id="m-code" icon="bx-barcode" name="vlcUploaderCode" placeholder="123456" value={manualForm.vlcUploaderCode} onChange={handleManualChange} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Vendor Name" htmlFor="m-name" required>
                      <IconInput id="m-name" icon="bx-user" name="vlcName" placeholder="VLC name" value={manualForm.vlcName} onChange={handleManualChange} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="Milk Weight" required>
                      <TouchSpin value={manualForm.milkWeightLtr} decimals={2} step={0.5} postfix="L" placeholder="100" onChange={(v) => setManual("milkWeightLtr", v)} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="FAT" required>
                      <TouchSpin value={manualForm.fatPercentage} decimals={2} step={0.1} max={100} postfix="%" placeholder="4.5" onChange={(v) => setManual("fatPercentage", v)} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="SNF" required>
                      <TouchSpin value={manualForm.snfPercentage} decimals={2} step={0.1} max={100} postfix="%" placeholder="8.5" onChange={(v) => setManual("snfPercentage", v)} />
                    </FormField>
                  </div>
                </div>
                <div className="d-flex justify-content-end gap-2">
                  <button type="button" className="btn btn-light" onClick={clearManualForm}>
                    Reset
                  </button>
                  <button type="submit" className="btn btn-primary waves-effect waves-light" disabled={manualLoading}>
                    {manualLoading ? <span className="spinner-border spinner-border-sm me-1" /> : <i className="bx bx-save me-1" />}
                    Save Entry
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
