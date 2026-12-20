import { useState, type ReactNode } from "react";
import api, { apiErrorMessage, currentArea } from "@/lib/api";
import type { Column } from "./DataTable";
import Toast from "./Toast";
import { Modal } from "../components/ui/modal";

/**
 * Enable / Disable, Delete (soft) and Restore for the rows of any table.
 * Backend: /api/records/{type}/{id} (RecordStateController).
 *
 *   const records = useRecordActions<Row>({ type: "routes", label: (r) => `Route ${r.route}` });
 *   useEffect(load, [records.version, records.showDeleted]);  // request with records.params
 *   <DataTable toolbar={records.toggle} columns={[…, recordStatusColumn(), { render: (r) => records.buttons(r) }]} />
 *   {records.element}
 */
export type RecordType =
  | "admins"
  | "sub-admins"
  | "supervisors"
  | "vendors"
  | "routes"
  | "zones"
  | "milk-reports"
  | "sales-reports"
  | "assets-reports"
  | "timetable-rows"
  | "issued-assets"
  | "fixed-inventory-items";

interface RecordState {
  disabled?: boolean;
  deleted?: boolean;
}

type Action = "enable" | "disable" | "delete" | "restore";

interface Options<T> {
  type: RecordType;
  /** Name of the record, used in the confirmation and the messages. */
  label: (row: T) => string;
  /** What disabling means for this kind of record (shown in the confirmation). */
  disableHint?: string;
  /** Called when "Show deleted" changes, e.g. to go back to page 1. */
  onToggleDeleted?: () => void;
}

const DONE: Record<Action, string> = { enable: "enabled", disable: "disabled", delete: "deleted", restore: "restored" };

export function useRecordActions<T>({ type, label, disableHint, onToggleDeleted }: Options<T>) {
  const isAdmin = currentArea() === "admin";
  const [version, setVersion] = useState(0);
  const [showDeleted, setShowDeleted] = useState(false);
  const [pending, setPending] = useState<{ row: T; action: Action } | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [toast, setToast] = useState("");

  const ask = (row: T, action: Action) => {
    setError("");
    setPending({ row, action });
  };
  const close = () => !busy && setPending(null);

  const confirm = async () => {
    if (!pending) return;
    const { row, action } = pending;
    const url = `/api/records/${type}/${(row as { _id: string | number })._id}`;
    setBusy(true);
    setError("");
    try {
      if (action === "delete") await api.delete(url);
      else if (action === "restore") await api.patch(`${url}/restore`);
      else await api.patch(`${url}/enable-disable`, { disabled: action === "disable" });
      const done = `${label(row)} ${DONE[action]}.`;
      setToast(done.charAt(0).toUpperCase() + done.slice(1));
      setPending(null);
      setVersion((v) => v + 1);
    } catch (err) {
      setError(apiErrorMessage(err, `Could not ${action} this record.`));
    } finally {
      setBusy(false);
    }
  };

  /** Action buttons of one row; `edit` and `extra` are hidden on deleted rows. */
  const buttons = (row: T, { onEdit, extra }: { onEdit?: () => void; extra?: ReactNode } = {}) => {
    const { disabled, deleted } = row as RecordState;
    if (deleted) {
      return isAdmin ? (
        <button type="button" className="btn btn-sm btn-soft-success text-nowrap" onClick={() => ask(row, "restore")}>
          <i className="bx bx-undo me-1" />
          Restore
        </button>
      ) : null;
    }
    return (
      <div className="d-flex gap-1">
        {extra}
        {onEdit && (
          <button type="button" className="btn btn-sm btn-soft-primary" onClick={onEdit} title="Edit" aria-label="Edit">
            <i className="bx bx-edit-alt" />
          </button>
        )}
        <button type="button" className={`btn btn-sm text-nowrap ${disabled ? "btn-soft-success" : "btn-soft-warning"}`} onClick={() => ask(row, disabled ? "enable" : "disable")}>
          {disabled ? "Enable" : "Disable"}
        </button>
        <button type="button" className="btn btn-sm btn-soft-danger" onClick={() => ask(row, "delete")} title="Delete" aria-label="Delete">
          <i className="bx bx-trash" />
        </button>
      </div>
    );
  };

  /** "Show deleted" switch (Admins only: only they can restore). */
  const toggle = isAdmin ? (
    <div className="form-check mb-0">
      <input
        id={`show-deleted-${type}`}
        type="checkbox"
        className="form-check-input"
        checked={showDeleted}
        onChange={(e) => {
          setShowDeleted(e.target.checked);
          onToggleDeleted?.();
        }}
      />
      <label className="form-check-label text-nowrap" htmlFor={`show-deleted-${type}`}>
        Show deleted
      </label>
    </div>
  ) : null;

  const text: Record<Action, string> = {
    enable: "It becomes active again.",
    disable: disableHint ?? "It stays in the list marked Disabled, and can be enabled again at any time.",
    delete: isAdmin ? 'It is removed from the lists. You can bring it back with "Show deleted".' : "It is removed from the lists. Only an Admin can bring it back.",
    restore: "It goes back to the lists.",
  };
  const verb = pending ? pending.action.charAt(0).toUpperCase() + pending.action.slice(1) : "";
  const tone = pending?.action === "delete" ? "danger" : pending?.action === "disable" ? "warning" : "success";

  const element = (
    <>
      <Toast message={toast} onClose={() => setToast("")} />
      <Modal
        open={!!pending}
        onClose={close}
        title={pending ? `${verb} ${label(pending.row)}?` : ""}
        footer={
          <>
            <button type="button" className="btn btn-light" onClick={close} disabled={busy}>
              Cancel
            </button>
            <button type="button" className={`btn btn-${tone}`} onClick={confirm} disabled={busy}>
              {busy && <span className="spinner-border spinner-border-sm me-1" />}
              {verb}
            </button>
          </>
        }
      >
        {pending && <p className="mb-0">{text[pending.action]}</p>}
        {error && <div className="alert alert-danger mt-3 mb-0">{error}</div>}
      </Modal>
    </>
  );

  return { version, showDeleted, params: showDeleted ? { deleted: 1 } : {}, buttons, toggle, element };
}

export function RecordStatus({ disabled, deleted }: RecordState) {
  const [text, tone] = deleted ? ["Deleted", "secondary"] : disabled ? ["Disabled", "danger"] : ["Enabled", "success"];
  return <span className={`badge rounded-pill bg-${tone}-subtle text-${tone} font-size-12`}>{text}</span>;
}

export function recordStatusColumn<T>(): Column<T> {
  return {
    key: "__status",
    header: "Status",
    value: (row) => {
      const { disabled, deleted } = row as RecordState;
      return deleted ? "Deleted" : disabled ? "Disabled" : "Enabled";
    },
    render: (row) => <RecordStatus {...(row as RecordState)} />,
  };
}
