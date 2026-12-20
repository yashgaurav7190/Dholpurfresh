import { useEffect, useState } from "react";
import api from "@/lib/api";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import { ErrorAlert, initials, LoadingCard } from "@/skote/widgets";
import { routeBadge } from "@/skote/personColumns";
import UniqueId from "@/skote/UniqueId";
import { vendorsUnder } from "@/skote/hierarchy";

// route can be a string or number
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
  onboardedBy?: number;
}

// supervisorRoutes can be string[] or number[] or (string|number)[]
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
  supervisorRoutes: (string | number)[];
  onboardedBy?: number;
}

const TreeFormation = () => {
  const [vendors, setVendors] = useState<Vendor[]>([]);
  const [supervisors, setSupervisors] = useState<Supervisor[]>([]);
  const [expandedRoutes, setExpandedRoutes] = useState<(string | number)[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [filter, setFilter] = useState<string>("");

  useEffect(() => {
    const fetchData = async () => {
      try {
        const [supervisorRes, vendorRes] = await Promise.all([api.get(`/api/sub-admin/get-all-supervisors`), api.get(`/api/sub-admin/get-all-vendors`)]);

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

  // --- Filter logic ---
  const filterText = filter.trim().toLowerCase();

  const compareRouteValues = (a: string | number, b: string | number) => {
    // Compare as strings, i.e., 1 == "1"
    return String(a) === String(b);
  };

  const filteredSupervisors = filterText
    ? supervisors.filter((supervisor) => {
        const matchSupervisor =
          (supervisor.name && supervisor.name.toLowerCase().includes(filterText)) ||
          (supervisor.email && supervisor.email.toLowerCase().includes(filterText)) ||
          (supervisor.phoneNo && supervisor.phoneNo.toLowerCase().includes(filterText)) ||
          (supervisor._id &&
            String(supervisor._id ?? "")
              .toLowerCase()
              .includes(filterText)) ||
          supervisor.uniqueId?.toLowerCase().includes(filterText) ||
 (supervisor.supervisorId && supervisor.supervisorId.toLowerCase().includes(filterText)) ||
          (Array.isArray(supervisor.supervisorRoutes) && supervisor.supervisorRoutes.some((r) => String(r).toLowerCase().includes(filterText)));
        if (matchSupervisor) return true;

        const relatedVendors = vendorsUnder(supervisor, vendors);
        for (const vendor of relatedVendors) {
          const matchVendor =
            (vendor.name && vendor.name.toLowerCase().includes(filterText)) ||
            (vendor.email && vendor.email.toLowerCase().includes(filterText)) ||
            (vendor.phoneNo && vendor.phoneNo.toLowerCase().includes(filterText)) ||
            (vendor._id &&
              String(vendor._id ?? "")
                .toLowerCase()
                .includes(filterText)) ||
            vendor.uniqueId?.toLowerCase().includes(filterText) ||
 (vendor.vendorId && vendor.vendorId.toLowerCase().includes(filterText)) ||
            (vendor.route && String(vendor.route).toLowerCase().includes(filterText));
          if (matchVendor) return true;
        }
        return false;
      })
    : supervisors;

  if (loading) return <LoadingCard />;
  if (error) return <ErrorAlert message={error} />;

  const address = (a?: { addressLine?: string; city?: string; state?: string; pincode?: string }) =>
    [a?.addressLine, a?.city, a?.state, a?.pincode].filter(Boolean).join(", ");

  const contact = (email: string, phoneNo: string) => (
    <>
      <a href={`mailto:${email}`} className="d-block" onClick={(e) => e.stopPropagation()}>
        {email}
      </a>
      <span className="text-muted font-size-12">{phoneNo}</span>
    </>
  );

  const toggle = (id: string) => setExpandedRoutes(expandedRoutes.includes(id) ? expandedRoutes.filter((r) => r !== id) : [...expandedRoutes, id]);

  return (
    <>
      <PageBreadcrumb pageTitle="Tree Formation" />
      <div className="card">
        <div className="card-body">
          <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
              <h4 className="card-title mb-1">Team tree</h4>
              <p className="card-title-desc mb-0">Your supervisors and the vendors under each of them. Click a supervisor to expand.</p>
            </div>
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
          </div>

          <div className="table-responsive">
            <table className="table align-middle table-nowrap mb-0 df-tree df-tree-2">
              <thead className="table-light">
                <tr>
                  <th>Name</th>
                  <th>ID</th>
                  <th>Routes</th>
                  <th>Email &amp; Phone</th>
                  <th>Address</th>
                </tr>
              </thead>
              <tbody>
                {filteredSupervisors.length === 0 && (
                  <tr>
                    <td colSpan={5} className="text-center text-muted df-empty-row">
                      No matching records found
                    </td>
                  </tr>
                )}
                {filteredSupervisors.map((supervisor) => {
                  let relatedVendors = vendorsUnder(supervisor, vendors);
                  if (filterText) {
                    const matchSupervisor =
                      (supervisor.name && supervisor.name.toLowerCase().includes(filterText)) ||
                      (supervisor.email && supervisor.email.toLowerCase().includes(filterText)) ||
                      (supervisor.phoneNo && supervisor.phoneNo.toLowerCase().includes(filterText)) ||
                      (supervisor._id &&
                        String(supervisor._id ?? "")
                          .toLowerCase()
                          .includes(filterText)) ||
                      supervisor.uniqueId?.toLowerCase().includes(filterText) ||
 (supervisor.supervisorId && supervisor.supervisorId.toLowerCase().includes(filterText)) ||
                      (Array.isArray(supervisor.supervisorRoutes) && supervisor.supervisorRoutes.some((r) => String(r).toLowerCase().includes(filterText)));
                    if (!matchSupervisor) {
                      relatedVendors = relatedVendors.filter(
                        (vendor) =>
                          (vendor.name && vendor.name.toLowerCase().includes(filterText)) ||
                          (vendor.email && vendor.email.toLowerCase().includes(filterText)) ||
                          (vendor.phoneNo && vendor.phoneNo.toLowerCase().includes(filterText)) ||
                          (vendor._id &&
                            String(vendor._id ?? "")
                              .toLowerCase()
                              .includes(filterText)) ||
                          vendor.uniqueId?.toLowerCase().includes(filterText) ||
 (vendor.vendorId && vendor.vendorId.toLowerCase().includes(filterText)) ||
                          (vendor.route && String(vendor.route).toLowerCase().includes(filterText)),
                      );
                    }
                  }

                  const expanded = expandedRoutes.includes(supervisor._id);
                  const routes = Array.isArray(supervisor.supervisorRoutes) ? supervisor.supervisorRoutes : [];
                  const rows: React.ReactNode[] = [
                    <tr key={`sup-${supervisor._id}`} className="df-tree-row" onClick={() => toggle(supervisor._id)}>
                      <td>
                        <div className="d-flex align-items-center">
                          <i className={`mdi ${expanded ? "mdi-chevron-down" : "mdi-chevron-right"} font-size-18 text-muted me-1 df-tree-toggle`} />
                          <div className="avatar-xs me-2 flex-shrink-0">
                            <span className="avatar-title rounded-circle bg-info-subtle text-info font-size-12">{initials(supervisor.name)}</span>
                          </div>
                          <div>
                            <h5 className="font-size-14 mb-0">{supervisor.name}</h5>
                            <span className="badge bg-info-subtle text-info font-size-11">Supervisor</span>
                          </div>
                        </div>
                      </td>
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
                  ];

                  if (expanded) {
                    routes.forEach((routeNo) => {
                      const vendorsForRoute = relatedVendors.filter((v) => compareRouteValues(v.route, routeNo));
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
                            <td>
                              <div className="d-flex align-items-center">
                                <div className="avatar-xs me-2 flex-shrink-0">
                                  <span className="avatar-title rounded-circle bg-success-subtle text-success font-size-12">{initials(vendor.name)}</span>
                                </div>
                                <div>
                                  <h5 className="font-size-14 mb-0">{vendor.name}</h5>
                                  <span className="badge bg-success-subtle text-success font-size-11">Vendor</span>
                                </div>
                              </div>
                            </td>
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

export default TreeFormation;
