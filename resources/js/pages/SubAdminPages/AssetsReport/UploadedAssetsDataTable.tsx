import { useEffect, useState } from "react";
import api from "@/lib/api";
import { recordStatusColumn, useRecordActions } from "@/skote/recordActions";
import ReportTable from "@/skote/ReportTable";
import RecordsTable from "@/skote/RecordsTable";
import Modal from "../../../components/ui/modal";

interface MilkReport {
  [key: string]: any;
}

// Safe Object.values - returns [] for null or undefined, otherwise Object.values(val)
function safeObjectValues(val: any): any[] {
  if (val == null || typeof val !== "object" || Array.isArray(val)) return [];
  return Object.values(val);
}

export default function UploadedAssetsDataTable() {
  const [reports, setReports] = useState<MilkReport[]>([]);
  const [columns, setColumns] = useState<string[]>([]);
  const [loading, setLoading] = useState(false);
  const [page, setPage] = useState(1);
  const [limit, setLimit] = useState(10);
  const [total, setTotal] = useState(0);
  const [filter, setFilter] = useState<string>(""); // Filter for whole row

  const [selectedHistory, setSelectedHistory] = useState<any[] | null>(null); // modal state

  const records = useRecordActions<MilkReport>({
    type: "assets-reports",
    label: (r) => `assets of VLC ${r.vlcCode}${r.rtNo ? `, RT ${r.rtNo}` : ""}`,
    disableHint: "Supervisors and vendors no longer see it. The assets still count as handed out; delete the record to put them back in stock.",
    onToggleDeleted: () => setPage(1),
  });

  const hiddenColumns = ["_id", "__v", "createdAt", "updatedAt", "uploadedBy"];

  const fetchReports = async (pageNumber: number) => {
    try {
      setLoading(true);
      const res = await api.get(
        `/api/sub-admin/get-uploaded-assets-report`,
        {
          params: { page: pageNumber, limit, ...records.params },
          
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
  }, [page, limit, records.version, records.showDeleted]);

  // FILTER REPORTS BASED ON WHOLE ROW MATCH
  const filteredReports = filter
    ? reports.filter((row) =>
        columns.some((col) => {
          const val = row[col];
          if (val == null) return false;
          if (col === "uploadedOn" || col === "docDate") {
            // Also filter formatted dates
            const formatted = formatDate(val, col === "uploadedOn");
            return formatted
              .toLowerCase()
              .includes(filter.trim().toLowerCase());
          }
          if (Array.isArray(val)) {
            return val
              .join(", ")
              .toLowerCase()
              .includes(filter.trim().toLowerCase());
          }
          if (typeof val === "object" && val !== null && !Array.isArray(val)) {
            return safeObjectValues(val)
              .join(", ")
              .toLowerCase()
              .includes(filter.trim().toLowerCase());
          }
          return String(val).toLowerCase().includes(filter.trim().toLowerCase());
        })
      )
    : reports;

  return (
    <>
      <ReportTable<MilkReport>
        id="sub-admin-assets-report"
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
        toolbar={records.toggle}
        extraColumns={[
          recordStatusColumn<MilkReport>(),
          { key: "__actions", header: "Action", sortable: false, searchable: false, render: (row) => records.buttons(row) },
        ]}
        renderCell={(col, row) =>
          col === "uploadedOn" ? (
            formatDate(row[col], true)
          ) : col === "docDate" ? (
            formatDate(row[col])
          ) : Array.isArray(row[col]) && col === "history" ? (
            <button type="button" className="btn btn-sm btn-soft-primary text-nowrap" onClick={() => setSelectedHistory(row[col])}>
              <i className="bx bx-history me-1" />
              History ({row[col] ? row[col].length : 0})
            </button>
          ) : typeof row[col] === "object" && row[col] !== null && !Array.isArray(row[col]) ? (
            safeObjectValues(row[col]).join(", ")
          ) : (
            row[col] ?? ""
          )
        }
      />

      {records.element}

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
            id="sub-admin-assets-history"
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
