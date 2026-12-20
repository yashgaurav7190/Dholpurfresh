import { useEffect, useMemo, useState, type ReactNode } from "react";

/**
 * Skote data table: the Staterkit "Responsive Table" look (striped rows,
 * horizontal scroll on narrow screens) with the "Data Tables" features (show N entries, search, sortable headers,
 * "Showing x to y of z entries", numbered pagination). Pure React — the
 * theme's jQuery plugins (RWD-Table, DataTables) are not used.
 *
 * Client mode (default): searching, sorting and paging happen on `rows`.
 * Server mode (`server` prop): the page owns paging/search and passes the
 * current page of rows; sorting is disabled because it would only reorder
 * one page.
 *
 * Every column is always shown (the old Focus / Display / Display all
 * controls were removed); `priority`, `hideable` and `label` are still
 * accepted so existing column definitions keep compiling, but are unused.
 */

export interface Column<T> {
  key: string;
  header: ReactNode;
  /** Unused (was the Display menu name). */
  label?: string;
  render?: (row: T, index: number) => ReactNode;
  /** Value used for sorting and searching (defaults to row[key]). */
  value?: (row: T) => string | number | boolean | null | undefined;
  sortable?: boolean;
  searchable?: boolean;
  /** Unused (columns are no longer hidden on narrow screens; the table scrolls). */
  priority?: 1 | 2 | 3 | 4 | 5 | 6;
  /** Unused (the Display menu was removed). */
  hideable?: boolean;
  align?: "start" | "center" | "end";
  className?: string;
  headerClassName?: string;
}

/** Action buttons stay in view while a wide table scrolls sideways. */
const pinned = (key: string) => (key === "actions" || key === "__actions" ? "df-col-pinned" : "");

export interface ServerPaging {
  page: number;
  pageSize: number;
  total: number;
  onPageChange: (page: number) => void;
  onPageSizeChange?: (size: number) => void;
  search?: string;
  onSearchChange?: (search: string) => void;
}

interface DataTableProps<T> {
  /** Stable id; column choices are remembered per table. */
  /** Identifies the table (data-table-id attribute). */
  id: string;
  columns: Column<T>[];
  rows: T[];
  rowKey: (row: T, index: number) => string | number;
  loading?: boolean;
  emptyMessage?: ReactNode;
  /** Extra controls shown on the left of the toolbar (filters, buttons). */
  toolbar?: ReactNode;
  searchPlaceholder?: string;
  searchable?: boolean;
  pageSizes?: number[];
  defaultPageSize?: number;
  server?: ServerPaging;
  rowClassName?: (row: T) => string | undefined;
  onRowClick?: (row: T) => void;
  footer?: ReactNode;
  striped?: boolean;
  /** Tighter spacing for small embedded tables (pop-ups). */
  compact?: boolean;
}

function normalize(value: unknown): string {
  if (value === null || value === undefined) return "";
  return String(value).toLowerCase();
}

function compare(a: unknown, b: unknown): number {
  const an = typeof a === "number" ? a : Number(a);
  const bn = typeof b === "number" ? b : Number(b);
  if (a !== "" && b !== "" && a !== null && b !== null && !Number.isNaN(an) && !Number.isNaN(bn)) return an - bn;
  return normalize(a).localeCompare(normalize(b), undefined, { numeric: true, sensitivity: "base" });
}

/** Page numbers with ellipses, e.g. 1 … 4 5 6 … 20 */
function pageList(current: number, last: number): (number | "…")[] {
  if (last <= 7) return Array.from({ length: last }, (_, i) => i + 1);
  const pages: (number | "…")[] = [1];
  const start = Math.max(2, current - 1);
  const end = Math.min(last - 1, current + 1);
  if (start > 2) pages.push("…");
  for (let p = start; p <= end; p++) pages.push(p);
  if (end < last - 1) pages.push("…");
  pages.push(last);
  return pages;
}

