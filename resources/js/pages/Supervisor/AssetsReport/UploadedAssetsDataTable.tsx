import { useEffect, useState } from "react";
import api from "@/lib/api";
import ReportTable from "@/skote/ReportTable";
import RecordsTable from "@/skote/RecordsTable";
import Modal from "../../../components/ui/modal";

interface MilkReport {
  [key: string]: any;
}

export default function SupervisorUploadedAssetsDataTable() {
  const [reports, setReports] = useState<MilkReport[]>([]);
  const [columns, setColumns] = useState<string[]>([]);
  const [loading, setLoading] = useState(false);
  const [page, setPage] = useState(1);
  const [limit, setLimit] = useState(10);
  const [total, setTotal] = useState(0);

  const [filter, setFilter] = useState<string>(""); // Add filter state
  const [selectedHistory, setSelectedHistory] = useState<any[] | null>(null); // modal state

  const hiddenColumns = ["_id", "__v", "createdAt", "updatedAt", "uploadedBy"];

  const fetchReports = async (pageNumber: number) => {
    try {
      setLoading(true);
      const res = await api.get(
        `/api/supervisor/get-uploaded-assets-report`,
        {
          params: { page: pageNumber, limit },
          
        }
      );

      setReports(res.data.data || []);
      setColumns(
        res.data.data.length > 0
          ? Object.keys(res.data.data[0]).filter(
              (col) => !hiddenColumns.includes(col)
            )
          : []
      );
      setTotal(res.data.totalReports ?? 0);
      setPage(res.data.currentPage || 1);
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

  useEffect(() => {
    fetchReports(page);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [page, limit]);

  // Filtering logic on the whole row, searching all columns, case-insensitive
  const filterText = filter.trim().toLowerCase();
  const filteredReports = filterText
    ? reports.filter((row) => {
        const rowStr = columns
          .map((col) => {
            if (col === "uploadedOn")
              return formatDate(row[col], true);
            if (col === "docDate")
              return formatDate(row[col]);
            if (Array.isArray(row[col]) && col === "history")
              return "history";
            if (typeof row[col] === "object" && row[col] !== null)
              return Object.values(row[col]).join(", ");
            return row[col] !== undefined && row[col] !== null ? String(row[col]) : "";
          })
          .join(" ")
          .toLowerCase();
        return rowStr.includes(filterText);
      })
    : reports;

  return (
    <>
      <ReportTable<any>
        id="supervisor-assets-report"
        columns={columns}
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
        search={filter}
        onSearchChange={setFilter}
        emptyMessage="No asset records for your vendors yet."
        renderCell={(col, row) =>
          col === "uploadedOn" ? (
            formatDate(row[col], true)
          ) : col === "docDate" ? (
            formatDate(row[col])
          ) : Array.isArray(row[col]) && col === "history" ? (
            <button type="button" className="btn btn-sm btn-soft-primary text-nowrap" onClick={() => setSelectedHistory(row[col])}>
              <i className="bx bx-history me-1" />
              History ({row[col].length})
            </button>
          ) : typeof row[col] === "object" && row[col] !== null ? (
            Object.values(row[col]).join(", ")
          ) : (
            row[col] ?? ""
          )
        }
      />

      {/* History Modal */}
      <Modal
        isOpen={!!selectedHistory}
        onClose={() => setSelectedHistory(null)}
        title="Asset history"
        size="xl"
        footer={<button type="button" className="btn btn-secondary" onClick={() => setSelectedHistory(null)}>Close</button>}
      >
        {selectedHistory && selectedHistory.length > 0 ? (
          <RecordsTable
            id="supervisor-assets-history"
            records={selectedHistory}
            renderCell={(col, h) => (col === "changedOn" ? formatDate(h[col] as string, true) : typeof h[col] === "object" && h[col] !== null ? JSON.stringify(h[col]) : String(h[col] ?? ""))}
          />
        ) : (
          <p className="text-muted mb-0">No history available</p>
        )}
      </Modal>
    </>
  );
}
