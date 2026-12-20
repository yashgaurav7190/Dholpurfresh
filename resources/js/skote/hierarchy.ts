/**
 * Sub Admin -> Supervisor -> Vendor. A vendor sits under its assigned
 * supervisor; older vendors without one are matched by route within the same
 * Sub Admin (the API applies the same rule).
 */
interface VendorNode {
  route?: string | number | null;
  assignedSupervisorId?: number | null;
  onboardedBy?: string | number | null;
}

interface SupervisorNode {
  _id: string | number;
  supervisorRoutes?: (string | number)[];
  onboardedBy?: string | number | null;
}

export function vendorsUnder<V extends VendorNode>(supervisor: SupervisorNode, vendors: V[]): V[] {
  const routes = (supervisor.supervisorRoutes ?? []).map(String);
  return vendors.filter((v) =>
    v.assignedSupervisorId
      ? String(v.assignedSupervisorId) === String(supervisor._id)
      : String(v.onboardedBy) === String(supervisor.onboardedBy) && routes.includes(String(v.route)),
  );
}
