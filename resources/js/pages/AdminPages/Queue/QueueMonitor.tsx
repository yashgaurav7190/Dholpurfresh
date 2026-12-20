import { useCallback, useEffect, useState } from "react";
import api, { apiErrorMessage } from "@/lib/api";
import DataTable from "@/skote/DataTable";
import Toast from "@/skote/Toast";
import { ErrorAlert, LoadingCard, StatCard } from "@/skote/widgets";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import PageMeta from "../../../components/common/PageMeta";
import { Modal } from "../../../components/ui/modal";

interface Heartbeat {
  running: boolean;
  lastSeen: string | null;
}

interface Job {
  _id: number;
  name: string;
  queue: string;
  status: "Running" | "Waiting" | "Scheduled";
  attempts: number;
  createdAt: string;
  availableAt: string;
  startedAt: string | null;
}

interface FailedJob {
  _id: string;
  name: string;
  queue: string;
  error: string;
  failedAt: string;
}

interface Task {
  _id: string;
  name: string;
  command: string;
  expression: string;
  nextRun: string;
  lastRun: string | null;
  lastOk: boolean | null;
}

interface Recent {
  _id: string;
  time: string;
  ok: boolean;
  message: string;
}

interface Overview {
  counts: { running: number; waiting: number; scheduled: number; failed: number };
  worker: Heartbeat;
  scheduler: Heartbeat;
  jobs: Job[];
  failed: FailedJob[];
  tasks: Task[];
  recent: Recent[];
}

interface Pending {
  title: string;
  text: string;
  button: string;
  danger?: boolean;
  run: () => Promise<{ data: { message: string } }>;
}

