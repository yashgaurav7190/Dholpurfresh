import { useState, useEffect } from "react";
import DataTable from "@/skote/DataTable";
import { formatNumber, LoadingCard, StatCard } from "@/skote/widgets";
import Alert from "../../../components/ui/alert/Alert";
import api from "@/lib/api";
import {
  ASSET_FIELDS,
  NUMERIC_FIELD_KEYS,
} from "../../AdminPages/IssuedAssets/utils";

// ---------------- TYPES ----------------
interface AlertState {
  isEnable: boolean;
  variant: "success" | "error" | "info";
  title: string;
  message: string;
}

type AssetFieldKey = keyof typeof ASSET_FIELDS;

type AssetReport = {
  _id?: string;
  subAdminId: string;
  remark?: string;
} & Partial<Record<AssetFieldKey, number | string>>;

// ---------------- COMPONENT ----------------
export default function AssetsInInventory() {
  const subAdminId = localStorage.getItem("sub-admin-id") || "";

  const [alert, setAlert] = useState<AlertState>({
    isEnable: false,
    variant: "info",
    title: "",
    message: "",
  });

  const [formData, setFormData] = useState<AssetReport>({ subAdminId });
  const [usedAssets, setUsedAssets] = useState<AssetReport>({ subAdminId });
  const [loading, setLoading] = useState(false);

  // Load sub-admin asset report on mount
  useEffect(() => {
    const fetchAssetReport = async () => {
      setLoading(true);
      try {
        const res = await api.get(
          `/api/sub-admin/get-issued-assets-report`,
          {
            
          }
        );

        // If assets are not yet issued, surface a friendly "not yet issued" message
        // as seen in @file_context_0 (sub-admin.controller.js 3040-3044)
        if (
          res.data?.message === "Assets are not yet issued to this SubAdmin" ||
          res.status === 404
        ) {
          setAlert({
            isEnable: true,
            variant: "info",
            title: "No Assets Issued",
            message: "Assets are not yet issued to this SubAdmin. Please contact the administrator if you believe this is an error.",
          });
          setFormData({ subAdminId });
          setUsedAssets({ subAdminId });
        } else if (res.data?.data) {
          setFormData(res?.data?.data);
          if (res?.data?.usedAssets) setUsedAssets(res?.data?.usedAssets);
        }
      } catch (error: any) {
        // Handle 404 specifically for the backend response
        if (
          error?.response?.data?.message === "Assets are not yet issued to this SubAdmin" ||
          error?.response?.status === 404
        ) {
          setAlert({
            isEnable: true,
            variant: "info",
            title: "No Assets Issued",
            message: "Assets are not yet issued to this SubAdmin. Please contact the administrator if you believe this is an error.",
          });
          setFormData({ subAdminId });
          setUsedAssets({ subAdminId });
        } else {
          console.error("Error fetching asset report:", error);
          setAlert({
            isEnable: true,
            variant: "error",
            title: "Error",
            message: "Failed to load asset report.",
          });
        }
      } finally {
        setLoading(false);
      }
    };

    fetchAssetReport();
    // eslint-disable-next-line
  }, [subAdminId]);

  if (loading) return <LoadingCard />;

  const notIssued = alert.isEnable && alert.variant === "info" && alert.title === "No Assets Issued";

  const rows = NUMERIC_FIELD_KEYS.map((key: AssetFieldKey) => {
    const total = Number(formData[key]) || 0;
    const used = Number(usedAssets[key]) || 0;
    return { key, label: ASSET_FIELDS[key], total, used, remaining: Math.max(total - used, 0) };
  });
  const totals = rows.reduce((acc, r) => ({ total: acc.total + r.total, used: acc.used + r.used, remaining: acc.remaining + r.remaining }), {
    total: 0,
    used: 0,
    remaining: 0,
  });

  return (
    <>
      {alert.isEnable && (
        <div className="mb-3">
          <Alert variant={alert.variant as any} title={alert.title} message={alert.message} />
        </div>
      )}

      {!notIssued && (
        <>
          <div className="row">
            <div className="col-md-4">
              <StatCard label="Total issued" value={formatNumber(totals.total)} icon="bx-package" tone="primary" hint="All asset types" />
            </div>
            <div className="col-md-4">
              <StatCard label="Handed to VLCs" value={formatNumber(totals.used)} icon="bx-transfer" tone="warning" />
            </div>
            <div className="col-md-4">
              <StatCard label="Remaining in inventory" value={formatNumber(totals.remaining)} icon="bx-check-circle" tone="success" />
            </div>
          </div>

          <div className="card">
            <div className="card-body">
              <h4 className="card-title">Your issued assets</h4>
              <p className="card-title-desc">Issued by Admin, handed out through Manage Assets.</p>
              <DataTable
                id="sub-admin-assets-inventory"
                rows={rows}
                rowKey={(r) => r.key}
                pageSizes={[10, 25, 50]}
                defaultPageSize={25}
                columns={[
                  { key: "label", header: "Asset", hideable: false, render: (r) => <span className="fw-medium">{r.label}</span> },
                  { key: "total", header: "Issued", align: "end" },
                  { key: "used", header: "Used", align: "end" },
                  {
                    key: "remaining",
                    header: "Remaining",
                    align: "end",
                    render: (r) => <span className={`fw-semibold ${r.remaining > 0 ? "text-success" : "text-danger"}`}>{r.remaining}</span>,
                  },
                  {
                    key: "usage",
                    header: "Usage",
                    priority: 2,
                    sortable: true,
                    value: (r) => (r.total > 0 ? r.used / r.total : 0),
                    render: (r) => {
                      const pct = r.total > 0 ? Math.min((r.used / r.total) * 100, 100) : 0;
                      const tone = pct < 60 ? "success" : pct < 90 ? "warning" : "danger";
                      return (
                        <div className="d-flex align-items-center gap-2 df-usage">
                          <div className="progress progress-sm flex-grow-1">
                            <div className={`progress-bar bg-${tone}`} style={{ width: `${pct}%` }} />
                          </div>
                          <span className="text-muted font-size-12">{Math.round(pct)}%</span>
                        </div>
                      );
                    },
                  },
                ]}
              />
            </div>
          </div>
        </>
      )}
    </>
  );
}
