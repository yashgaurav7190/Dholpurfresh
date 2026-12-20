import type { Column } from "./DataTable";
import UniqueId from "./UniqueId";
import { initials } from "./widgets";

/**
 * Column definitions shared by the vendor / supervisor / sub-admin lists.
 * Rows use the API's user shape (name, email, phoneNo, address{...}).
 */
interface Person {
  name?: string;
  email?: string;
  phoneNo?: string;
  disabled?: boolean;
  address?: { addressLine?: string; city?: string; state?: string; pincode?: string };
}

export function nameColumn<T extends Person>(header = "Name", subtitle?: (row: T) => string | number | undefined): Column<T> {
  return {
    key: "name",
    header,
    hideable: false,
    value: (row) => `${row.name ?? ""} ${subtitle?.(row) ?? ""}`,
    render: (row) => (
      <div className="d-flex align-items-center">
        <div className="avatar-xs me-2 flex-shrink-0">
          <span className="avatar-title rounded-circle bg-primary-subtle text-primary font-size-12">{initials(row.name)}</span>
        </div>
        <div className="df-min-w-0">
          <h5 className="font-size-14 mb-0 text-truncate">{row.name}</h5>
          {subtitle && subtitle(row) !== undefined && <span className="text-muted font-size-12">{subtitle(row)}</span>}
        </div>
      </div>
    ),
  };
}

export function uniqueIdColumn<T>(): Column<T> {
  const idOf = (row: T) => (row as { uniqueId?: string }).uniqueId;
  return { key: "uniqueId", header: "Unique ID", value: idOf, render: (row) => <UniqueId id={idOf(row)} /> };
}

export function contactColumn<T extends Person>(): Column<T> {
  return {
    key: "contact",
    header: "Email & Phone No.",
    label: "Email & Phone",
    value: (row) => `${row.email ?? ""} ${row.phoneNo ?? ""}`,
    render: (row) => (
      <>
        <a href={`mailto:${row.email}`} className="d-block text-truncate">
          {row.email}
        </a>
        <a href={`tel:${row.phoneNo}`} className="text-muted font-size-12">
          {row.phoneNo}
        </a>
      </>
    ),
  };
}

export function addressColumns<T extends Person>(): Column<T>[] {
  return [
    { key: "addressLine", header: "Address Line", priority: 5, value: (row) => row.address?.addressLine },
    { key: "city", header: "City", priority: 4, value: (row) => row.address?.city },
    { key: "state", header: "State", priority: 5, value: (row) => row.address?.state },
    { key: "pincode", header: "Pin Code", priority: 6, value: (row) => row.address?.pincode },
  ];
}

export function statusColumn<T extends Person>(on = "Enabled", off = "Disabled"): Column<T> {
  return {
    key: "disabled",
    header: "Status",
    priority: 2,
    value: (row) => (row.disabled ? off : on),
    render: (row) => (
      <span className={`badge rounded-pill font-size-12 ${row.disabled ? "bg-danger-subtle text-danger" : "bg-success-subtle text-success"}`}>
        {row.disabled ? off : on}
      </span>
    ),
  };
}

export function routeBadge(route: string | number | null | undefined) {
  if (route === null || route === undefined || route === "") return <span className="text-muted">-</span>;
  return (
    <span className="badge rounded-pill bg-primary-subtle text-primary font-size-12">
      <i className="bx bx-map-pin me-1" />
      {route}
    </span>
  );
}
