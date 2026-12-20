import { useCallback, useEffect, useMemo, useState } from "react";
import api, { apiErrorMessage } from "@/lib/api";
import type { Column } from "@/skote/DataTable";

/** Owning Sub Admin, as returned by the Admin vendor / supervisor lists. */
export interface SubAdminRef {
  _id: number;
  name: string;
  email: string;
  zone: string | null;
}

export interface TeamMember {
  _id: number;
  name: string;
  email: string;
  phoneNo: string;
  disabled: boolean;
  deleted: boolean;
  createdAt?: string;
  address?: { addressLine?: string; city?: string; state?: string; pincode?: string };
  subAdmin?: SubAdminRef | null;
}

/** Loads an Admin list endpoint (records under `key`). */
export function useAdminList<T>(url: string, key: string, deleted = false) {
  const [rows, setRows] = useState<T[] | null>(null);
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    setError("");
    try {
      const response = await api.get(url, { params: deleted ? { deleted: 1 } : {} });
      setRows(Array.isArray(response.data[key]) ? response.data[key] : []);
    } catch (err) {
      setError(apiErrorMessage(err, "Could not load the list."));
    }
  }, [url, key, deleted]);

  useEffect(() => {
    load();
  }, [load]);

  return { rows, error, load };
}

/** Sub Admin filter, shared by both lists. */
export function useSubAdminFilter<T extends TeamMember>(rows: T[] | null) {
  const [subAdminId, setSubAdminId] = useState("");

  const subAdmins = useMemo(() => {
    const map = new Map<number, SubAdminRef>();
    (rows ?? []).forEach((r) => r.subAdmin && map.set(r.subAdmin._id, r.subAdmin));
    return [...map.values()].sort((a, b) => a.name.localeCompare(b.name));
  }, [rows]);

  const filtered = useMemo(
    () =>
      (rows ?? []).filter(
        (r) => !subAdminId || (subAdminId === "none" ? !r.subAdmin : String(r.subAdmin?._id) === subAdminId),
      ),
    [rows, subAdminId],
  );

  const controls = (
    <>
      <select className="form-select form-select-sm w-auto" value={subAdminId} onChange={(e) => setSubAdminId(e.target.value)} aria-label="Filter by Sub Admin">
        <option value="">All Sub Admins</option>
        {subAdmins.map((s) => (
          <option key={s._id} value={String(s._id)}>
            {s.name}
            {s.zone ? ` — ${s.zone}` : ""}
          </option>
        ))}
        <option value="none">No Sub Admin</option>
      </select>
    </>
  );

  return { filtered, controls };
}

export function subAdminColumn<T extends TeamMember>(): Column<T> {
  return {
    key: "subAdmin",
    header: "Sub Admin",
    priority: 1,
    value: (r) => (r.subAdmin ? `${r.subAdmin.name} ${r.subAdmin.zone ?? ""} ${r.subAdmin.email}` : ""),
    render: (r) =>
      r.subAdmin ? (
        <>
          <span className="d-block">{r.subAdmin.name}</span>
          {r.subAdmin.zone && <span className="text-muted font-size-12">{r.subAdmin.zone}</span>}
        </>
      ) : (
        <span className="badge bg-danger-subtle text-danger">Not linked</span>
      ),
  };
}

/** Address in one cell: "line, city" over "state pincode". */
export function compactAddressColumn<T extends TeamMember>(): Column<T> {
  return {
    key: "address",
    header: "Address",
    value: (r) => [r.address?.addressLine, r.address?.city, r.address?.state, r.address?.pincode].filter(Boolean).join(" "),
    render: (r) => {
      const a = r.address ?? {};
      const first = [a.addressLine, a.city].filter(Boolean).join(", ");
      const second = [a.state, a.pincode].filter(Boolean).join(" ");
      if (!first && !second) return <span className="text-muted">-</span>;
      return (
        <>
          <span className="d-block">{first || "-"}</span>
          {second && <span className="text-muted font-size-12">{second}</span>}
        </>
      );
    },
  };
}
