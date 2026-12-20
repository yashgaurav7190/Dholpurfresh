import { DatePicker, FormField, Select2, TouchSpin } from "@/skote/form";

import { useEffect, useState } from "react";
import api from "@/lib/api";
import { recordStatusColumn, useRecordActions } from "@/skote/recordActions";
import ReportTable from "@/skote/ReportTable";
import RecordsTable from "@/skote/RecordsTable";
import { formatNumber, StatCard } from "@/skote/widgets";
import { Modal } from "../../../components/ui/modal";
import { useSidebar } from "../../../context/SidebarContext";

interface History {
  [key: string]: any;
}

interface MilkReport {
  history?: History[];
  edited?: boolean;
  [key: string]: any;
}

interface Summary {
  totalMilkWeightLtr: number;
  totalFatPercentage: number;
  totalSnfPercentage: number;
  totalRecords: number;
}

// Helper function to check if value is a valid date string (or object)
function isDateLike(val: any) {
  // Only YYYY-MM-DD… strings: Chrome also parses names such as "VLC 1" as dates.
  if ((typeof val === "string" && /^\d{4}-\d{2}-\d{2}/.test(val)) || val instanceof Date) {
    const d = new Date(val);
    return !isNaN(d.getTime()) && d.getFullYear() > 1970 && d.getFullYear() < 2100;
  }
  return false;
}

function formatAnyDate(val: any, withTime = false) {
  // Only attempt date formatting if it's date-like
  if (isDateLike(val)) {
    const date = new Date(val);
    return new Intl.DateTimeFormat("en-GB", {
      day: "2-digit",
      month: "short",
      year: "numeric",
      ...(withTime && { hour: "2-digit", minute: "2-digit" }),
    }).format(date);
  }
  return val;
}

// Props interface using BulkDeleteState from parent props style
interface BulkDeleteState {
  open: boolean;
  date: string;
  shift: "" | "All" | "Morning" | "Evening";
  error: string;
  confirm: boolean;
  loading: boolean;
  success: string;
}

interface SubAdminExcelDataTableProps {
  startDate: string;
  setStartDate: React.Dispatch<React.SetStateAction<string>>;
  endDate: string;
  setEndDate: React.Dispatch<React.SetStateAction<string>>;
  shiftFilter: "" | "All" | "Morning" | "Evening";
  setShiftFilter: React.Dispatch<React.SetStateAction<"" | "All" | "Morning" | "Evening">>;
  openBulkDeleteModal: () => void;
  page: number;
  setPage: React.Dispatch<React.SetStateAction<number>>;
  bulkDelete: BulkDeleteState;
  setBulkDelete: React.Dispatch<React.SetStateAction<BulkDeleteState>>;
  // Add compatible single prop if passed in (optional, to match parent): 
  BulkDeleteState?: BulkDeleteState;
}

// Shown while there are no records (columns otherwise come from the data).
const DEFAULT_COLUMNS = ["docDate", "shift", "vlcUploaderCode", "vlcName", "milkWeightLtr", "fatPercentage", "snfPercentage", "uploadedOn"];

