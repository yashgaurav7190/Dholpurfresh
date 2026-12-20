import { useEffect, useState } from "react";
import { apiFetch } from "@/lib/api";
import PageMeta from "../../../components/common/PageMeta";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import { Switch } from "@/skote/form";
import { ErrorAlert, LoadingCard } from "@/skote/widgets";

// This component implements fetching and toggling maintenance mode
// according to the backend endpoints defined in @file_context_0 (lines 10-24):
// - POST /api/admin/enable-maintenance-mode   (enable maintenance mode)
// - POST /api/admin/disable-maintenance-mode  (disable maintenance mode)
// - GET  /api/admin/get-maintenance-status    (get current maintenance mode status)

export default function Maintenance() {
  const [isMaintenance, setIsMaintenance] = useState<boolean | null>(null);
  const [loading, setLoading] = useState(true);
  const [actionLoading, setActionLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [successMessage, setSuccessMessage] = useState<string | null>(null);

  // Fetches current maintenance status
  const fetchMaintenanceStatus = async () => {
    setLoading(true);
    setError(null);
    setSuccessMessage(null);
    try {
      const token = localStorage.getItem("admin-token");
      if (!token) {
        setError("No admin token found.");
        setIsMaintenance(null);
        setLoading(false);
        return;
      }
      const res = await apiFetch(
        `/api/admin/get-maintenance-status`
      );
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data.message || "Failed to fetch status.");
      }
      setIsMaintenance(data.isMaintenanceMode);
    } catch (err: any) {
      setError(err.message || "Failed to fetch maintenance status.");
      setIsMaintenance(null);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchMaintenanceStatus();
    // eslint-disable-next-line
  }, []);

  // Toggles maintenance mode on or off using backend endpoints
  const handleMaintenanceToggle = async (enable: boolean) => {
    setActionLoading(true);
    setError(null);
    setSuccessMessage(null);

    try {
      const token = localStorage.getItem("admin-token");
      if (!token) {
        setError("No admin token found.");
        setActionLoading(false);
        return;
      }
      // API endpoints strictly matching @file_context_0 (lines 10-24)
      const apiRoute = enable
        ? "/api/admin/enable-maintenance-mode"
        : "/api/admin/disable-maintenance-mode";
      const res = await apiFetch(
        `${apiRoute}`,
        { method: "POST",  }
      );
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data.message || "Failed to update maintenance mode.");
      }
      setSuccessMessage(data.message || "Operation successful.");
      setIsMaintenance(enable);
    } catch (err: any) {
      setError(err.message || "Failed to update maintenance mode.");
    } finally {
      setActionLoading(false);
    }
  };

  return (
    <>
      <PageMeta title="Maintenance Mode" description="Maintenance Mode for Dairy Management Admin Panel" />
      <PageBreadcrumb pageTitle="Maintenance Mode" />

      <div className="row justify-content-center">
        <div className="col-xl-6 col-lg-8">
          <div className="card">
            <div className="card-body">
              <h4 className="card-title">Maintenance mode</h4>
              <p className="card-title-desc">While it is on, Sub Admins are signed out to the maintenance page and their API calls are refused.</p>

              {loading ? (
                <LoadingCard />
              ) : error && isMaintenance === null ? (
                <ErrorAlert message={error} />
              ) : (
                <>
                  <div className="d-flex align-items-center border rounded p-3">
                    <div className="avatar-sm flex-shrink-0 me-3">
                      <span className={`avatar-title rounded-circle font-size-22 ${isMaintenance ? "bg-danger-subtle text-danger" : "bg-success-subtle text-success"}`}>
                        <i className={`bx ${isMaintenance ? "bx-wrench" : "bx-check-shield"}`} />
                      </span>
                    </div>
                    <div className="flex-grow-1">
                      <h5 className="font-size-15 mb-1">
                        {isMaintenance ? "Maintenance mode enabled" : "Normal mode"}
                        <span className={`badge ms-2 ${isMaintenance ? "bg-danger" : "bg-success"}`}>{isMaintenance ? "ON" : "OFF"}</span>
                      </h5>
                      <p className="text-muted mb-0">
                        {isMaintenance
                          ? "The application is currently in maintenance mode. Users cannot access the system."
                          : "The application is running normally. Users can access the system."}
                      </p>
                    </div>
                    <div className="flex-shrink-0 ms-3">
                      <Switch
                        id="maintenance-switch"
                        tone="danger"
                        onLabel="On"
                        offLabel="Off"
                        checked={!!isMaintenance}
                        disabled={actionLoading}
                        onChange={(on) => handleMaintenanceToggle(on)}
                      />
                    </div>
                  </div>

                  {successMessage && <div className="alert alert-success mt-3 mb-0">{successMessage}</div>}
                  {error && <div className="alert alert-danger mt-3 mb-0">{error}</div>}

                  <div className="d-flex justify-content-end mt-3">
                    {isMaintenance ? (
                      <button type="button" className="btn btn-success w-md" onClick={() => handleMaintenanceToggle(false)} disabled={actionLoading}>
                        {actionLoading ? "Disabling…" : "Disable maintenance mode"}
                      </button>
                    ) : (
                      <button type="button" className="btn btn-danger w-md" onClick={() => handleMaintenanceToggle(true)} disabled={actionLoading}>
                        {actionLoading ? "Enabling…" : "Enable maintenance mode"}
                      </button>
                    )}
                  </div>
                </>
              )}
            </div>
          </div>
        </div>
      </div>
    </>
  );
}