export default function DataTable<T>({
  id,
  columns,
  rows,
  rowKey,
  loading = false,
  emptyMessage = "No matching records found",
  toolbar,
  searchPlaceholder = "",
  searchable = true,
  pageSizes = [10, 25, 50, 100],
  defaultPageSize = 10,
  server,
  rowClassName,
  onRowClick,
  footer,
  striped = true,
  compact = false,
}: DataTableProps<T>) {
  const valueOf = (col: Column<T>, row: T) =>
    col.value ? col.value(row) : ((row as Record<string, unknown>)[col.key] as string | number | null | undefined);

  const visibleColumns = columns;

  // ---- client-side search / sort / paging
  const [localSearch, setLocalSearch] = useState("");
  const [sort, setSort] = useState<{ key: string; dir: "asc" | "desc" } | null>(null);
  const [localPage, setLocalPage] = useState(1);
  const [localPageSize, setLocalPageSize] = useState(defaultPageSize);

  const filtered = useMemo(() => {
    if (server) return rows;
    const q = localSearch.trim().toLowerCase();
    let out = rows;
    if (q) {
      out = rows.filter((row) =>
        columns.some((c) => c.searchable !== false && normalize(valueOf(c, row)).includes(q)),
      );
    }
    if (sort) {
      const col = columns.find((c) => c.key === sort.key);
      if (col) {
        out = [...out].sort((a, b) => compare(valueOf(col, a), valueOf(col, b)) * (sort.dir === "asc" ? 1 : -1));
      }
    }
    return out;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [rows, columns, localSearch, sort, server]);

  const pageSize = server ? server.pageSize : localPageSize;
  const total = server ? server.total : filtered.length;
  const lastPage = Math.max(1, Math.ceil(total / Math.max(pageSize, 1)));
  const page = Math.min(server ? server.page : localPage, lastPage);
  const pageRows = server ? rows : filtered.slice((page - 1) * pageSize, page * pageSize);

  useEffect(() => {
    if (!server) setLocalPage(1);
  }, [localSearch, localPageSize, rows.length, server]);

  const goTo = (p: number) => {
    const target = Math.min(Math.max(1, p), lastPage);
    if (server) server.onPageChange(target);
    else setLocalPage(target);
  };

  const onSort = (col: Column<T>) => {
    if (server || col.sortable === false) return;
    setSort((s) => (s?.key !== col.key ? { key: col.key, dir: "asc" } : s.dir === "asc" ? { key: col.key, dir: "desc" } : null));
  };

  const searchValue = server ? server.search ?? "" : localSearch;
  const showSearch = searchable && (!server || server.onSearchChange);
  const onSearch = (value: string) => {
    if (server) server.onSearchChange?.(value);
    else setLocalSearch(value);
  };
  const showLength = !server || server.onPageSizeChange;

  const from = total === 0 ? 0 : (page - 1) * pageSize + 1;
  const to = Math.min(page * pageSize, total);

  return (
    <div className={`df-datatable ${compact ? "df-dt-compact" : ""}`} data-table-id={id}>
      {(showLength || showSearch || toolbar) && (
        <div className="df-dt-controls">
          <div className="df-dt-controls-start">
            {showLength && (
              <label className="df-dt-length mb-0">
                Show
                <select
                  className="form-select form-select-sm"
                  value={pageSize}
                  onChange={(e) => {
                    const size = Number(e.target.value);
                    if (server) server.onPageSizeChange?.(size);
                    else setLocalPageSize(size);
                  }}
                  aria-label="Entries per page"
                >
                  {pageSizes.map((n) => (
                    <option key={n} value={n}>
                      {n}
                    </option>
                  ))}
                </select>
                entries
              </label>
            )}
            {toolbar}
          </div>
          {showSearch && (
            <div className="search-box df-dt-search">
              <div className="position-relative">
                <input
                  type="search"
                  className="form-control"
                  value={searchValue}
                  placeholder={searchPlaceholder || "Search…"}
                  aria-label="Search"
                  onChange={(e) => onSearch(e.target.value)}
                />
                <i className="bx bx-search-alt search-icon" />
              </div>
            </div>
          )}
        </div>
      )}

      <div className="table-rep-plugin">
        <div className="table-responsive mb-0">
          <table
            className={`table ${striped ? "table-striped" : ""} table-hover align-middle mb-0 df-dt-table`}
          >
            <thead className="table-light">
              <tr>
                {visibleColumns.map((col) => {
                  const sortable = !server && col.sortable !== false;
                  const dir = sort?.key === col.key ? sort.dir : null;
                  return (
                    <th
                      key={col.key}
                      className={`${sortable ? "df-dt-sortable" : ""} ${dir ? `df-dt-${dir}` : ""} text-${col.align ?? "start"} ${col.headerClassName ?? ""} ${pinned(col.key)}`}
                      onClick={() => onSort(col)}
                      aria-sort={dir === "asc" ? "ascending" : dir === "desc" ? "descending" : undefined}
                    >
                      {col.header}
                    </th>
                  );
                })}
              </tr>
            </thead>
            <tbody>
              {loading && (
                <tr>
                  <td colSpan={visibleColumns.length || 1} className="text-center df-dt-state">
                    <span className="spinner-border spinner-border-sm text-primary me-2" />
                    Loading…
                  </td>
                </tr>
              )}
              {!loading && pageRows.length === 0 && (
                <tr>
                  <td colSpan={visibleColumns.length || 1} className="text-center text-muted df-dt-state">
                    {emptyMessage}
                  </td>
                </tr>
              )}
              {!loading &&
                pageRows.map((row, i) => {
                  const key = rowKey(row, i);
                  return (
                    <tr
                      key={key}
                      className={`${onRowClick ? "df-dt-clickable" : ""} ${rowClassName?.(row) ?? ""}`}
                      onClick={() => onRowClick?.(row)}
                    >
                      {visibleColumns.map((col) => (
                        <td key={col.key} className={`text-${col.align ?? "start"} ${col.className ?? ""} ${pinned(col.key)}`}>
                          {col.render ? col.render(row, i) : (valueOf(col, row) as ReactNode) ?? "-"}
                        </td>
                      ))}
                    </tr>
                  );
                })}
            </tbody>
            {footer && <tfoot>{footer}</tfoot>}
          </table>
        </div>
      </div>

      <div className="row align-items-center df-dt-footer">
        <div className="col-sm-5">
          <div className="df-dt-info" role="status" aria-live="polite">
            Showing {from} to {to} of {total} entries
            {!server && localSearch.trim() && rows.length !== total ? ` (filtered from ${rows.length} total entries)` : ""}
          </div>
        </div>
        <div className="col-sm-7">
          {lastPage > 1 && (
            <ul className="pagination justify-content-sm-end mb-0">
              <li className={`page-item ${page <= 1 ? "disabled" : ""}`}>
                <button type="button" className="page-link" onClick={() => goTo(page - 1)}>
                  Previous
                </button>
              </li>
              {pageList(page, lastPage).map((p, i) =>
                p === "…" ? (
                  <li key={`gap-${i}`} className="page-item disabled">
                    <span className="page-link">…</span>
                  </li>
                ) : (
                  <li key={p} className={`page-item ${p === page ? "active" : ""}`}>
                    <button type="button" className="page-link" onClick={() => goTo(p)}>
                      {p}
                    </button>
                  </li>
                ),
              )}
              <li className={`page-item ${page >= lastPage ? "disabled" : ""}`}>
                <button type="button" className="page-link" onClick={() => goTo(page + 1)}>
                  Next
                </button>
              </li>
            </ul>
          )}
        </div>
      </div>
    </div>
  );
}