export default function SubAdminExcelDataTable({
  startDate,

  endDate,

  shiftFilter,


  page,
  setPage,
  bulkDelete,
  setBulkDelete,

}: SubAdminExcelDataTableProps) {
  const [reports, setReports] = useState<MilkReport[]>([]);
  const [columns, setColumns] = useState<string[]>([]);
  const [loading, setLoading] = useState(false);

  const [limit, setLimit] = useState(10);
  const [total, setTotal] = useState(0);
  const [summary, setSummary] = useState<Summary>({
    totalMilkWeightLtr: 0,
    totalFatPercentage: 0,
    totalSnfPercentage: 0,
    totalRecords: 0,
  });

  const [isEditModalOpen, setIsEditModalOpen] = useState(false);
  const [editData, setEditData] = useState<MilkReport | null>(null);

  const { searchText, setSearchText } = useSidebar();
  const records = useRecordActions<MilkReport>({
    type: "milk-reports",
    label: (r) => `milk report of ${r.vlcName || r.vlcUploaderCode}, ${formatAnyDate(r.docDate)} ${r.shift ?? ""}`.trim(),
    disableHint: "Supervisors and vendors no longer see it and it is left out of the totals. It can be enabled again at any time.",
    onToggleDeleted: () => setPage(1),
  });

  const openEditModal = (report: MilkReport) => {
    setEditData({ ...report });
    setIsEditModalOpen(true);
  };

  const closeBulkDeleteModal = () => {
    setBulkDelete({
      open: false,
      date: "",
      shift: "",
      error: "",
      confirm: false,
      loading: false,
      success: "",
    });
  };

  const handleBulkDeleteSubmit = () => {
    // validation
    if (!bulkDelete.date) {
      setBulkDelete((prev) => ({ ...prev, error: "Please select a date." }));
      return;
    }
    if (!bulkDelete.shift) {
      setBulkDelete((prev) => ({ ...prev, error: "Please select a shift." }));
      return;
    }
    setBulkDelete((prev) => ({ ...prev, error: "", confirm: true }));
  };

  const handleConfirmBulkDelete = async () => {
    setBulkDelete((prev) => ({ ...prev, loading: true, error: "", success: "" }));
    try {
      // Updated endpoint - call sales report bulk delete route (POST)
      // /api/sub-admin/bulk-delete-sales-reports (body: { date: ..., shift: ... })
      await api.post(
        `/api/sub-admin/bulk-delete-milk-reports`,
        {
          date: bulkDelete.date,
          shift: bulkDelete.shift,
        },
        {
          
        }
      );
      // If success:
      setBulkDelete((prev) => ({
        ...prev,
        loading: false,
        confirm: false,
        success: "Bulk delete successful!",
      }));
      // Refresh table:
      fetchReports(page, searchText, startDate, endDate, shiftFilter);
      setTimeout(() => {
        closeBulkDeleteModal();
      }, 1200);
    } catch (err: any) {
      let msg =
        err?.response?.data?.message ||
        err?.message ||
        "Error in bulk delete";
      setBulkDelete((prev) => ({
        ...prev,
        loading: false,
        confirm: false,
        error: msg,
      }));
    }
  };

  const handleUpdateReport = async () => {
    try {
      const id = editData?._id;
      if (!id) return;

      const body = {
        docDate: editData.docDate,
        shift: editData.shift,
        vlcName: editData.vlcName,
        vlcUploaderCode: editData.vlcUploaderCode, // <-- ADDED as per instruction
        milkWeightLtr: editData.milkWeightLtr,
        fatPercentage: editData.fatPercentage,
        snfPercentage: editData.snfPercentage,
      };

      await api.put(
        `/api/sub-admin/update-milk-report/${id}`,
        body,
        {
          headers: {
            // Fix: getItem can return string | null. Force to undefined if null
          },
        }
      );

      setIsEditModalOpen(false);
      fetchReports(page, searchText, startDate, endDate, shiftFilter); // refresh table
    } catch (err) {
      console.error("Error updating milk report:", err);
    }
  };

  // NEW: Selected row history
  const [selectedHistory, setSelectedHistory] = useState<History[] | null>(
    null
  );

  const hiddenColumns = [
    "_id",
    "__v",
    "createdAt",
    "updatedAt",
    "uploadedBy",
    "history",
  ];

  // ---- EDIT: fetchReports now supports filters ----
  const fetchReports = async (
    pageNumber: number,
    searchText: string = "",
    startDateParam: string = "",
    endDateParam: string = "",
    shiftParam: "" | "All" | "Morning" | "Evening" = "All"
  ) => {
    try {
      setLoading(true);

      // Compose filter params
      const params: Record<string, any> = {
        page: pageNumber,
        limit,
        search: searchText,
        ...records.params,
      };
      if (startDateParam) params.startDate = startDateParam;
      if (endDateParam) params.endDate = endDateParam;
      if (shiftParam && shiftParam !== "All") params.shift = shiftParam;

      const res = await api.get(
        `/api/sub-admin/get-uploaded-milk-report`,
        {
          params,
          
        }
      );

      setReports(res.data.data || []);
      setColumns(
        res.data.data.length > 0
          ? Object.keys(res.data.data[0]).filter((col) => !hiddenColumns.includes(col))
          : []
      );
      // Paging details are nested under `pagination` in this endpoint.
      setTotal(res.data.pagination?.totalReports ?? 0);
      setSummary({
        totalMilkWeightLtr: Number(res.data.summary?.totalMilkWeightLtr ?? 0),
        totalFatPercentage: Number(res.data.summary?.totalFatPercentage ?? 0),
        totalSnfPercentage: Number(res.data.summary?.totalSnfPercentage ?? 0),
        totalRecords: Number(res.data.summary?.totalRecords ?? 0),
      });

    } catch (err) {
      console.error("Error fetching milk reports:", err);
    } finally {
      setLoading(false);
    }
  };

  const formatDate = (value: string | Date | null, withTime = false) => {
    if (!value) return "";
    const date = new Date(value);
    if (isNaN(date.getTime())) return "";
    return new Intl.DateTimeFormat("en-GB", {
      day: "2-digit",
      month: "short",
      year: "numeric",
      ...(withTime && { hour: "2-digit", minute: "2-digit" }),
    }).format(date);
  };

  // Fetch when page or filters change
  useEffect(() => {
    fetchReports(page, searchText, startDate, endDate, shiftFilter);
    // eslint-disable-next-line
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [page, limit, startDate, endDate, shiftFilter, records.version, records.showDeleted]);

  useEffect(() => {
    // console.log(searchText);
  }, [searchText]);

  // Debounced fetch on searchText change (always reset to page 1)
  useEffect(() => {
    const delay = setTimeout(() => {
      fetchReports(1, searchText, startDate, endDate, shiftFilter);
      setPage(1);
    }, 400);

    return () => clearTimeout(delay);
    // eslint-disable-next-line
  }, [searchText, startDate, endDate, shiftFilter]);

  // Use searchText for filter (local filtering for display, not API)
  const filterText = searchText.trim().toLowerCase();
  const filteredReports = filterText
    ? reports.filter((row) => {
      const rowStr = columns
        .map((col) => {
          // For search, attempt to format as date if value is date-like, else as string
          if (col === "uploadedOn") return formatDate(row[col], true);
          if (col === "docDate") return formatDate(row[col]);
          if (isDateLike(row[col])) return formatAnyDate(row[col], true);
          return row[col] ? String(row[col]) : "";
        })
        .join(" ")
        .toLowerCase();
      return rowStr.includes(filterText);
    })
    : reports;


  return (
    <div>
      {/* SUMMARY CARDS */}
      <div className="row">
        <div className="col-md-6 col-xl-3 mb-4">
          <StatCard label="Total Records" value={formatNumber(summary.totalRecords)} icon="bx-list-ul" tone="primary" />
        </div>
        <div className="col-md-6 col-xl-3 mb-4">
          <StatCard label="Total Milk (Ltr)" value={formatNumber(summary.totalMilkWeightLtr, 2)} icon="bx-droplet" tone="info" />
        </div>
        <div className="col-md-6 col-xl-3 mb-4">
          <StatCard label="Total Fat %" value={formatNumber(summary.totalFatPercentage, 2)} icon="bx-line-chart" tone="warning" />
        </div>
        <div className="col-md-6 col-xl-3 mb-4">
          <StatCard label="Total SNF %" value={formatNumber(summary.totalSnfPercentage, 2)} icon="bx-bar-chart-alt-2" tone="success" />
        </div>
      </div>

      {/* TABLE CARD */}
      <div className="card">
        <div className="card-body">
          <ReportTable<MilkReport>
            id="sub-admin-milk-report"
            columns={(columns.length ? columns : DEFAULT_COLUMNS).filter((c) => c !== "edited")}
            rows={filteredReports}
            loading={loading}
            page={page}
            pageSize={limit}
            total={total}
            onPageChange={setPage}
            onPageSizeChange={(size) => {
              setLimit(size);
              setPage(1);
            }}
            search={searchText}
            onSearchChange={setSearchText}
            emptyMessage="No milk report records found for the current filters."
            toolbar={records.toggle}
            leadingColumns={[
              {
                key: "__actions",
                header: "Action",
                sortable: false,
                searchable: false,
                hideable: false,
                render: (row) => records.buttons(row, { onEdit: () => openEditModal(row) }),
              },
              recordStatusColumn<MilkReport>(),
            ]}
            renderCell={(col, row) => {
              if (col.toLowerCase() === "shift" && typeof row[col] === "string") {
                const shift = row[col].toLowerCase();
                const tone = shift === "morning" ? "warning" : shift === "evening" ? "info" : "secondary";
                return <span className={`badge rounded-pill bg-${tone}-subtle text-${tone} font-size-12`}>{row[col]}</span>;
              }
              return col === "uploadedOn" || col === "createdAt" || col.toLowerCase().includes("date") || isDateLike(row[col])
                ? formatAnyDate(row[col], ["uploadedOn", "createdAt"].includes(col))
                : (row[col] ?? "");
            }}
            extraColumns={
              columns.includes("edited")
                ? [
                    {
                      key: "__history",
                      header: "History",
                      sortable: false,
                      searchable: false,
                      render: (row) =>
                        row.edited ? (
                          <button type="button" className="btn btn-sm btn-soft-info text-nowrap" onClick={() => setSelectedHistory(row.history || [])}>
                            <i className="bx bx-history me-1" />
                            View
                          </button>
                        ) : (
                          <span className="text-muted font-size-12">None</span>
                        ),
                    },
                  ]
                : []
            }
          />
        </div>
      </div>

      {records.element}

      {/* ------------------- BULK DELETE MODAL ------------------- */}
      <Modal
        isOpen={bulkDelete.open}
        onClose={closeBulkDeleteModal}
        title={<span className="text-danger">Bulk delete milk reports</span>}
        footer={
          bulkDelete.success ? (
            <button type="button" className="btn btn-light" onClick={closeBulkDeleteModal}>
              Close
            </button>
          ) : (
            <>
              <button type="button" className="btn btn-light" onClick={closeBulkDeleteModal} disabled={bulkDelete.loading}>
                Cancel
              </button>
              {bulkDelete.confirm ? (
                <button type="button" className="btn btn-danger" onClick={handleConfirmBulkDelete} disabled={bulkDelete.loading}>
                  {bulkDelete.loading ? <span className="spinner-border spinner-border-sm me-1" /> : <i className="bx bx-trash me-1" />}
                  Yes, Bulk Delete
                </button>
              ) : (
                <button type="button" className="btn btn-danger" onClick={handleBulkDeleteSubmit} disabled={bulkDelete.loading}>
                  Delete
                </button>
              )}
            </>
          )
        }
      >
        {bulkDelete.success ? (
          <div className="alert alert-success mb-0">{bulkDelete.success}</div>
        ) : !bulkDelete.confirm ? (
          <>
            <FormField label="Date" required>
              <DatePicker
                value={bulkDelete.date}
                max={new Date().toISOString().slice(0, 10)}
                onChange={(v) => setBulkDelete((prev) => ({ ...prev, date: v, error: "" }))}
              />
            </FormField>
            <FormField label="Shift" required>
              <Select2
                searchable={false}
                options={[
                  { value: "All", label: "All shifts" },
                  { value: "Morning", label: "Morning" },
                  { value: "Evening", label: "Evening" },
                ]}
                value={bulkDelete.shift}
                placeholder="Select shift"
                onChange={(v) => setBulkDelete((prev) => ({ ...prev, shift: v as BulkDeleteState["shift"], error: "" }))}
              />
            </FormField>
            {bulkDelete.error && <div className="alert alert-danger mb-0">{bulkDelete.error}</div>}
          </>
        ) : (
          <>
            <div className="text-center mb-3">
              <i className="bx bx-error-circle display-4 text-danger" />
              <p className="mt-2 mb-0">
                Delete <b>all</b> milk reports for this date and shift?
              </p>
            </div>
            <table className="table table-sm table-bordered mb-3">
              <tbody>
                <tr>
                  <th scope="row" className="w-25">Date</th>
                  <td>{bulkDelete.date ? formatAnyDate(bulkDelete.date) : ""}</td>
                </tr>
                <tr>
                  <th scope="row">Shift</th>
                  <td>{bulkDelete.shift}</td>
                </tr>
              </tbody>
            </table>
            <p className="text-danger font-size-12 mb-0">Only an Admin can restore them, one by one.</p>
            {bulkDelete.error && <div className="alert alert-danger mt-3 mb-0">{bulkDelete.error}</div>}
          </>
        )}
      </Modal>

      {/* ------------------- HISTORY MODAL ------------------- */}
      <Modal isOpen={!!selectedHistory} onClose={() => setSelectedHistory(null)} title="Change history" size="xl">
        {selectedHistory && selectedHistory.length > 0 ? (
          <RecordsTable
            id="sub-admin-milk-history"
            records={selectedHistory as unknown as Record<string, unknown>[]}
            renderCell={(col, h) =>
              col.toLowerCase().includes("date") || col.toLowerCase().includes("time") || isDateLike(h[col])
                ? formatAnyDate(h[col] as string, col === "changedOn" || col.toLowerCase().includes("time"))
                : typeof h[col] === "object"
                  ? JSON.stringify(h[col])
                  : String(h[col] ?? "")
            }
          />
        ) : (
          <p className="text-muted mb-0">No history available.</p>
        )}
      </Modal>

      {/* ------------------- EDIT MODAL ------------------- */}
      <Modal
        isOpen={isEditModalOpen}
        onClose={() => setIsEditModalOpen(false)}
        title="Edit milk report"
        size="lg"
        footer={
          <>
            <button type="button" className="btn btn-light" onClick={() => setIsEditModalOpen(false)}>
              Cancel
            </button>
            <button type="button" className="btn btn-primary" onClick={handleUpdateReport}>
              <i className="bx bx-save me-1" /> Save Changes
            </button>
          </>
        }
      >
        {editData && (
          <div className="row">
            <div className="col-md-6">
              <FormField label="Document Date" required>
                <DatePicker
                  value={isDateLike(editData.docDate) ? new Date(editData.docDate).toISOString().slice(0, 10) : String(editData.docDate ?? "")}
                  max={new Date().toISOString().slice(0, 10)}
                  onChange={(v) => setEditData({ ...editData, docDate: v })}
                />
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
                  value={String(editData.shift ?? "")}
                  onChange={(v) => setEditData({ ...editData, shift: v })}
                />
              </FormField>
            </div>
            <div className="col-md-6">
              <FormField label="VLC Name" htmlFor="em-name">
                <input id="em-name" className="form-control" value={String(editData.vlcName ?? "")} onChange={(e) => setEditData({ ...editData, vlcName: e.target.value })} />
              </FormField>
            </div>
            <div className="col-md-6">
              <FormField label="VLC Uploader Code" htmlFor="em-code">
                <input id="em-code" className="form-control" value={String(editData.vlcUploaderCode ?? "")} onChange={(e) => setEditData({ ...editData, vlcUploaderCode: e.target.value })} />
              </FormField>
            </div>
            <div className="col-md-4">
              <FormField label="Milk Weight">
                <TouchSpin value={editData.milkWeightLtr ?? ""} decimals={2} step={0.5} postfix="L" onChange={(v) => setEditData({ ...editData, milkWeightLtr: v })} />
              </FormField>
            </div>
            <div className="col-md-4">
              <FormField label="FAT">
                <TouchSpin value={editData.fatPercentage ?? ""} decimals={2} step={0.1} max={100} postfix="%" onChange={(v) => setEditData({ ...editData, fatPercentage: v })} />
              </FormField>
            </div>
            <div className="col-md-4">
              <FormField label="SNF">
                <TouchSpin value={editData.snfPercentage ?? ""} decimals={2} step={0.1} max={100} postfix="%" onChange={(v) => setEditData({ ...editData, snfPercentage: v })} />
              </FormField>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}

