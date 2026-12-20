import { useEffect, useState } from "react";
import api, { apiErrorMessage } from "@/lib/api";
import DataTable from "./DataTable";

interface HistoryEvent {
  _id: number;
  createdAt: string;
  message: string | null;
  actorRole: string | null;
  actionType: string;
  targetType: string | null;
}

const ACTIONS = ["CREATE", "UPDATE", "DELETE", "RESTORE", "ENABLE", "DISABLE", "LOGIN", "LOGOUT", "ACCESS"];
const TARGETS = ["SubAdmin", "Supervisor", "Vendor", "Route", "Maintenance", "User", "FixedInventory", "IssuedAssets", "Role"];

const ACTION_TONE: Record<string, string> = {
  CREATE: "success",
  UPDATE: "info",
  DELETE: "danger",
  DISABLE: "danger",
  ENABLE: "success",
  RESTORE: "success",
  LOGIN: "primary",
  LOGOUT: "secondary",
  ACCESS: "secondary",
};

/**
 * Server-paginated audit history (GET /api/{admin|sub-admin}/history) in a
 * Skote DataTable, with action and target filters.
 */
export default function HistoryTable({ endpoint, tableId }: { endpoint: string; tableId: string }) {
  const [events, setEvents] = useState<HistoryEvent[]>([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [limit, setLimit] = useState(25);
  const [total, setTotal] = useState(0);
  const [search, setSearch] = useState("");
  const [debounced, setDebounced] = useState("");
  const [actionType, setActionType] = useState("");
  const [targetType, setTargetType] = useState("");

  useEffect(() => {
    const t = setTimeout(() => setDebounced(search.trim()), 350);
    return () => clearTimeout(t);
  }, [search]);

  useEffect(() => {
    setPage(1);
  }, [debounced, actionType, targetType, limit]);

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    setError(null);
    api
      .get(endpoint, { params: { page, limit, search: debounced || undefined, actionType: actionType || undefined, targetType: targetType || undefined } })
      .then((res) => {
        if (cancelled) return;
        setEvents(res.data.events ?? []);
        setTotal(res.data.total ?? 0);
      })
      .catch((err) => !cancelled && setError(apiErrorMessage(err, "Failed to fetch history")))
      .finally(() => !cancelled && setLoading(false));
    return () => {
      cancelled = true;
    };
  }, [endpoint, page, limit, debounced, actionType, targetType]);

  return (
    <>
      {error && <div className="alert alert-danger">{error}</div>}
      <DataTable<HistoryEvent>
        id={tableId}
        rows={events}
        rowKey={(e) => e._id}
        loading={loading}
        emptyMessage="No history records found."
        searchPlaceholder="Message, action, target"
        server={{
          page,
          pageSize: limit,
          total,
          onPageChange: setPage,
          onPageSizeChange: setLimit,
          search,
          onSearchChange: setSearch,
        }}
        toolbar={
          <>
            <select className="form-select form-select-sm w-auto" value={actionType} onChange={(e) => setActionType(e.target.value)} aria-label="Action">
              <option value="">All actions</option>
              {ACTIONS.map((a) => (
                <option key={a} value={a}>
                  {a}
                </option>
              ))}
            </select>
            <select className="form-select form-select-sm w-auto" value={targetType} onChange={(e) => setTargetType(e.target.value)} aria-label="Target">
              <option value="">All targets</option>
              {TARGETS.map((t) => (
                <option key={t} value={t}>
                  {t}
                </option>
              ))}
            </select>
          </>
        }
        columns={[
          {
            key: "createdAt",
            header: "Time",
            render: (e) => <span className="text-nowrap text-muted">{new Date(e.createdAt).toLocaleString()}</span>,
          },
          { key: "message", header: "Message", hideable: false, className: "df-dt-wrap", render: (e) => e.message ?? "-" },
          { key: "actorRole", header: "Actor Role", priority: 3, render: (e) => e.actorRole ?? "-" },
          {
            key: "actionType",
            header: "Action",
            priority: 2,
            render: (e) => (
              <span className={`badge rounded-pill bg-${ACTION_TONE[e.actionType] ?? "secondary"}-subtle text-${ACTION_TONE[e.actionType] ?? "secondary"} font-size-11`}>
                {e.actionType}
              </span>
            ),
          },
          { key: "targetType", header: "Target", priority: 4, render: (e) => e.targetType ?? "-" },
        ]}
      />
    </>
  );
}
