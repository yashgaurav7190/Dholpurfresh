import type { ReactNode } from "react";
import DataTable, { type Column } from "./DataTable";

interface RecordsTableProps {
  id: string;
  records: Record<string, unknown>[];
  /** Custom cell rendering; defaults to a readable string. */
  renderCell?: (col: string, row: Record<string, unknown>) => ReactNode;
  hidden?: string[];
  emptyMessage?: ReactNode;
  /** true (default) hides Focus/Display — for tables inside pop-ups. */
  compact?: boolean;
}

function display(value: unknown): string {
  if (value === null || value === undefined) return "";
  if (typeof value === "object") return JSON.stringify(value);
  return String(value);
}

/**
 * Client-side DataTable for record lists whose columns come from the data,
 * such as the edit histories shown in pop-ups.
 */
export default function RecordsTable({ id, records, renderCell, hidden = ["_id"], emptyMessage = "No history available", compact = true }: RecordsTableProps) {
  const keys = Array.from(new Set(records.flatMap((r) => (r && typeof r === "object" ? Object.keys(r) : [])))).filter(
    (k) => !hidden.includes(k),
  );

  const columns: Column<Record<string, unknown>>[] = keys.map((col) => ({
    key: col,
    header: col,
    value: (row) => display(row[col]),
    render: renderCell ? (row) => renderCell(col, row) : (row) => display(row[col]),
  }));

  return (
    <DataTable<Record<string, unknown>>
      id={id}
      compact={compact}
      columns={columns}
      rows={records}
      rowKey={(row, i) => (row._id as string | number | undefined) ?? i}
      emptyMessage={emptyMessage}
      pageSizes={compact ? [5, 10, 25] : [10, 25, 50, 100]}
      defaultPageSize={10}
    />
  );
}
