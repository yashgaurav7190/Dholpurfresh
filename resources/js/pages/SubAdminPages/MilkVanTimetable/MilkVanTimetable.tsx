import { useEffect, useState } from "react";
import api from "@/lib/api";
import { recordStatusColumn, useRecordActions } from "@/skote/recordActions";
import DataTable from "@/skote/DataTable";
import { FileDropzone } from "@/skote/form";
import { LoadingCard } from "@/skote/widgets";

interface Timetable {
  originalFileName: string;
  sheetName: string;
  columns: string[];
  rows: Record<string, string>[];
  uploadedAt: string;
}

export default function MilkVanTimetable() {
  const [timetable, setTimetable] = useState<Timetable | null>(null);
  const [file, setFile] = useState<File | null>(null);
  const [loading, setLoading] = useState(true);
  const [uploading, setUploading] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [editingRoute, setEditingRoute] = useState<string | null>(null);
  const [editingRow, setEditingRow] = useState<Record<string, string> | null>(null);
  const [uploadKey, setUploadKey] = useState(0);

  const records = useRecordActions<Record<string, string>>({
    type: "timetable-rows",
    label: (r) => `timetable row of route ${r.routeNumber}`,
  });

  const fetchTimetable = async () => {
    try {
      setLoading(true);
      const response = await api.get(
        `/api/sub-admin/milk-van-timetable`,
        { params: records.params }
      );
      setTimetable(response.data.timetable || null);
    } catch (requestError: any) {
      setError(requestError.response?.data?.message || "Failed to load timetable.");
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchTimetable();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [records.version, records.showDeleted]);

  const handleUpload = async () => {
    if (!file) {
      setError("Please select an Excel timetable file.");
      return;
    }

    try {
      setUploading(true);
      setError("");
      setMessage("");
      const formData = new FormData();
      formData.append("file", file);
      const response = await api.post(
        `/api/sub-admin/milk-van-timetable`,
        formData,
        { headers: { "Content-Type": "multipart/form-data" } },
      );
      setTimetable(response.data.timetable);
      setMessage("Timetable uploaded and saved successfully.");
      setFile(null);
      setUploadKey((k) => k + 1);
    } catch (requestError: any) {
      setError(requestError.response?.data?.message || "Failed to upload timetable.");
    } finally {
      setUploading(false);
    }
  };

  const startEditing = (row: Record<string, string>) => {
    setEditingRoute(String(row.routeNumber));
    setEditingRow({ ...row });
    setError("");
    setMessage("");
  };

  const saveRow = async () => {
    if (!editingRoute || !editingRow || !timetable) return;
    try {
      setError("");
      const response = await api.put(
        `/api/sub-admin/milk-van-timetable/${encodeURIComponent(editingRoute)}`,
        { row: editingRow }
      );
      setTimetable(response.data.timetable);
      setEditingRoute(null);
      setEditingRow(null);
      setMessage("Timetable row updated successfully.");
    } catch (requestError: any) {
      setError(requestError.response?.data?.message || "Failed to update timetable row.");
    }
  };

  const isRouteColumn = (column: string) =>
    /^(route|route no|route number|rt no)$/i.test(
      column.toLowerCase().replace(/[._-]+/g, " ").replace(/\s+/g, " ").trim(),
    );

  return (
    <div className="row">
      <div className="col-xl-4">
        <div className="card">
          <div className="card-body">
            <h4 className="card-title">Milk van timetable</h4>
            <p className="card-title-desc">Upload the Excel timetable. Uploading again replaces your current timetable.</p>
            <FileDropzone file={file} onChange={setFile} disabled={uploading} resetKey={uploadKey} />
            <button type="button" className="btn btn-primary w-100 mt-3" onClick={handleUpload} disabled={uploading || !file}>
              <i className={`bx ${uploading ? "bx-loader-alt bx-spin" : "bx-upload"} me-1`} />
              {uploading ? "Uploading…" : timetable ? "Update timetable" : "Upload timetable"}
            </button>
            <a href="/sample-reports/Milk-Van-Timetable.xlsx" download className="btn btn-link w-100 mt-1" target="_blank" rel="noopener noreferrer">
              <i className="bx bx-download me-1" />
              Download sample file
            </a>
            {message && <div className="alert alert-success mt-3 mb-0">{message}</div>}
            {error && <div className="alert alert-danger mt-3 mb-0">{error}</div>}
          </div>
        </div>

        {timetable && (
          <div className="card">
            <div className="card-body">
              <h4 className="card-title mb-3">Current file</h4>
              <div className="table-responsive">
                <table className="table table-nowrap mb-0">
                  <tbody>
                    <tr>
                      <th scope="row">File</th>
                      <td className="text-wrap">{timetable.originalFileName}</td>
                    </tr>
                    <tr>
                      <th scope="row">Sheet</th>
                      <td>{timetable.sheetName}</td>
                    </tr>
                    <tr>
                      <th scope="row">Rows</th>
                      <td>{timetable.rows.length}</td>
                    </tr>
                    <tr>
                      <th scope="row">Updated</th>
                      <td>{new Date(timetable.uploadedAt).toLocaleString()}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        )}
      </div>

      <div className="col-xl-8">
        <div className="card">
          <div className="card-body">
            <h4 className="card-title mb-3">Current timetable</h4>
        {loading ? (
          <LoadingCard />
        ) : !timetable ? (
          <div className="text-center text-muted df-empty">
            <i className="bx bx-bus display-6 d-block mb-2" />
            No timetable has been uploaded yet.
          </div>
        ) : (
          <>
            <DataTable<Record<string, string>>
              id="sub-admin-milk-van-timetable"
              rows={timetable.rows}
              rowKey={(row, i) => row._id ?? i}
              emptyMessage={records.showDeleted ? "No deleted rows." : "The timetable has no rows."}
              toolbar={records.toggle}
              columns={[
                ...timetable.columns.map((column, i) => ({
                  key: column,
                  header: column,
                  priority: (i < 3 ? 1 : Math.min(6, i - 1)) as 1 | 2 | 3 | 4 | 5 | 6,
                  value: (row: Record<string, string>) => row[column] ?? "",
                  render: (row: Record<string, string>) =>
                    editingRoute === String(row.routeNumber) && editingRow ? (
                      <input
                        value={editingRow[column] ?? ""}
                        disabled={isRouteColumn(column)}
                        onChange={(event) => setEditingRow({ ...editingRow, [column]: event.target.value })}
                        className="form-control form-control-sm df-cell-input"
                      />
                    ) : (
                      row[column] || "-"
                    ),
                })),
                recordStatusColumn<Record<string, string>>(),
                {
                  key: "__actions",
                  header: "Actions",
                  sortable: false,
                  searchable: false,
                  render: (row: Record<string, string>) =>
                    editingRoute === String(row.routeNumber) ? (
                      <div className="d-flex gap-1">
                        <button type="button" onClick={saveRow} className="btn btn-sm btn-success">
                          Save
                        </button>
                        <button
                          type="button"
                          onClick={() => {
                            setEditingRoute(null);
                            setEditingRow(null);
                          }}
                          className="btn btn-sm btn-light"
                        >
                          Cancel
                        </button>
                      </div>
                    ) : records.buttons(row, { onEdit: () => startEditing(row) }),
                },
              ]}
            />
          </>
        )}
          </div>
        </div>
      </div>
      {records.element}
    </div>
  );
}
