import type { ReactNode } from "react";
import Chart from "react-apexcharts";
import type { ApexOptions } from "apexcharts";
import { useTheme } from "../context/ThemeContext";

/** Skote palette used by the dashboards' charts and widgets. */
export const SKOTE_COLORS = {
  primary: "#556ee6",
  success: "#34c38f",
  info: "#50a5f1",
  warning: "#f1b44c",
  danger: "#f46a6a",
  secondary: "#74788d",
};

export type Tone = "primary" | "success" | "info" | "warning" | "danger" | "secondary";

export function formatNumber(value: number | null | undefined, digits = 0): string {
  if (value === null || value === undefined || Number.isNaN(value)) return "--";
  return value.toLocaleString("en-IN", { minimumFractionDigits: digits, maximumFractionDigits: digits });
}

export function initials(name?: string): string {
  if (!name) return "?";
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join("");
}

interface StatCardProps {
  label: string;
  value: ReactNode;
  icon: string;
  tone?: Tone;
  hint?: ReactNode;
  onClick?: () => void;
}

/** Skote "mini stats" widget. Clickable when `onClick` is given. */
export function StatCard({ label, value, icon, tone = "primary", hint, onClick }: StatCardProps) {
  const body = (
    <div className="card-body">
      <div className="d-flex">
        <div className="flex-grow-1 df-min-w-0">
          <p className="text-muted fw-medium mb-2">{label}</p>
          <h4 className="mb-0">{value}</h4>
          {hint && <p className="text-muted mb-0 mt-2 font-size-12">{hint}</p>}
        </div>
        <div className="flex-shrink-0 align-self-center">
          <div className="mini-stat-icon avatar-sm rounded-circle">
            <span className={`avatar-title rounded-circle bg-${tone}`}>
              <i className={`bx ${icon} font-size-24`} />
            </span>
          </div>
        </div>
      </div>
    </div>
  );

  if (!onClick) return <div className="card mini-stats-wid h-100">{body}</div>;

  return (
    <button type="button" onClick={onClick} className="card mini-stats-wid h-100 w-100 text-start df-stat-link">
      {body}
    </button>
  );
}

interface WelcomeCardProps {
  name?: string;
  role: string;
  subtitle: string;
  stats: { label: string; value: ReactNode }[];
  action?: ReactNode;
}

/** Skote "Welcome Back" profile card. */
export function WelcomeCard({ name, role, subtitle, stats, action }: WelcomeCardProps) {
  return (
    <div className="card overflow-hidden">
      <div className="bg-primary-subtle">
        <div className="row">
          <div className="col-7">
            <div className="text-primary p-4">
              <h5 className="text-primary">Welcome Back !</h5>
              <p className="mb-0">{subtitle}</p>
            </div>
          </div>
          <div className="col-5 align-self-end">
            <img src="/skote/images/profile-img.png" alt="" className="img-fluid" />
          </div>
        </div>
      </div>
      <div className="card-body pt-0">
        <div className="row">
          <div className="col-sm-5">
            <div className="avatar-md profile-user-wid mb-3">
              <span className="avatar-title rounded-circle bg-light text-primary font-size-20 fw-semibold border border-4 border-white">
                {initials(name)}
              </span>
            </div>
            <h5 className="font-size-15 text-truncate">{name ?? "…"}</h5>
            <p className="text-muted mb-0 text-truncate">{role}</p>
          </div>
          <div className="col-sm-7">
            <div className="pt-4">
              <div className="row">
                {stats.map((stat) => (
                  <div className="col-6" key={stat.label}>
                    <h5 className="font-size-15">{stat.value}</h5>
                    <p className="text-muted mb-0">{stat.label}</p>
                  </div>
                ))}
              </div>
              {action && <div className="mt-4">{action}</div>}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

export function LoadingCard() {
  return (
    <div className="card">
      <div className="card-body d-flex align-items-center justify-content-center df-loading">
        <div className="spinner-border text-primary" role="status">
          <span className="visually-hidden">Loading…</span>
        </div>
      </div>
    </div>
  );
}

export function ErrorAlert({ message, onRetry }: { message: string; onRetry?: () => void }) {
  return (
    <div className="alert alert-danger d-flex align-items-center justify-content-between" role="alert">
      <span>
        <i className="mdi mdi-block-helper me-2" />
        {message}
      </span>
      {onRetry && (
        <button type="button" className="btn btn-sm btn-danger" onClick={onRetry}>
          Retry
        </button>
      )}
    </div>
  );
}

/** Active vs inactive split, one stacked bar per group. */
export function ActiveInactiveChart({ groups }: { groups: { label: string; active: number; inactive: number }[] }) {
  const { theme } = useTheme();
  const options: ApexOptions = {
    chart: { type: "bar", stacked: true, toolbar: { show: false }, fontFamily: "Poppins, sans-serif", background: "transparent" },
    theme: { mode: theme },
    colors: [SKOTE_COLORS.success, SKOTE_COLORS.danger],
    plotOptions: { bar: { horizontal: false, columnWidth: "38%", borderRadius: 4 } },
    dataLabels: { enabled: false },
    xaxis: { categories: groups.map((g) => g.label) },
    yaxis: { labels: { formatter: (v) => String(Math.round(v)) } },
    legend: { position: "bottom" },
    grid: { borderColor: theme === "dark" ? "#32394e" : "#f1f1f1" },
  };
  const series = [
    { name: "Active", data: groups.map((g) => g.active) },
    { name: "Inactive", data: groups.map((g) => g.inactive) },
  ];

  return <Chart options={options} series={series} type="bar" height={300} />;
}

/** Donut with a total in the middle. */
export function DonutChart({
  labels,
  values,
  colors,
  totalLabel,
  unit = "",
}: {
  labels: string[];
  values: number[];
  colors: string[];
  totalLabel: string;
  unit?: string;
}) {
  const { theme } = useTheme();
  const options: ApexOptions = {
    chart: { type: "donut", fontFamily: "Poppins, sans-serif", background: "transparent" },
    theme: { mode: theme },
    labels,
    colors,
    legend: { position: "bottom" },
    dataLabels: { enabled: false },
    stroke: { width: 0 },
    tooltip: { y: { formatter: (v) => `${formatNumber(v, 2)} ${unit}`.trim() } },
    plotOptions: {
      pie: {
        donut: {
          size: "72%",
          labels: {
            show: true,
            total: {
              show: true,
              label: totalLabel,
              formatter: (w) =>
                `${formatNumber(
                  w.globals.seriesTotals.reduce((a: number, b: number) => a + b, 0),
                  2,
                )} ${unit}`.trim(),
            },
          },
        },
      },
    },
  };

  return <Chart options={options} series={values} type="donut" height={300} />;
}
