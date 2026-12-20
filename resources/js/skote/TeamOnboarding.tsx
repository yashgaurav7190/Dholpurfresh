import { useEffect, useState } from "react";
import api from "@/lib/api";
import { FormField, Select2 } from "@/skote/form";
import type { ImportColumn } from "@/skote/UserImportCard";

/**
 * Shared by the Onboard Vendor / Onboard Supervisor pages, which run in two
 * areas: the Sub Admin area (the account belongs to the signed-in Sub Admin)
 * and the Admin area (Admin / Super Admin picks the owning Sub Admin).
 */
export type TeamArea = "sub-admin" | "admin";

export interface RouteRow {
  _id: string | number;
  route: string | number;
  disabled?: boolean;
}

export interface SubAdminOption {
  _id: number;
  name: string;
  email: string;
  zone: string | null;
}

export interface SupervisorOption {
  _id: number;
  name: string;
  supervisorId: string;
  onboardedBy: number;
  supervisorRoutes: (string | number)[];
  disabled?: boolean;
}

export function useTeamOnboarding(area: TeamArea) {
  const [routes, setRoutes] = useState<RouteRow[]>([]);
  const [subAdmins, setSubAdmins] = useState<SubAdminOption[]>([]);
  const [supervisors, setSupervisors] = useState<SupervisorOption[]>([]);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    const list = <T,>(value: unknown) => (Array.isArray(value) ? (value as T[]) : []);
    const request =
      area === "admin"
        ? api.get("/api/admin/team-onboarding-options").then((res) => res.data)
        : Promise.all([api.get("/api/sub-admin/get-all-routes"), api.get("/api/sub-admin/get-all-supervisors")]).then(([routeRes, supervisorRes]) => ({
            routes: routeRes.data.routes,
            supervisors: supervisorRes.data.supervisors,
          }));
    request
      .then((data) => {
        if (cancelled) return;
        setRoutes(list<RouteRow>(data.routes).filter((r) => !r.disabled));
        setSubAdmins(list<SubAdminOption>(data.subAdmins));
        setSupervisors(list<SupervisorOption>(data.supervisors).filter((s) => !s.disabled));
      })
      .catch(() => {
        if (cancelled) return;
        setRoutes([]);
        setSupervisors([]);
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [area]);

  const isAdmin = area === "admin";
  return {
    isAdmin,
    base: isAdmin ? "/api/admin" : "/api/sub-admin",
    routes,
    subAdmins,
    supervisors,
    loading,
  };
}

/** Admin area only: which Sub Admin the new account belongs to. */
interface SubAdminPickerProps {
  team: ReturnType<typeof useTeamOnboarding>;
  id: string;
  value: string;
  onChange: (value: string) => void;
  required?: boolean;
  hint?: string;
}

export function SubAdminPicker({ team, id, value, onChange, required = true, hint }: SubAdminPickerProps) {
  if (!team.isAdmin) return null;
  return (
    <FormField label="Sub Admin" htmlFor={id} required={required} hint={hint ?? (team.loading ? "Loading Sub Admins…" : "The account is added to this Sub Admin's team.")}>
      <Select2
        options={team.subAdmins.map((s) => ({ value: String(s._id), label: `${s.name}${s.zone ? ` — ${s.zone}` : ""} (${s.email})` }))}
        id={id}
        value={value}
        onChange={onChange}
        placeholder="Select a Sub Admin"
        disabled={team.loading}
        allowClear={!required}
      />
    </FormField>
  );
}

/** Extra import column available to Admins. */
export const subAdminEmailColumn: ImportColumn = {
  header: "Sub Admin Email",
  example: "subadmin@example.com",
  hint: "Optional, owner for this row; when blank the Sub Admin chosen above is used",
};
