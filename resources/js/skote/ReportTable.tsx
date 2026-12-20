import type { ReactNode } from "react";
import { currentArea } from "@/lib/api";
import DataTable, { type Column } from "./DataTable";

interface ReportTableProps<T> {
  id: string;
  /** Column keys discovered from the API records. */
  columns: string[];
  rows: T[];
  renderCell: (col: string, row: T) => ReactNode;
  headerLabel?: (col: string) => string;
  /** Extra non-data columns (e.g. actions) appended after the data columns. */
  extraColumns?: Column<T>[];
  /** Extra columns placed before the data columns. */
  leadingColumns?: Column<T>[];
  loading?: boolean;
  page: number;
  pageSize: number;
  total: number;
  onPageChange: (page: number) => void;
  onPageSizeChange?: (size: number) => void;
  /** Filters the rows of the current page (the report APIs page on the server). */
  search?: string;
  onSearchChange?: (search: string) => void;
  toolbar?: ReactNode;
  emptyMessage?: ReactNode;
  rowKey?: (row: T, index: number) => string | number;
}

function humanize(col: string): string {
  return col
    .trim()
    .replace(/([a-z0-9])([A-Z])/g, "$1 $2")
    .replace(/[_-]+/g, " ")
    .replace(/^./, (c) => c.toUpperCase());
}

/**
 * Server-paginated report table for screens whose columns come from the
 * API records (milk, sales, assets, issued assets).
 */
export default function ReportTable<T>({
  id,
  columns,
  rows,
  renderCell,
  headerLabel = humanize,
  extraColumns = [],
  leadingColumns = [],
  loading,
  page,
  pageSize,
  total,
  onPageChange,
  onPageSizeChange,
  search,
  onSearchChange,
  toolbar,
  emptyMessage = "No data available",
  rowKey,
}: ReportTableProps<T>) {
  // Record state has its own column; the owning Sub Admin only matters to Admins.
  const skipped = currentArea() === "admin" ? ["disabled", "deleted"] : ["disabled", "deleted", "subAdmin"];
  const dataColumns: Column<T>[] = columns.filter((c) => !skipped.includes(c)).map((col, i) => ({
    key: col,
    header: headerLabel(col),
    // Keep the first columns on small screens; later ones collapse first.
    priority: (i < 3 ? 1 : Math.min(6, i - 1)) as Column<T>["priority"],
    sortable: false,
    render: (row) => renderCell(col, row),
  }));

  return (
    <DataTable<T>
      id={id}
      columns={[...leadingColumns, ...dataColumns, ...extraColumns]}
      rows={rows}
      rowKey={rowKey ?? ((row, i) => ((row as { _id?: string | number })._id ?? i))}
      loading={loading}
      emptyMessage={emptyMessage}
      toolbar={toolbar}
      searchPlaceholder="Filter this page…"
      server={{ page, pageSize, total, onPageChange, onPageSizeChange, search, onSearchChange }}
    />
  );
}
