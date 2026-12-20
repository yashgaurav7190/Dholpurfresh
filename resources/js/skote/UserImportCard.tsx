import { useState, type ReactNode } from "react";
import api, { apiErrorMessage } from "@/lib/api";
import { FileDropzone } from "@/skote/form";
import DataTable from "@/skote/DataTable";

/**
 * Bulk onboarding from a CSV / Excel sheet (Admins, Sub Admins, Vendors,
 * Supervisors). The server validates every row with the same rules as the
 * single onboarding form; good rows are created, bad rows come back with the
 * sheet row number and the reason.
 */
export interface ImportColumn {
  header: string;
  required?: boolean;
  example: string;
  hint?: string;
}

interface ImportResult {
  row: number;
  name: string;
  email: string;
  code: string;
  status: "created" | "failed";
  message: string;
  _id?: number;
  subAdmin?: string;
  supervisor?: string;
}

interface ImportResponse {
  message: string;
  summary: { total: number; created: number; failed: number };
  results: ImportResult[];
}

interface UserImportCardProps {
  /** e.g. "vendors" — used in texts and the template file name. */
  entity: string;
  endpoint: string;
  columns: ImportColumn[];
  /** Label of the "code" column in the results (Vendor ID, Zone, …). */
  codeLabel?: string;
  onImported?: () => void;
  /** Extra multipart fields sent with the file (e.g. subAdminId). */
  extraData?: Record<string, string>;
  /** Rendered above the dropzone (e.g. a Sub Admin picker). */
  children?: ReactNode;
}

