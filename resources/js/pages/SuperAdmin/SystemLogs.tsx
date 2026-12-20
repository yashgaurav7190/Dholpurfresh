import { useCallback, useEffect, useState } from "react";
import api, { apiErrorMessage } from "@/lib/api";
import DataTable from "@/skote/DataTable";
import { ErrorAlert, LoadingCard } from "@/skote/widgets";
import PageBreadcrumb from "../../components/common/PageBreadCrumb";
import PageMeta from "../../components/common/PageMeta";
import { Modal } from "../../components/ui/modal";

interface LogFile {
  module: string;
  bytes: number;
}

interface LogIndex {
  dates: string[];
  date: string | null;
  files: LogFile[];
  keepDays: number;
}

interface LogEntry {
  id: string;
  time: string;
  level: string;
  module: string;
  message: string;
  context: Record<string, unknown> | null;
  details: string | null;
}

const LEVELS = ["INFO", "WARNING", "ERROR", "DEBUG"];
const TONE: Record<string, string> = { INFO: "info", WARNING: "warning", DEBUG: "secondary", NOTICE: "secondary" };

const title = (module: string) => module.replace(/-/g, " ").replace(/^./, (c) => c.toUpperCase());
const size = (bytes: number) => (bytes < 1024 ? `${bytes} B` : bytes < 1048576 ? `${Math.round(bytes / 1024)} KB` : `${(bytes / 1048576).toFixed(1)} MB`);
const day = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString("en-GB", { weekday: "short", day: "2-digit", month: "short", year: "numeric" });
const text = (value: unknown) => (typeof value === "string" ? value : JSON.stringify(value, null, 2));

function LevelBadge({ level }: { level: string }) {
  const tone = TONE[level] ?? "danger";
  return <span className={`badge rounded-pill bg-${tone}-subtle text-${tone} font-size-11`}>{level}</span>;
}