const when = (iso: string | null) => (iso ? new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short" }).format(new Date(iso)) : "-");
const STATUS_TONE = { Running: "success", Waiting: "warning", Scheduled: "info" };

function Badge({ tone, children }: { tone: string; children: React.ReactNode }) {
  return <span className={`badge rounded-pill bg-${tone}-subtle text-${tone} font-size-12`}>{children}</span>;
}

function Service({ name, state, help }: { name: string; state: Heartbeat; help: string }) {
  return (
    <div className="col-md-6">
      <div className="card">
        <div className="card-body">
          <div className="d-flex justify-content-between align-items-center mb-2">
            <h5 className="font-size-15 mb-0">{name}</h5>
            <Badge tone={state.running ? "success" : "danger"}>{state.running ? "Running" : "Not running"}</Badge>
          </div>
          <p className="text-muted mb-0 font-size-13">
            {help} {state.lastSeen ? `Last seen ${when(state.lastSeen)}.` : "Not seen yet."}
          </p>
        </div>
      </div>
    </div>
  );
}

/** Admin: background jobs, failed jobs and scheduled tasks. */
export default function QueueMonitor() {
  const [data, setData] = useState<Overview | null>(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);
  const [pending, setPending] = useState<Pending | null>(null);
  const [busy, setBusy] = useState(false);
  const [actionError, setActionError] = useState("");
  const [toast, setToast] = useState("");

  const load = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      setData((await api.get<Overview>("/api/admin/queue")).data);
    } catch (err) {
      setError(apiErrorMessage(err, "Could not load the queue."));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const ask = (next: Pending) => {
    setActionError("");
    setPending(next);
  };

  const confirm = async () => {
    if (!pending) return;
    setBusy(true);
    setActionError("");
    try {
      const res = await pending.run();
      setToast(res.data.message);
      setPending(null);
      await load();
    } catch (err) {
      setActionError(apiErrorMessage(err));
    } finally {
      setBusy(false);
    }
  };

  const notStarted = data ? data.counts.waiting + data.counts.scheduled : 0;

  return (
    <>
      <PageMeta title="Queue & Schedule | DholpurFresh" description="Background jobs and scheduled tasks" />
      <PageBreadcrumb pageTitle="Queue & Schedule" />
      {error && <ErrorAlert message={error} onRetry={load} />}
      {!data && !error && <LoadingCard />}
      {data && (
        <>
          <div className="d-flex justify-content-end mb-3">
            <button type="button" className="btn btn-primary btn-sm" onClick={load} disabled={loading}>
              {loading ? <span className="spinner-border spinner-border-sm me-1" /> : <i className="bx bx-refresh me-1" />}
              Refresh
            </button>
          </div>
          <div className="row">
            {(
              [
                ["Running now", data.counts.running, "bx-play-circle", "success"],
                ["Waiting", data.counts.waiting, "bx-time-five", "warning"],
                ["Scheduled for later", data.counts.scheduled, "bx-calendar", "info"],
                ["Failed", data.counts.failed, "bx-error-circle", "danger"],
              ] as const
            ).map(([label, value, icon, tone]) => (
              <div className="col-sm-6 col-xl-3 mb-4" key={label}>
                <StatCard label={label} value={value} icon={icon} tone={tone} />
              </div>
            ))}
          </div>

          <div className="row">
            <Service name="Queue worker" state={data.worker} help="Runs the waiting jobs (php artisan queue:work)." />
            <Service name="Scheduler" state={data.scheduler} help="Starts the scheduled tasks below (php artisan schedule:work, or cron)." />
          </div>

          <div className="card">
            <div className="card-body">
              <h4 className="card-title mb-3">Scheduled tasks</h4>
              <DataTable<Task>
                id="queue-tasks"
                rows={data.tasks}
                rowKey={(t) => t._id}
                emptyMessage="No scheduled tasks."
                columns={[
                  {
                    key: "name",
                    header: "Task",
                    render: (t) => (
                      <>
                        <span className="d-block fw-medium">{t.name}</span>
                        <span className="text-muted font-size-12">{t.command}</span>
                      </>
                    ),
                  },
                  { key: "expression", header: "Runs (cron)", render: (t) => <code>{t.expression}</code> },
                  { key: "nextRun", header: "Next run", render: (t) => when(t.nextRun) },
                  { key: "lastRun", header: "Last run", value: (t) => t.lastRun ?? "", render: (t) => (t.lastRun ? when(t.lastRun) : <span className="text-muted">Not yet</span>) },
                  {
                    key: "lastOk",
                    header: "Last result",
                    render: (t) => (t.lastOk === null ? "-" : <Badge tone={t.lastOk ? "success" : "danger"}>{t.lastOk ? "Done" : "Failed"}</Badge>),
                  },
                ]}
              />
            </div>
          </div>

          <div className="card">
            <div className="card-body">
              <div className="d-flex justify-content-between align-items-start mb-3">
                <h4 className="card-title mb-0">Jobs in the queue</h4>
                {notStarted > 0 && (
                  <button
                    type="button"
                    className="btn btn-sm btn-soft-danger"
                    onClick={() =>
                      ask({
                        title: "Delete all jobs that have not started?",
                        text: `${notStarted} job(s) will be deleted and never run. Running jobs are not touched.`,
                        button: "Delete all",
                        danger: true,
                        run: () => api.delete("/api/admin/queue/jobs"),
                      })
                    }
                  >
                    <i className="bx bx-trash me-1" />
                    Delete all waiting
                  </button>
                )}
              </div>
              <DataTable<Job>
                id="queue-jobs"
                rows={data.jobs}
                rowKey={(j) => j._id}
                emptyMessage="The queue is empty."
                columns={[
                  { key: "name", header: "Job" },
                  { key: "queue", header: "Queue" },
                  { key: "status", header: "Status", render: (j) => <Badge tone={STATUS_TONE[j.status]}>{j.status}</Badge> },
                  { key: "attempts", header: "Attempts", align: "center" },
                  { key: "createdAt", header: "Added", render: (j) => when(j.createdAt) },
                  { key: "availableAt", header: "Runs from", render: (j) => when(j.startedAt ?? j.availableAt) },
                  {
                    key: "actions",
                    header: "Action",
                    sortable: false,
                    searchable: false,
                    render: (j) =>
                      j.status === "Running" ? (
                        <span className="text-muted">-</span>
                      ) : (
                        <button
                          type="button"
                          className="btn btn-sm btn-soft-danger"
                          title="Delete"
                          aria-label="Delete"
                          onClick={() =>
                            ask({ title: `Delete ${j.name}?`, text: "It will never run.", button: "Delete", danger: true, run: () => api.delete(`/api/admin/queue/jobs/${j._id}`) })
                          }
                        >
                          <i className="bx bx-trash" />
                        </button>
                      ),
                  },
                ]}
              />
            </div>
          </div>

          <div className="card">
            <div className="card-body">
              <div className="d-flex justify-content-between align-items-start mb-3">
                <h4 className="card-title mb-0">Failed jobs</h4>
                {data.failed.length > 0 && (
                  <button
                    type="button"
                    className="btn btn-sm btn-soft-primary"
                    onClick={() =>
                      ask({
                        title: "Retry all failed jobs?",
                        text: `${data.counts.failed} job(s) go back in the queue and run again.`,
                        button: "Retry all",
                        run: () => api.post("/api/admin/queue/failed/retry-all"),
                      })
                    }
                  >
                    <i className="bx bx-redo me-1" />
                    Retry all
                  </button>
                )}
              </div>
              <DataTable<FailedJob>
                id="queue-failed"
                rows={data.failed}
                rowKey={(j) => j._id}
                emptyMessage="No failed jobs."
                columns={[
                  { key: "name", header: "Job" },
                  { key: "queue", header: "Queue" },
                  { key: "error", header: "Reason", className: "df-dt-wrap text-break" },
                  { key: "failedAt", header: "Failed at", render: (j) => when(j.failedAt) },
                  {
                    key: "actions",
                    header: "Action",
                    sortable: false,
                    searchable: false,
                    render: (j) => (
                      <div className="d-flex gap-1">
                        <button
                          type="button"
                          className="btn btn-sm btn-soft-primary"
                          onClick={() =>
                            ask({ title: `Retry ${j.name}?`, text: "It goes back in the queue and runs again.", button: "Retry", run: () => api.post(`/api/admin/queue/failed/${j._id}/retry`) })
                          }
                        >
                          Retry
                        </button>
                        <button
                          type="button"
                          className="btn btn-sm btn-soft-danger"
                          title="Delete"
                          aria-label="Delete"
                          onClick={() =>
                            ask({ title: `Delete ${j.name}?`, text: "It can't be retried after this.", button: "Delete", danger: true, run: () => api.delete(`/api/admin/queue/failed/${j._id}`) })
                          }
                        >
                          <i className="bx bx-trash" />
                        </button>
                      </div>
                    ),
                  },
                ]}
              />
            </div>
          </div>

          <div className="card">
            <div className="card-body">
              <h4 className="card-title mb-3">Recent activity</h4>
              <DataTable<Recent>
                id="queue-recent"
                rows={data.recent}
                rowKey={(r) => r._id}
                emptyMessage="No jobs have run in the last days."
                columns={[
                  { key: "time", header: "Time" },
                  { key: "ok", header: "Result", value: (r) => (r.ok ? "Done" : "Failed"), render: (r) => <Badge tone={r.ok ? "success" : "danger"}>{r.ok ? "Done" : "Failed"}</Badge> },
                  { key: "message", header: "Job", className: "df-dt-wrap text-break" },
                ]}
              />
            </div>
          </div>
        </>
      )}

      <Toast message={toast} onClose={() => setToast("")} />
      <Modal
        open={!!pending}
        onClose={() => !busy && setPending(null)}
        title={pending?.title}
        footer={
          <>
            <button type="button" className="btn btn-light" onClick={() => setPending(null)} disabled={busy}>
              Cancel
            </button>
            <button type="button" className={`btn btn-${pending?.danger ? "danger" : "primary"}`} onClick={confirm} disabled={busy}>
              {busy && <span className="spinner-border spinner-border-sm me-1" />}
              {pending?.button}
            </button>
          </>
        }
      >
        <p className="mb-0">{pending?.text}</p>
        {actionError && <div className="alert alert-danger mt-3 mb-0">{actionError}</div>}
      </Modal>
    </>
  );
}
