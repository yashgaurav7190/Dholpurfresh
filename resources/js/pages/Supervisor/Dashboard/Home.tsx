import { useCallback, useEffect, useState } from "react";
import { useNavigate } from "react-router";
import api, { apiErrorMessage } from "@/lib/api";
import PageMeta from "../../../components/common/PageMeta";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import { useAccount } from "@/skote/SkoteShell";
import { ErrorAlert, formatNumber, LoadingCard, StatCard, WelcomeCard } from "@/skote/widgets";

interface DashboardData {
  allVendorsCount: number;
  milkWeightSum: number;
  supervisorRoutes: (string | number)[];
}

export default function SupervisorHome() {
  const account = useAccount();
  const navigate = useNavigate();
  const [data, setData] = useState<DashboardData | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setError(null);
    try {
      const res = await api.get("/api/supervisor/get-dashboard-details");
      setData({
        allVendorsCount: res.data.allVendorsCount ?? 0,
        milkWeightSum: res.data.milkWeightSum ?? 0,
        supervisorRoutes: res.data.supervisorRoutes ?? [],
      });
    } catch (err) {
      setError(apiErrorMessage(err, "Failed to fetch dashboard details."));
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  return (
    <>
      <PageMeta title="Dashboard | DholpurFresh" description="Supervisor dashboard" />
      <PageBreadcrumb pageTitle="Dashboard" />

      {error && <ErrorAlert message={error} onRetry={load} />}
      {!data && !error && <LoadingCard />}

      {data && (
        <div className="row">
          <div className="col-xl-4 mb-4">
            <WelcomeCard
              name={account?.user.name}
              role="Supervisor"
              subtitle="Vendors on your routes"
              stats={[
                { label: "Routes", value: formatNumber(data.supervisorRoutes.length) },
                { label: "Vendors", value: formatNumber(data.allVendorsCount) },
              ]}
            />
          </div>
          <div className="col-xl-8">
            <div className="row">
              <div className="col-md-6 mb-4">
                <StatCard
                  label="Vendors on my routes"
                  value={formatNumber(data.allVendorsCount)}
                  icon="bx-store"
                  tone="success"
                  hint="Open the vendor list"
                  onClick={() => navigate("/supervisor/all-vendors")}
                />
              </div>
              <div className="col-md-6 mb-4">
                <StatCard
                  label="Total milk collected"
                  value={`${formatNumber(data.milkWeightSum, 2)} L`}
                  icon="bx-droplet"
                  tone="primary"
                  hint="All time, from your vendors"
                  onClick={() => navigate("/supervisor/excel-sheet-view")}
                />
              </div>
            </div>
            <div className="card">
              <div className="card-body">
                <h4 className="card-title mb-3">My routes</h4>
                {data.supervisorRoutes.length === 0 ? (
                  <p className="text-muted mb-0">No routes are assigned to you yet. Ask your Sub Admin to assign one.</p>
                ) : (
                  <div className="d-flex flex-wrap gap-2">
                    {data.supervisorRoutes.map((route) => (
                      <span key={String(route)} className="badge rounded-pill bg-primary-subtle text-primary font-size-13 df-route-pill">
                        <i className="bx bx-map-pin me-1" />
                        Route {route}
                      </span>
                    ))}
                  </div>
                )}
              </div>
            </div>
          </div>
        </div>
      )}
    </>
  );
}
