import { useCallback, useEffect, useState } from "react";
import { useNavigate } from "react-router";
import api, { apiErrorMessage } from "@/lib/api";
import PageMeta from "../../../components/common/PageMeta";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import { useAccount } from "@/skote/SkoteShell";
import {
  ActiveInactiveChart,
  DonutChart,
  ErrorAlert,
  formatNumber,
  LoadingCard,
  SKOTE_COLORS,
  StatCard,
  WelcomeCard,
} from "@/skote/widgets";

interface DashboardData {
  allSupervisorCount: number;
  activeSupervisorCount: number;
  inactiveSupervisorCount: number;
  allVendorsCount: number;
  activeVendorsCount: number;
  inactiveVendorsCount: number;
  allRoutesCount: number;
  milkWeightSum: number;
  totalmilkWeightSum: number;
  milkWeightSumToday: number;
  milkWeightSumTodayMorning: number;
  milkWeightSumTodayEvening: number;
}

export default function SubAdminHome() {
  const account = useAccount();
  const navigate = useNavigate();
  const [data, setData] = useState<DashboardData | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [disabling, setDisabling] = useState(false);
  const [disableMessage, setDisableMessage] = useState<{ ok: boolean; text: string } | null>(null);

  const load = useCallback(async () => {
    setError(null);
    try {
      const res = await api.get("/api/sub-admin/get-dashboard-details");
      setData(res.data);
    } catch (err) {
      setError(apiErrorMessage(err, "Failed to fetch dashboard details."));
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const autoDisable = async () => {
    setDisabling(true);
    setDisableMessage(null);
    try {
      const res = await api.post("/api/sub-admin/auto-disable-inactive-vendors");
      setDisableMessage({ ok: true, text: `Auto-disable complete. Vendors disabled: ${res.data.disabledCount || 0}` });
      await load();
    } catch (err) {
      setDisableMessage({ ok: false, text: apiErrorMessage(err, "Failed to disable inactive vendors.") });
    } finally {
      setDisabling(false);
    }
  };

  const ltr = (v: number | undefined) => `${formatNumber(v ?? 0, 2)} L`;

  return (
    <>
      <PageMeta title="Dashboard | DholpurFresh" description="Sub Admin dashboard" />
      <PageBreadcrumb pageTitle="Dashboard" />

      {error && <ErrorAlert message={error} onRetry={load} />}
      {!data && !error && <LoadingCard />}

      {data && (
        <>
          {disableMessage && (
            <div className={`alert ${disableMessage.ok ? "alert-success" : "alert-danger"}`} role="alert">
              {disableMessage.text}
            </div>
          )}

          <div className="row">
            <div className="col-xl-4 mb-4">
              <WelcomeCard
                name={account?.user.name}
                role="Sub Admin"
                subtitle="Your milk collection network at a glance"
                stats={[
                  { label: "Supervisors", value: formatNumber(data.allSupervisorCount) },
                  { label: "Vendors", value: formatNumber(data.allVendorsCount) },
                ]}
                action={
                  <button type="button" className="btn btn-primary btn-sm" onClick={autoDisable} disabled={disabling}>
                    {disabling ? (
                      <>
                        <span className="spinner-border spinner-border-sm me-2" /> Disabling…
                      </>
                    ) : (
                      <>
                        <i className="bx bx-user-x me-1" /> Auto-disable inactive vendors
                      </>
                    )}
                  </button>
                }
              />
            </div>
            <div className="col-xl-8">
              <div className="row">
                <div className="col-md-4 mb-4">
                  <StatCard
                    label="Today's milk"
                    value={ltr(data.milkWeightSumToday)}
                    icon="bx-droplet"
                    tone="primary"
                    hint={`Morning ${ltr(data.milkWeightSumTodayMorning)} · Evening ${ltr(data.milkWeightSumTodayEvening)}`}
                  />
                </div>
                <div className="col-md-4 mb-4">
                  <StatCard label="Milk from my vendors" value={ltr(data.milkWeightSum)} icon="bx-water" tone="info" hint="All time" />
                </div>
                <div className="col-md-4 mb-4">
                  <StatCard
                    label="Milk I uploaded"
                    value={ltr(data.totalmilkWeightSum)}
                    icon="bx-cloud-upload"
                    tone="success"
                    hint="All time"
                  />
                </div>
                <div className="col-md-4 mb-4">
                  <StatCard
                    label="Supervisors"
                    value={formatNumber(data.allSupervisorCount)}
                    icon="bx-user-voice"
                    tone="warning"
                    hint={`${formatNumber(data.activeSupervisorCount)} active · ${formatNumber(data.inactiveSupervisorCount)} inactive`}
                    onClick={() => navigate("/sub-admin/all-supervisors")}
                  />
                </div>
                <div className="col-md-4 mb-4">
                  <StatCard
                    label="Vendors"
                    value={formatNumber(data.allVendorsCount)}
                    icon="bx-store"
                    tone="success"
                    hint={`${formatNumber(data.activeVendorsCount)} active · ${formatNumber(data.inactiveVendorsCount)} inactive`}
                    onClick={() => navigate("/sub-admin/all-vendors")}
                  />
                </div>
                <div className="col-md-4 mb-4">
                  <StatCard
                    label="Routes"
                    value={formatNumber(data.allRoutesCount)}
                    icon="bx-map-alt"
                    tone="secondary"
                    hint="View vendors by route"
                    onClick={() => navigate("/sub-admin/vendors-by-route")}
                  />
                </div>
              </div>
            </div>
          </div>

          <div className="row">
            <div className="col-lg-5 mb-4">
              <div className="card h-100">
                <div className="card-body">
                  <h4 className="card-title mb-3">Today's collection by shift</h4>
                  {data.milkWeightSumToday > 0 ? (
                    <DonutChart
                      labels={["Morning", "Evening"]}
                      values={[data.milkWeightSumTodayMorning, data.milkWeightSumTodayEvening]}
                      colors={[SKOTE_COLORS.warning, SKOTE_COLORS.primary]}
                      totalLabel="Today"
                      unit="L"
                    />
                  ) : (
                    <div className="text-center text-muted df-empty">
                      <i className="bx bx-droplet font-size-24 d-block mb-2" />
                      No milk reports for today yet.
                    </div>
                  )}
                </div>
              </div>
            </div>
            <div className="col-lg-7 mb-4">
              <div className="card h-100">
                <div className="card-body">
                  <h4 className="card-title mb-3">Team status</h4>
                  <ActiveInactiveChart
                    groups={[
                      { label: "Supervisors", active: data.activeSupervisorCount, inactive: data.inactiveSupervisorCount },
                      { label: "Vendors", active: data.activeVendorsCount, inactive: data.inactiveVendorsCount },
                    ]}
                  />
                </div>
              </div>
            </div>
          </div>
        </>
      )}
    </>
  );
}