function csvCell(value: string) {
  return /[",\n]/.test(value) ? `"${value.replace(/"/g, '""')}"` : value;
}

export default function UserImportCard({ entity, endpoint, columns, codeLabel, onImported, extraData, children }: UserImportCardProps) {
  const [file, setFile] = useState<File | null>(null);
  const [resetKey, setResetKey] = useState(0);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [result, setResult] = useState<ImportResponse | null>(null);
  const [onlyFailed, setOnlyFailed] = useState(false);

  const downloadTemplate = () => {
    const lines = [columns.map((c) => csvCell(c.header)).join(","), columns.map((c) => csvCell(c.example)).join(",")];
    // BOM so Excel opens the file as UTF-8.
    const blob = new Blob(["\uFEFF" + lines.join("\r\n") + "\r\n"], { type: "text/csv;charset=utf-8" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = `${entity.replace(/\s+/g, "-").toLowerCase()}-import-template.csv`;
    a.click();
    URL.revokeObjectURL(url);
  };

  const upload = async () => {
    if (!file) {
      setError("Please choose a CSV or Excel file.");
      return;
    }
    setBusy(true);
    setError("");
    setResult(null);
    try {
      const data = new FormData();
      data.append("file", file);
      Object.entries(extraData ?? {}).forEach(([k, v]) => v !== "" && data.append(k, v));
      const response = await api.post<ImportResponse>(endpoint, data, { headers: { "Content-Type": "multipart/form-data" } });
      setResult(response.data);
      setOnlyFailed(response.data.summary.failed > 0 && response.data.summary.created > 0);
      setFile(null);
      setResetKey((k) => k + 1);
      if (response.data.summary.created > 0) onImported?.();
    } catch (err) {
      setError(apiErrorMessage(err, `Could not import the ${entity}.`));
    } finally {
      setBusy(false);
    }
  };

  const rows = result ? (onlyFailed ? result.results.filter((r) => r.status === "failed") : result.results) : [];
  const summaryClass = !result
    ? ""
    : result.summary.failed === 0
      ? "alert-success"
      : result.summary.created === 0
        ? "alert-danger"
        : "alert-warning";

  return (
    <div className="card">
      <div className="card-body">
        <div className="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
          <div>
            <h4 className="card-title">Import {entity} from a file</h4>
            <p className="card-title-desc mb-0">
              Upload a CSV or Excel sheet (.csv, .xls, .xlsx) with one row per account. Each row is checked like the form above:
              valid rows are created, rows with problems are listed so you can fix and upload them again.
            </p>
          </div>
          <button type="button" className="btn btn-light btn-sm" onClick={downloadTemplate}>
            <i className="bx bx-download me-1" /> Download template
          </button>
        </div>

        <div className="row">
          <div className="col-lg-5 mb-3 mb-lg-0">
            {children}
            <FileDropzone
              file={file}
              onChange={(f) => {
                setFile(f);
                setError("");
              }}
              accept=".csv,.xls,.xlsx"
              hint="CSV or Excel files (.csv, .xls, .xlsx)"
              disabled={busy}
              resetKey={resetKey}
            />
            <button type="button" className="btn btn-primary w-100 mt-3" onClick={upload} disabled={busy || !file}>
              <i className={`bx ${busy ? "bx-loader-alt bx-spin" : "bx-import"} me-1`} />
              {busy ? "Importing…" : `Import ${entity}`}
            </button>
          </div>
          <div className="col-lg-7">
            <h5 className="font-size-14 mb-2">Columns (first row of the sheet)</h5>
            <div className="table-responsive">
              <table className="table table-sm table-nowrap mb-0">
                <thead className="table-light">
                  <tr>
                    <th>Column</th>
                    <th>Example</th>
                    <th>Notes</th>
                  </tr>
                </thead>
                <tbody>
                  {columns.map((c) => (
                    <tr key={c.header}>
                      <td>
                        {c.header}
                        {c.required && <span className="text-danger ms-1">*</span>}
                      </td>
                      <td className="text-muted">{c.example}</td>
                      <td className="text-muted font-size-12 text-wrap">{c.hint ?? (c.required ? "Required" : "Optional")}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>

        {error && <div className="alert alert-danger mt-3 mb-0">{error}</div>}

        {result && (
          <div className="mt-4">
            <div className={`alert ${summaryClass} d-flex flex-wrap align-items-center gap-3`}>
              <span className="fw-medium">{result.message}</span>
              <span className="badge bg-success-subtle text-success font-size-12">{result.summary.created} created</span>
              <span className="badge bg-danger-subtle text-danger font-size-12">{result.summary.failed} failed</span>
            </div>
            <DataTable<ImportResult>
              id={`import-results-${entity.replace(/\s+/g, "-").toLowerCase()}`}
              rows={rows}
              rowKey={(r) => r.row}
              emptyMessage="No rows to show."
              toolbar={
                result.summary.failed > 0 && result.summary.created > 0 ? (
                  <div className="form-check mb-0">
                    <input id={`only-failed-${entity}`} type="checkbox" className="form-check-input" checked={onlyFailed} onChange={(e) => setOnlyFailed(e.target.checked)} />
                    <label className="form-check-label" htmlFor={`only-failed-${entity}`}>
                      Show failed rows only
                    </label>
                  </div>
                ) : undefined
              }
              columns={[
                { key: "row", header: "Row", value: (r) => r.row, hideable: false },
                {
                  key: "status",
                  header: "Status",
                  value: (r) => r.status,
                  render: (r) =>
                    r.status === "created" ? (
                      <span className="badge bg-success-subtle text-success">Created</span>
                    ) : (
                      <span className="badge bg-danger-subtle text-danger">Failed</span>
                    ),
                },
                ...(codeLabel ? [{ key: "code", header: codeLabel, value: (r: ImportResult) => r.code, priority: 3 as const }] : []),
                ...(result.results.some((r) => r.supervisor)
                  ? [{ key: "supervisor", header: "Supervisor", value: (r: ImportResult) => r.supervisor ?? "" }]
                  : []),
                ...(result.results.some((r) => r.subAdmin)
                  ? [{ key: "subAdmin", header: "Sub Admin", value: (r: ImportResult) => r.subAdmin ?? "", priority: 5 as const }]
                  : []),
                { key: "name", header: "Name", value: (r) => r.name, priority: 2 },
                { key: "email", header: "Email", value: (r) => r.email, priority: 4 },
                { key: "message", header: "Result", value: (r) => r.message, className: "text-wrap", hideable: false },
              ]}
            />
          </div>
        )}
      </div>
    </div>
  );
}
