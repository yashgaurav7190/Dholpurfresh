import { useEffect, useState } from "react";
import Label from "../../../components/form/Label";
import Input from "../../../components/form/input/InputField";
import Alert from "../../../components/ui/alert/Alert";
import ComponentCard from "../../../components/common/ComponentCard";
import DataTable from "@/skote/DataTable";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import api from "@/lib/api";
import { recordStatusColumn, useRecordActions } from "@/skote/recordActions";

interface RouteType {
  _id: string;
  route: string | number;
  createdAt: string;
  updatedAt: string;
  disabled?: boolean;
  deleted?: boolean;
}

interface AlertState {
  isEnable: boolean;
  variant: "success" | "error" | "warning" | "info";
  title: string;
  message: string;
}

const HandleRoutes = () => {
  const [routes, setRoutes] = useState<RouteType[]>([]);
  const [routeValue, setRouteValue] = useState<string>("");
  const [editRouteId, setEditRouteId] = useState<string | null>(null);
  const [editRouteValue, setEditRouteValue] = useState<string>("");
  const [loading, setLoading] = useState<boolean>(false);

  const [alert, setAlert] = useState<AlertState>({
    isEnable: false,
    variant: "info",
    title: "",
    message: "",
  });

  const records = useRecordActions<RouteType>({
    type: "routes",
    label: (r) => `Route ${r.route}`,
    disableHint: "It can no longer be chosen for supervisors or vendors. Those who already have it keep it.",
  });

  const fetchRoutes = async () => {
    setLoading(true);
    setAlert({ isEnable: false, variant: "info", title: "", message: "" });
    try {
      const res = await api.get(
        `/api/admin/get-all-routes`,
        { params: records.params }
      );
      setRoutes(res.data.routes);
      setLoading(false);
    } catch (error: any) {
      setLoading(false);
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Error",
        message:
          error?.response?.data?.message ||
          "Unable to fetch routes. Please try again.",
      });
    }
  };

  useEffect(() => {
    fetchRoutes();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [records.version, records.showDeleted]);

  const handleAddRoute = async () => {
    setAlert({ isEnable: false, variant: "info", title: "", message: "" });
    if (!routeValue.trim()) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Input Required",
        message: "Please enter a Route value.",
      });
      return;
    }
    setLoading(true);
    try {
      const res = await api.post(
        `/api/admin/add-route`,
        { route: routeValue },
        { headers: { "Content-Type": "application/json" } }
      );
      setAlert({
        isEnable: true,
        variant: "success",
        title: "Route Added",
        message: res.data.message || "Route successfully added.",
      });
      setRouteValue("");
      fetchRoutes();
    } catch (error: any) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Add Route Failed",
        message:
          error?.response?.data?.message ||
          "Unable to add Route. Try again.",
      });
    } finally {
      setLoading(false);
    }
  };

  const handleEditClick = (route: RouteType) => {
    setEditRouteId(route._id);
    setEditRouteValue(`${route.route}`);
    setAlert({ isEnable: false, variant: "info", title: "", message: "" });
  };

  const handleEditRoute = async () => {
    if (!editRouteValue.trim()) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Input Required",
        message: "Please enter a Route value to update.",
      });
      return;
    }
    setLoading(true);
    try {
      const res = await api.put(
        `/api/admin/edit-route/${editRouteId}`,
        { route: editRouteValue },
        { headers: { "Content-Type": "application/json" } }
      );
      setAlert({
        isEnable: true,
        variant: "success",
        title: "Route Updated",
        message: res.data.message || "Route updated successfully.",
      });
      setEditRouteId(null);
      setEditRouteValue("");
      fetchRoutes();
    } catch (error: any) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Update Failed",
        message:
          error?.response?.data?.message ||
          "Unable to update route. Try again.",
      });
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="df-stack">
      <PageBreadcrumb pageTitle="Manage Routes" />
      <ComponentCard title="Add New Route">
        {alert.isEnable && (
          <Alert
            variant={alert.variant}
            title={alert.title}
            message={alert.message}
          />
        )}

        <form
          className="row g-2 align-items-end"
          onSubmit={(e) => {
            e.preventDefault();
            handleAddRoute();
          }}
        >
          <div className="col-sm">
            <Label htmlFor="new-route">Route</Label>
            <div className="input-group">
              <span className="input-group-text">
                <i className="bx bx-map-pin" />
              </span>
              <input
                id="new-route"
                type="text"
                className="form-control"
                placeholder="Enter new route (text or number)"
                name="route"
                value={routeValue}
                onChange={(e) => setRouteValue(e.target.value)}
                disabled={loading}
              />
            </div>
          </div>
          <div className="col-sm-auto">
            <button type="submit" className="btn btn-primary w-md" disabled={loading}>
              <i className="bx bx-plus me-1" />
              Add Route
            </button>
          </div>
        </form>
      </ComponentCard>

      <ComponentCard title="Existing Routes">
        <DataTable<any>
          id="admin-routes"
          rows={routes}
          rowKey={(r) => r._id}
          loading={loading && routes.length === 0}
          emptyMessage={records.showDeleted ? "No deleted routes." : "No routes found."}
          toolbar={records.toggle}
          columns={[
            {
              key: "route",
              header: "Route",
              hideable: false,
              render: (route) =>
                editRouteId === route._id ? (
                  <Input
                    type="text"
                    value={editRouteValue}
                    onChange={(e) => setEditRouteValue(e.target.value)}
                    className="form-control-sm"
                    disabled={loading}
                  />
                ) : (
                  <span className="badge rounded-pill bg-primary-subtle text-primary font-size-13">
                    <i className="bx bx-map-pin me-1" />
                    {route.route}
                  </span>
                ),
            },
            recordStatusColumn<any>(),
            {
              key: "createdAt",
              header: "Created At",
              priority: 2,
              render: (route) => <span className="text-muted">{new Date(route.createdAt).toLocaleString()}</span>,
            },
            {
              key: "actions",
              header: "Actions",
              align: "end",
              sortable: false,
              searchable: false,
              render: (route) =>
                editRouteId === route._id ? (
                  <div className="d-inline-flex gap-1">
                    <button type="button" className="btn btn-sm btn-success" onClick={handleEditRoute} disabled={loading}>
                      Save
                    </button>
                    <button
                      type="button"
                      className="btn btn-sm btn-light"
                      onClick={() => {
                        setEditRouteId(null);
                        setEditRouteValue("");
                      }}
                      disabled={loading}
                    >
                      Cancel
                    </button>
                  </div>
                ) : (
                  <div className="d-inline-flex">{records.buttons(route, { onEdit: () => handleEditClick(route) })}</div>
                ),
            },
          ]}
        />
      </ComponentCard>
      {records.element}
    </div>
  );
};

export default HandleRoutes;