/** Super Admin: the dated system logs, one file per feature. */
export default function SystemLogs() {
  const [index, setIndex] = useState<LogIndex | null>(null);
  const [date, setDate] = useState("");
  const [module, setModule] = useState("");
  const [level, setLevel] = useState("");
  const [search, setSearch] = useState("");
  const [debounced, setDebounced] = useState("");
  const [page, setPage] = useState(1);
  const [limit, setLimit] = useState(25);
  const [entries, setEntries] = useState<LogEntry[]>([]);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [version, setVersion] = useState(0);
  const [open, setOpen] = useState<LogEntry | null>(null);

  useEffect(() => {
    const timer = setTimeout(() => {
      setDebounced(search.trim());
      setPage(1);
    }, 350);
    return () => clearTimeout(timer);
  }, [search]);

  useEffect(() => {
    let cancelled = false;
    api
      .get<LogIndex>("/api/super-admin/logs", { params: { date: date || undefined } })
      .then((res) => {
        if (cancelled) return;
        setIndex(res.data);
        setError("");
      })
      .catch((err) => !cancelled && setError(apiErrorMessage(err, "Could not load the logs.")));
    return () => {
      cancelled = true;
    };
  }, [date, version]);

  const shownDate = date || index?.dates[0] || "";

  useEffect(() => {
    if (!shownDate) return;
    let cancelled = false;
    setLoading(true);
    api
      .get("/api/super-admin/logs/entries", {
        params: { date: shownDate, module: module || undefined, level: level || undefined, search: debounced || undefined, page, limit },
      })
      .then((res) => {
        if (cancelled) return;
        setEntries(res.data.entries);
        setTotal(res.data.total);
        setError("");
      })
      .catch((err) => !cancelled && setError(apiErrorMessage(err, "Could not load the log entries.")))
      .finally(() => !cancelled && setLoading(false));
    return () => {
      cancelled = true;
    };
  }, [shownDate, module, level, debounced, page, limit, version]);

  const refresh = useCallback(() => setVersion((v) => v + 1), []);
  const pickModule = (next: string) => {
    setModule(next);
    setPage(1);
  };
  const requestId = open?.context?.request_id as string | undefined;

  return (
    <>
      <PageMeta title="System Logs | DholpurFresh" description="System logs by date and feature" />
      <PageBreadcrumb pageTitle="System Logs" />
      {error && <ErrorAlert message={error} onRetry={refresh} />}
      {!index && !error && <LoadingCard />}
      {index && !index.date && <div className="alert alert-info">No logs yet.</div>}
      {index?.date && (
        <div className="row">
          <div className="col-xl-3">
            <div className="card">
              <div className="card-body">
                <label className="form-label" htmlFor="log-date">
                  Date
                </label>
                <select
                  id="log-date"
                  className="form-select"
                  value={shownDate}
                  onChange={(e) => {
                    setDate(e.target.value);
                    pickModule("");
                  }}
                >
                  {index.dates.map((d) => (
                    <option key={d} value={d}>
                      {day(d)}
                    </option>
                  ))}
                </select>
                <p className="text-muted font-size-12 mt-2">Logs older than {index.keepDays} days are deleted automatically.</p>
                <div className="list-group list-group-flush df-log-files">
                  <button type="button" className={`list-group-item list-group-item-action ${module === "" ? "active" : ""}`} onClick={() => pickModule("")}>
                    All files
                  </button>
                  {index.files.map((f) => (
                    <button
                      key={f.module}
                      type="button"
                      className={`list-group-item list-group-item-action d-flex justify-content-between ${module === f.module ? "active" : ""}`}
                      onClick={() => pickModule(f.module)}
                    >
                      <span className={f.module === "errors" && module !== "errors" ? "text-danger fw-semibold" : ""}>{title(f.module)}</span>
                      <span className="font-size-12 opacity-75">{size(f.bytes)}</span>
                    </button>
                  ))}
                </div>
              </div>
            </div>
          </div>
          <div className="col-xl-9">
            <div className="card">
              <div className="card-body">
                <h4 className="card-title mb-3">
                  {module ? title(module) : "All files"} · {day(shownDate)}
                </h4>
                <DataTable<LogEntry>
                  id="system-logs"
                  rows={entries}
                  rowKey={(e) => `${e.module}-${e.id}`}
                  loading={loading}
                  emptyMessage="No entries found."
                  searchPlaceholder="Name, email, request ID…"
                  server={{
                    page,
                    pageSize: limit,
                    total,
                    onPageChange: setPage,
                    onPageSizeChange: (next) => {
                      setLimit(next);
                      setPage(1);
                    },
                    search,
                    onSearchChange: setSearch,
                  }}
                  toolbar={
                    <>
                      <select
                        className="form-select form-select-sm w-auto"
                        value={level}
                        aria-label="Level"
                        onChange={(e) => {
                          setLevel(e.target.value);
                          setPage(1);
                        }}
                      >
                        <option value="">All levels</option>
                        {LEVELS.map((l) => (
                          <option key={l} value={l}>
                            {l}
                          </option>
                        ))}
                      </select>
                      <button type="button" className="btn btn-sm btn-light" onClick={refresh}>
                        <i className="bx bx-refresh me-1" />
                        Refresh
                      </button>
                    </>
                  }
                  columns={[
                    { key: "time", header: "Time", render: (e) => <span className="text-nowrap text-muted">{e.time.slice(11)}</span> },
                    { key: "level", header: "Level", render: (e) => <LevelBadge level={e.level} /> },
                    ...(module ? [] : [{ key: "module", header: "File", render: (e: LogEntry) => <span className="text-nowrap">{title(e.module)}</span> }]),
                    {
                      key: "message",
                      header: "Message",
                      className: "df-dt-wrap",
                      render: (e) => (
                        <>
                          <span className="d-block text-break">{e.message.slice(0, 300)}</span>
                          {typeof e.context?.error === "string" && <span className="text-danger font-size-12 text-break">{e.context.error}</span>}
                        </>
                      ),
                    },
                    { key: "user", header: "User", className: "df-dt-wrap", render: (e) => String(e.context?.user ?? e.context?.by ?? "-") },
                    {
                      key: "actions",
                      header: "",
                      align: "end",
                      render: (e) => (
                        <button type="button" className="btn btn-sm btn-soft-primary" onClick={() => setOpen(e)}>
                          Details
                        </button>
                      ),
                    },
                  ]}
                />
              </div>
            </div>
          </div>
        </div>
      )}

      <Modal
        open={!!open}
        onClose={() => setOpen(null)}
        title={open ? `${title(open.module)} · ${open.time}` : ""}
        size="xl"
        footer={
          <>
            {requestId && (
              <button
                type="button"
                className="btn btn-soft-primary"
                onClick={() => {
                  setSearch(requestId);
                  setLevel("");
                  pickModule("");
                  setOpen(null);
                }}
              >
                Show everything from this request
              </button>
            )}
            <button type="button" className="btn btn-light" onClick={() => setOpen(null)}>
              Close
            </button>
          </>
        }
      >
        {open && (
          <>
            <p className="mb-3 text-break df-log-text">
              <LevelBadge level={open.level} /> {open.message}
            </p>
            {open.context && (
              <div className="table-responsive">
                <table className="table table-sm table-bordered mb-0">
                  <tbody>
                    {Object.entries(open.context).map(([key, value]) => (
                      <tr key={key}>
                        <th scope="row" className="text-nowrap">
                          {title(key.replace(/_/g, " "))}
                        </th>
                        <td className="w-100 text-break df-log-text">{text(value)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            {open.details && <pre className="bg-light p-3 rounded font-size-12 mb-0 df-log-text">{open.details}</pre>}
          </>
        )}
      </Modal>
    </>
  );
}
