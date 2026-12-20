import { ErrorAlert, initials, LoadingCard } from "@/skote/widgets";
import { useEffect, useState } from "react";
import api from "@/lib/api";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import DataTable from "@/skote/DataTable";
import { contactColumn, nameColumn, routeBadge } from "@/skote/personColumns";
import UniqueId from "@/skote/UniqueId";
import { vendorsUnder } from "@/skote/hierarchy";
import { Modal as SkoteModal } from "../../../components/ui/modal";

interface SubAdmins {
  _id: string;
  uniqueId?: string;
  name: string;
  email: string;
  phoneNo: string;
  nickName: string;
  address: {
    addressLine: string;
    city: string;
    state: string;
    pincode: string;
  };
  zone: string;
}

interface Supervisor {
  _id: string;
  uniqueId?: string;
  name: string;
  supervisorId: string;
  email: string;
  phoneNo: string;
  address: {
    addressLine: string;
    city: string;
    state: string;
    pincode: string;
  };
  // route should be array of number type
  supervisorRoutes: number[];
  onboardedBy: string;
}

interface Vendor {
  _id: string;
  uniqueId?: string;
  name: string;
  vendorId: string;
  email: string;
  phoneNo: string;
  address: {
    addressLine: string;
    city: string;
    state: string;
    pincode: string;
  };
  route: string | number;
  assignedSupervisorId?: number | null;
  onboardedBy?: string;
}

// Modal component for vendors grouped by route (sorted by route number).
const Modal: React.FC<{
  show: boolean;
  onClose: () => void;
  vendors: Vendor[];
}> = ({ show, onClose, vendors }) => {
  // Categorize by route numbers, sorting route numbers in ascending order (with "Unassigned" last if present)
  const vendorsByRoute: { [key: string]: Vendor[] } = {};
  vendors.forEach((vendor) => {
    const route = vendor.route !== undefined && vendor.route !== null ? String(vendor.route) : "Unassigned";
    if (!vendorsByRoute[route]) {
      vendorsByRoute[route] = [];
    }
    vendorsByRoute[route].push(vendor);
  });

  // Sorted route keys: numerics ascending, "Unassigned" last
  const sortedRouteKeys = Object.keys(vendorsByRoute).sort((a, b) => {
    // If either is "Unassigned", always sort to end
    if (a === "Unassigned") return 1;
    if (b === "Unassigned") return -1;
    const na = Number(a),
      nb = Number(b);
    // If both are numbers, sort numerically
    if (!isNaN(na) && !isNaN(nb)) return na - nb;
    // Otherwise, lex sort
    return a.localeCompare(b);
  });

  // Top bar: Show all unassigned routes (numeric, ascending)
  const numericRoutes = sortedRouteKeys.filter((r) => !isNaN(Number(r)) && r !== "Unassigned").map((r) => Number(r));
  // Remove duplicates and sort again (in case of accidental duplicates - should be safe).
  const uniqueSortedRoutes = Array.from(new Set(numericRoutes)).sort((a, b) => a - b);

  return (
    <SkoteModal isOpen={show} onClose={onClose} title="Vendors by route" size="xl">
      {uniqueSortedRoutes.length > 0 && (
        <div className="d-flex flex-wrap align-items-center gap-1 mb-3">
          <span className="text-muted me-1">Routes:</span>
          {uniqueSortedRoutes.map((routeNo) => (
            <span key={routeNo}>{routeBadge(routeNo)}</span>
          ))}
        </div>
      )}
      {sortedRouteKeys.map((route) => (
        <div key={route} className="mb-4">
          <h5 className="font-size-14 mb-2">Route {routeBadge(route)}</h5>
          <DataTable<Vendor>
            id="admin-tree-unassigned-vendors"
            compact
            rows={vendorsByRoute[route]}
            rowKey={(v) => v._id}
            pageSizes={[5, 10, 25]}
            columns={[
              nameColumn<Vendor>(),
              { key: "vendorId", header: "Vendor ID" },
              contactColumn<Vendor>(),
              {
                key: "address",
                header: "Address",
                value: (v) => [v.address?.addressLine, v.address?.city, v.address?.state, v.address?.pincode].filter(Boolean).join(", "),
              },
            ]}
          />
        </div>
      ))}
      {vendors.length === 0 && <p className="text-center text-muted mb-0">All vendors are assigned to a supervisor.</p>}
    </SkoteModal>
  );
};

