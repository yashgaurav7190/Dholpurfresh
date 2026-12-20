import { useEffect, useState } from "react";
import api from "@/lib/api";
import DataTable from "@/skote/DataTable";
import { contactColumn, nameColumn, routeBadge, statusColumn, uniqueIdColumn } from "@/skote/personColumns";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import { Select2 } from "@/skote/form";
import { ErrorAlert, StatCard } from "@/skote/widgets";

interface Vendor {
  _id: string;
  name: string;
  vendorId: string;
  email: string;
  phoneNo: string;
  route: string | number;
  disabled?: boolean;
  address: {
    addressLine: string;
    city: string;
    state: string;
    pincode: string;
  };
}

interface RouteItem {
  _id: string;
  route: string | number;
}

const VendorsByRoute = () => {
  const [routes, setRoutes] = useState<RouteItem[]>([]);
  const [vendors, setVendors] = useState<Vendor[]>([]);
  const [selectedRoute, setSelectedRoute] = useState<string>("");
  const [statusFilter, setStatusFilter] = useState<"All" | "Active" | "Inactive">("All");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string>("");


  useEffect(() => {
    fetchRoutes();
    fetchVendors();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const fetchRoutes = async () => {
    try {
      setLoading(true);
      const res = await api.get(
        `/api/sub-admin/get-assigned-routes`,
        {
          
        },
      );
      setRoutes(res.data.routes || []);
    } catch (err) {
      console.error("Error fetching assigned routes:", err);
      setError("Unable to load routes.");
    } finally {
      setLoading(false);
    }
  };

  const fetchVendors = async () => {
    try {
      setLoading(true);
      const res = await api.get(`/api/sub-admin/get-all-vendors`, {
        
      });
      setVendors(res.data.vendors || []);
    } catch (err) {
      console.error("Error fetching vendors:", err);
      setError("Unable to load vendor assignments.");
    } finally {
      setLoading(false);
    }
  };

  const filteredVendors = selectedRoute
    ? vendors
        .filter((vendor) => String(vendor.route) === selectedRoute)
        .filter((vendor) => {
          if (statusFilter === "All") return true;
          const isActive = !vendor.disabled;
          return statusFilter === "Active" ? isActive : !isActive;
        })
    : [];

  // counts for the assigned-vendors card (independent of current statusFilter)
  const assignedVendorsForCard = selectedRoute
    ? vendors.filter((vendor) => String(vendor.route) === selectedRoute)
    : vendors;
  const totalAssigned = assignedVendorsForCard.length;
  const activeAssigned = assignedVendorsForCard.filter((v) => !v.disabled).length;
  const inactiveAssigned = totalAssigned - activeAssigned;

  return (
    <div className="df-stack">
      <PageBreadcrumb pageTitle="Vendors by Route" />

      <div className="row">
        <div className="col-md-4">
          <StatCard label="Assigned vendors" value={totalAssigned} icon="bx-store" tone="primary" hint={selectedRoute ? `Route ${selectedRoute}` : "All routes"} />
        </div>
        <div className="col-md-4">
          <StatCard label="Active" value={activeAssigned} icon="bx-check-circle" tone="success" />
        </div>
        <div className="col-md-4">
          <StatCard label="Inactive" value={inactiveAssigned} icon="bx-block" tone="danger" />
        </div>
      </div>

      {error && <ErrorAlert message={error} />}

      <div className="card">
        <div className="card-body">
          <h4 className="card-title">Vendors on route</h4>
          <p className="card-title-desc">
            {selectedRoute ? `Showing ${statusFilter.toLowerCase()} vendors for route ${selectedRoute}.` : "Select a route to view route-specific vendors."}
          </p>
          <DataTable<Vendor>
            id="sub-admin-vendors-by-route"
            toolbar={
              <div className="d-flex flex-wrap gap-2">
                <div className="df-filter-select">
                  <Select2
                    value={selectedRoute}
                    onChange={setSelectedRoute}
                    placeholder="Choose a route"
                    options={routes.map((route) => ({ value: String(route.route), label: `Route ${route.route}` }))}
                  />
                </div>
                <div className="df-filter-select">
                  <Select2
                    value={statusFilter}
                    onChange={(v) => setStatusFilter(v as "All" | "Active" | "Inactive")}
                    searchable={false}
                    options={[
                      { value: "All", label: "All statuses" },
                      { value: "Active", label: "Active" },
                      { value: "Inactive", label: "Inactive" },
                    ]}
                  />
                </div>
              </div>
            }
            rows={selectedRoute ? filteredVendors : []}
            rowKey={(v) => v._id}
            loading={loading}
            emptyMessage={selectedRoute ? "No vendors assigned to this route." : "Please choose a route to view assigned vendors."}
            columns={[
              nameColumn<Vendor>("Vendor Name"),
              uniqueIdColumn<Vendor>(),
              { key: "vendorId", header: "Vendor ID" },
              contactColumn<Vendor>(),
              { key: "route", header: "Route", priority: 3, render: (v) => routeBadge(v.route) },
              statusColumn<Vendor>("Active", "Inactive"),
              {
                key: "address",
                header: "Address",
                priority: 4,
                value: (v) => [v.address?.addressLine, v.address?.city, v.address?.state, v.address?.pincode].filter(Boolean).join(", "),
              },
            ]}
          />
        </div>
      </div>
    </div>
  );
};

export default VendorsByRoute;
