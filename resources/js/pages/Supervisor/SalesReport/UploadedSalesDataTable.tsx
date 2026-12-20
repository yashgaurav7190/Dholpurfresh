import { useEffect, useState } from "react";
import api from "@/lib/api";
import ReportTable from "@/skote/ReportTable";

interface MilkReport {
  [key: string]: any; // Dynamic keys from uploaded Excel
}

export default function SupervisorUploadedSalesDataTable() {
  const [reports, setReports] = useState<MilkReport[]>([]);
  const [columns, setColumns] = useState<string[]>([]);
  const [loading, setLoading] = useState(false);
  const [page, setPage] = useState(1);
  const [limit, setLimit] = useState(10);
  const [total, setTotal] = useState(0);
  const [filter, setFilter] = useState<string>(""); // Added filter state

  // history is shown on the Sub Admin screens; this view is read-only.
  const hiddenColumns = ["_id", "__v", "createdAt", "updatedAt", "uploadedBy", "history"];

  const fetchReports = async (pageNumber: number) => {
    try {
      setLoading(true);
      const res = await api.get(
        `/api/supervisor/get-uploaded-sales-report`,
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

  // Filtering logic: filter by the whole row (all column values as a string, case-insensitive)
  const filterText = filter.trim().toLowerCase();
  const filteredReports = filterText
    ? reports.filter((row) => {
        const rowStr = columns
          .map((col) => {
            if (col === "uploadedOn")
              return formatDate(row[col], true);
            if (col === "docDate")
              return formatDate(row[col]);
            return row[col] !== undefined && row[col] !== null ? String(row[col]) : "";
          })
          .join(" ")
          .toLowerCase();
        return rowStr.includes(filterText);
      })
    : reports;

  return (
    <ReportTable<any>
      id="supervisor-sales-report"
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
      emptyMessage="No sales reports for your vendors yet."
      renderCell={(col, row) =>
        col === "uploadedOn" || col === "docDate"
          ? formatDate(row[col], col === "uploadedOn")
          : typeof row[col] === "boolean"
            ? row[col]
              ? "Yes"
              : "No"
            : (row[col] ?? "")
      }
    />
  );
}