const AdminTreeFormation = () => {
  const [subadmins, setSubAdmins] = useState<SubAdmins[]>([]);
  const [supervisors, setSupervisors] = useState<Supervisor[]>([]);
  const [vendors, setVendors] = useState<Vendor[]>([]);

  const [expandedSubAdmins, setExpandedSubAdmins] = useState<string[]>([]);
  const [expandedSupervisors, setExpandedSupervisors] = useState<string[]>([]);

  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  // Filter state
  const [filter, setFilter] = useState<string>("");

  // Modal for unassigned vendors
  const [showModal, setShowModal] = useState(false);

  // Fetch SubAdmins
  useEffect(() => {
    const fetchSubAdmins = async () => {
      try {
        const res = await api.get(`/api/admin/get-all-sub-admins`);
        setSubAdmins(res.data.subadmins || []);
      } catch (err: any) {
        console.error("Error fetching subadmins:", err);
        setError(err.response?.data?.message || "Failed to fetch subadmins. Please try again.");
      } finally {
        setLoading(false);
      }
    };

    fetchSubAdmins();
  }, []);

  // Fetch Supervisors & Vendors
  useEffect(() => {
    const fetchData = async () => {
      try {
        const [supervisorRes, vendorRes] = await Promise.all([api.get(`/api/admin/get-all-supervisors`), api.get(`/api/admin/get-all-vendors`)]);
        // Expecting .supervisors in the API now for consistency
        setSupervisors(supervisorRes.data.supervisors || supervisorRes.data.vendors || []);
        setVendors(vendorRes.data.vendors || []);
      } catch (err: any) {
        console.error("Error fetching data:", err);
        setError(err.response?.data?.message || "Failed to fetch data.");
      } finally {
        setLoading(false);
      }
    };

    fetchData();
  }, []);

  const toggleSubAdminExpand = (id: string) => {
    setExpandedSubAdmins((prev) => (prev.includes(id) ? prev.filter((r) => r !== id) : [...prev, id]));
  };

  const toggleSupervisorExpand = (id: string) => {
    setExpandedSupervisors((prev) => (prev.includes(id) ? prev.filter((r) => r !== id) : [...prev, id]));
  };

  // Filtering logic
  // Filter on: name, email, phoneNo, nickName, _id , vendorId, supervisorId, route (anywhere in subadmin, supervisor or vendor)
  const filterText = filter.trim().toLowerCase();

  const vendorsByRoute: Vendor[] = vendors;

  const filteredSubAdmins = filterText
    ? subadmins.filter((subadmin) => {
        // Check subadmin fields
        const matchSubadmin =
          (subadmin.name && subadmin.name.toLowerCase().includes(filterText)) ||
          (subadmin.email && subadmin.email.toLowerCase().includes(filterText)) ||
          (subadmin.phoneNo && subadmin.phoneNo.toLowerCase().includes(filterText)) ||
          (subadmin.nickName && subadmin.nickName.toLowerCase().includes(filterText)) ||
          subadmin.uniqueId?.toLowerCase().includes(filterText) ||
          (subadmin._id &&
            String(subadmin._id ?? "")
              .toLowerCase()
              .includes(filterText));
        if (matchSubadmin) return true;

        // Check related supervisors fields
        const supervisorsForSub = supervisors.filter((s) => s.onboardedBy === subadmin._id);
        for (const sup of supervisorsForSub) {
          const matchSupervisor =
            (sup.name && sup.name.toLowerCase().includes(filterText)) ||
            sup.uniqueId?.toLowerCase().includes(filterText) ||
            (sup.supervisorId && sup.supervisorId.toLowerCase().includes(filterText)) ||
            (sup.email && sup.email.toLowerCase().includes(filterText)) ||
            (sup.phoneNo && sup.phoneNo.toLowerCase().includes(filterText)) ||
            (Array.isArray(sup.supervisorRoutes) && sup.supervisorRoutes.some((r) => String(r).toLowerCase().includes(filterText))) ||
            (sup._id &&
              String(sup._id ?? "")
                .toLowerCase()
                .includes(filterText));
          if (matchSupervisor) return true;

          // Check related vendor fields for this supervisor 
          const relatedVendors = vendorsUnder(sup, vendors);
          for (const ven of relatedVendors) {
            const matchVendor =
              (ven.name && ven.name.toLowerCase().includes(filterText)) ||
              (ven.email && ven.email.toLowerCase().includes(filterText)) ||
              (ven.phoneNo && ven.phoneNo.toLowerCase().includes(filterText)) ||
              ven.uniqueId?.toLowerCase().includes(filterText) ||
              (ven.vendorId && ven.vendorId.toLowerCase().includes(filterText)) ||
              (ven.route && String(ven.route).toLowerCase().includes(filterText)) ||
              (ven._id &&
                String(ven._id ?? "")
                  .toLowerCase()
                  .includes(filterText));
            if (matchVendor) return true;
          }
        }
        return false;
      })
    : subadmins;

  if (loading) return <LoadingCard />;
  if (error) return <ErrorAlert message={error} />;

  const address = (a?: { addressLine?: string; city?: string; state?: string; pincode?: string }) =>
    [a?.addressLine, a?.city, a?.state, a?.pincode].filter(Boolean).join(", ");

  const person = (name: string, role: string, tone: "primary" | "info" | "success", toggle?: boolean) => (
    <div className="d-flex align-items-center">
      {toggle !== undefined && <i className={`mdi ${toggle ? "mdi-chevron-down" : "mdi-chevron-right"} font-size-18 text-muted me-1 df-tree-toggle`} />}
      <div className="avatar-xs me-2 flex-shrink-0">
        <span className={`avatar-title rounded-circle bg-${tone}-subtle text-${tone} font-size-12`}>{initials(name)}</span>
      </div>
      <div>
        <h5 className="font-size-14 mb-0">{name}</h5>
        <span className={`badge bg-${tone}-subtle text-${tone} font-size-11`}>{role}</span>
      </div>
    </div>
  );

  const contact = (email: string, phoneNo: string) => (
    <>
      <a href={`mailto:${email}`} className="d-block" onClick={(e) => e.stopPropagation()}>
        {email}
      </a>
      <span className="text-muted font-size-12">{phoneNo}</span>
    </>
  );

  return (
    <>
      <PageBreadcrumb pageTitle="Tree Formation" />
      <div className="card">
        <div className="card-body">
          <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
              <h4 className="card-title mb-1">Organisation tree</h4>
              <p className="card-title-desc mb-0">Sub Admin → Supervisors → Vendors. Click a row to expand it.</p>
            </div>
            <div className="d-flex flex-wrap align-items-center gap-2">
              <div className="df-search">
                <i className="bx bx-search-alt" />
                <input
                  type="search"
                  className="form-control"
                  placeholder="Name, email, phone, ID or route…"
                  value={filter}
                  onChange={(e) => setFilter(e.target.value)}
                />
              </div>
              <button type="button" className="btn btn-soft-primary" onClick={() => setShowModal(true)} disabled={vendorsByRoute.length === 0}>
                <i className="bx bx-map-alt me-1" />
                Vendors by route {vendorsByRoute.length > 0 ? `(${vendorsByRoute.length})` : ""}
              </button>
            </div>
          </div>

          <Modal show={showModal} onClose={() => setShowModal(false)} vendors={vendorsByRoute} />

          <div className="table-responsive">
            <table className="table align-middle table-nowrap mb-0 df-tree">
              <thead className="table-light">
                <tr>
                  <th>Name</th>
                  <th>ID</th>
                  <th>Zone / Routes</th>
                  <th>Email &amp; Phone</th>
                  <th>Address</th>
                </tr>
              </thead>
              <tbody>
                {filteredSubAdmins.length === 0 && (
                  <tr>
                    <td colSpan={5} className="text-center text-muted df-empty-row">
                      No matching records found
                    </td>
                  </tr>
                )}
                {filteredSubAdmins.map((subadmin) => {
                  const relatedSupervisors = supervisors.filter((s) => s.onboardedBy === subadmin._id);
                  const subOpen = expandedSubAdmins.includes(subadmin._id);
                  const rows: React.ReactNode[] = [
                    <tr key={`sa-${subadmin._id}`} className="df-tree-row" onClick={() => toggleSubAdminExpand(subadmin._id)}>
                      <td>{person(subadmin.name, subadmin.nickName ? `Sub Admin · ${subadmin.nickName}` : "Sub Admin", "primary", subOpen)}</td>
                      <td>
                        <UniqueId id={subadmin.uniqueId} />
                      </td>
                      <td>{subadmin.zone}</td>
                      <td>{contact(subadmin.email, subadmin.phoneNo)}</td>
                      <td className="text-wrap">{address(subadmin.address)}</td>
                    </tr>,
                  ];

                  if (subOpen) {
                    if (relatedSupervisors.length === 0) {
                      rows.push(
                        <tr key={`sa-empty-${subadmin._id}`} className="df-tree-l1">
                          <td colSpan={5} className="text-muted">
                            No supervisors yet.
                          </td>
                        </tr>,
                      );
                    }
                    relatedSupervisors.forEach((supervisor) => {
                      const supOpen = expandedSupervisors.includes(supervisor._id);
                      const routes = Array.isArray(supervisor.supervisorRoutes) ? supervisor.supervisorRoutes : [];
                      rows.push(
                        <tr key={`sup-${supervisor._id}`} className="df-tree-row df-tree-l1" onClick={() => toggleSupervisorExpand(supervisor._id)}>
                          <td>{person(supervisor.name, "Supervisor", "info", supOpen)}</td>
                          <td>
                            {supervisor.supervisorId}
                            <div>
                              <UniqueId id={supervisor.uniqueId} />
                            </div>
                          </td>
                          <td>
                            <div className="d-flex flex-wrap gap-1">
                              {routes.map((r) => (
                                <span key={String(r)}>{routeBadge(r)}</span>
                              ))}
                            </div>
                          </td>
                          <td>{contact(supervisor.email, supervisor.phoneNo)}</td>
                          <td className="text-wrap">{address(supervisor.address)}</td>
                        </tr>,
                      );

                      if (supOpen) {
                        routes.forEach((routeNo) => {
                          const vendorsForRoute = vendorsUnder(supervisor, vendors).filter((v) => String(v.route) === String(routeNo));
                          if (vendorsForRoute.length === 0) return;
                          rows.push(
                            <tr key={`route-${supervisor._id}-${routeNo}`} className="df-tree-route">
                              <td colSpan={5}>
                                <i className="bx bx-map-pin me-1" /> Route {routeNo}
                                <span className="text-muted fw-normal ms-2 font-size-12">{vendorsForRoute.length} vendor(s)</span>
                              </td>
                            </tr>,
                          );
                          vendorsForRoute.forEach((vendor) =>
                            rows.push(
                              <tr key={`ven-${supervisor._id}-${vendor._id}`} className="df-tree-l2">
                                <td>{person(vendor.name, "Vendor", "success")}</td>
                                <td>
                                  {vendor.vendorId}
                                  <div>
                                    <UniqueId id={vendor.uniqueId} />
                                  </div>
                                </td>
                                <td>{routeBadge(vendor.route)}</td>
                                <td>{contact(vendor.email, vendor.phoneNo)}</td>
                                <td className="text-wrap">{address(vendor.address)}</td>
                              </tr>,
                            ),
                          );
                        });
                      }
                    });
                  }
                  return rows;
                })}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </>
  );
};

export default AdminTreeFormation;
