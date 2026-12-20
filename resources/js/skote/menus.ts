/**
 * Sidebar menus for the three web areas. Icons are Boxicons class names
 * (bundled with the Skote theme). An item is shown only when the signed-in
 * user holds `permission`; the API enforces the same permission.
 */
export interface MenuItem {
  label: string;
  icon?: string;
  path?: string;
  permission?: string;
  children?: MenuItem[];
}

export interface MenuSection {
  title: string;
  items: MenuItem[];
}

export type Area = "admin" | "sub-admin" | "supervisor";

export const adminMenu: MenuSection[] = [
  {
    title: "Overview",
    items: [
      { label: "Dashboard", icon: "bx-home-circle", path: "/admin", permission: "dashboard.admin" },
      { label: "Tree Formation", icon: "bx-sitemap", path: "/admin/tree-formation", permission: "users.view-all" },
    ],
  },
  {
    title: "Team",
    items: [
      {
        label: "Sub Admins",
        icon: "bx-user-pin",
        permission: "sub-admins.manage",
        children: [
          { label: "Onboard Sub Admin", path: "/admin/onboard-sub-admin" },
          { label: "All Sub Admins", path: "/admin/all-sub-admins" },
        ],
      },
      { label: "Manage Zones", icon: "bx-map", path: "/admin/manage-zones", permission: "zones.manage" },
      {
        label: "Supervisors",
        icon: "bx-user-voice",
        children: [
          { label: "Onboard Supervisor", path: "/admin/onboard-supervisor", permission: "team.onboard-any" },
          { label: "All Supervisors", path: "/admin/all-supervisors", permission: "users.view-all" },
        ],
      },
      {
        label: "Vendors",
        icon: "bx-store",
        children: [
          { label: "Onboard Vendor", path: "/admin/onboard-vendor", permission: "team.onboard-any" },
          { label: "All Vendors", path: "/admin/all-vendors", permission: "users.view-all" },
        ],
      },
    ],
  },
  {
    title: "Reports",
    items: [
      {
        label: "Milk Report",
        icon: "bx-droplet",
        permission: "milk-reports.manage",
        children: [
          { label: "Upload Milk Report", path: "/admin/upload-milk-report" },
          { label: "Uploaded Milk Report", path: "/admin/milk-reports" },
        ],
      },
      { label: "Milk Van Timetable", icon: "bx-bus", path: "/admin/milk-van-timetable", permission: "milk-van-timetable.manage" },
      {
        label: "Sales Report",
        icon: "bx-receipt",
        permission: "sales-reports.manage",
        children: [
          { label: "Upload Sales Report", path: "/admin/upload-sales-report" },
          { label: "Uploaded Sales Report", path: "/admin/sales-reports" },
        ],
      },
    ],
  },
  {
    title: "Inventory",
    items: [
      {
        label: "Assets",
        icon: "bx-package",
        children: [
          { label: "Issued Assets", path: "/admin/issued-assets-report", permission: "issued-assets.manage" },
          { label: "Assets Inventory", path: "/admin/assets-inventory", permission: "issued-assets.view-own" },
          { label: "Manage Assets", path: "/admin/manage-assets", permission: "assets-reports.manage" },
          { label: "Uploaded Assets Report", path: "/admin/assets-reports", permission: "assets-reports.manage" },
        ],
      },
      {
        label: "Fixed Inventory",
        icon: "bx-archive",
        children: [
          { label: "Issue Fixed Inventory", path: "/admin/fixed-inventory", permission: "fixed-inventory.manage" },
          { label: "Fixed Inventory Usage", path: "/admin/fixed-inventory-usage", permission: "fixed-inventory.use" },
        ],
      },
      { label: "Manage Routes", icon: "bx-map-alt", path: "/admin/manage-routes", permission: "routes.manage" },
    ],
  },
  {
    title: "Super Admin",
    items: [
      { label: "Admins", icon: "bx-shield-quarter", path: "/admin/admins", permission: "admins.manage" },
      { label: "Roles & Permissions", icon: "bx-key", path: "/admin/permissions", permission: "permissions.manage" },
      { label: "Login & Security", icon: "bx-lock-open-alt", path: "/admin/login-settings", permission: "login-settings.manage" },
      { label: "System Logs", icon: "bx-file", path: "/admin/system-logs", permission: "logs.view" },
    ],
  },
  {
    title: "System",
    items: [
      { label: "Maintenance", icon: "bx-wrench", path: "/admin/maintenance", permission: "maintenance.manage" },
      { label: "Queue & Schedule", icon: "bx-list-check", path: "/admin/queue", permission: "queue.manage" },
      { label: "History", icon: "bx-history", path: "/admin/history", permission: "history.view-all" },
      { label: "My Profile", icon: "bx-user-circle", path: "/admin/profile", permission: "profile.view" },
    ],
  },
];

export const subAdminMenu: MenuSection[] = [
  {
    title: "Overview",
    items: [
      { label: "Dashboard", icon: "bx-home-circle", path: "/sub-admin", permission: "dashboard.sub-admin" },
      { label: "Tree Formation", icon: "bx-sitemap", path: "/sub-admin/tree-formation", permission: "supervisors.manage" },
    ],
  },
  {
    title: "Team",
    items: [
      {
        label: "Supervisors",
        icon: "bx-user-voice",
        permission: "supervisors.manage",
        children: [
          { label: "Onboard Supervisor", path: "/sub-admin/onboard-supervisor" },
          { label: "All Supervisors", path: "/sub-admin/all-supervisors" },
        ],
      },
      {
        label: "Vendors",
        icon: "bx-store",
        permission: "vendors.manage",
        children: [
          { label: "Onboard Vendor", path: "/sub-admin/onboard-vendor" },
          { label: "All Vendors", path: "/sub-admin/all-vendors" },
          { label: "Vendors by Route", path: "/sub-admin/vendors-by-route" },
        ],
      },
    ],
  },
  {
    title: "Reports",
    items: [
      {
        label: "Milk Report",
        icon: "bx-droplet",
        permission: "milk-reports.manage",
        children: [
          { label: "Upload Milk Report", path: "/sub-admin/upload-excel-sheet" },
          { label: "Uploaded Milk Report", path: "/sub-admin/excel-sheet-view" },
        ],
      },
      { label: "Milk Van Timetable", icon: "bx-bus", path: "/sub-admin/milk-van-timetable", permission: "milk-van-timetable.manage" },
      {
        label: "Sales Report",
        icon: "bx-receipt",
        permission: "sales-reports.manage",
        children: [
          { label: "Upload Sales Report", path: "/sub-admin/upload-sales-report" },
          { label: "Uploaded Sales Report", path: "/sub-admin/sales-report-view" },
        ],
      },
    ],
  },
  {
    title: "Inventory",
    items: [
      {
        label: "Assets",
        icon: "bx-package",
        permission: "assets-reports.manage",
        children: [
          { label: "Assets Inventory", path: "/sub-admin/assets-inventory", permission: "issued-assets.view-own" },
          { label: "Manage Assets", path: "/sub-admin/manage-assets" },
          { label: "Uploaded Assets Report", path: "/sub-admin/asstes-report-view" },
        ],
      },
      {
        label: "Fixed Inventory",
        icon: "bx-archive",
        permission: "fixed-inventory.use",
        children: [
          { label: "Fixed Inventory", path: "/sub-admin/fixed-inventory" },
          { label: "Manage Fixed Inventory", path: "/sub-admin/fixed-inventory/manage" },
          { label: "Uploaded Fixed Report", path: "/sub-admin/fixed-inventory/report" },
        ],
      },
    ],
  },
  {
    title: "Account",
    items: [
      { label: "History", icon: "bx-history", path: "/sub-admin/history", permission: "history.view-own" },
      { label: "My Profile", icon: "bx-user-circle", path: "/sub-admin/profile", permission: "profile.view" },
    ],
  },
];

export const supervisorMenu: MenuSection[] = [
  {
    title: "Overview",
    items: [
      { label: "Dashboard", icon: "bx-home-circle", path: "/supervisor", permission: "dashboard.supervisor" },
      { label: "All Vendors", icon: "bx-store", path: "/supervisor/all-vendors", permission: "supervisor.vendors.view" },
    ],
  },
  {
    title: "Reports",
    items: [
      { label: "Milk Report", icon: "bx-droplet", path: "/supervisor/excel-sheet-view", permission: "supervisor.reports.view" },
      { label: "Sales Report", icon: "bx-receipt", path: "/supervisor/sales-report-view", permission: "supervisor.reports.view" },
      { label: "Assets Report", icon: "bx-package", path: "/supervisor/asstes-report-view", permission: "supervisor.reports.view" },
    ],
  },
  {
    title: "Account",
    items: [{ label: "My Profile", icon: "bx-user-circle", path: "/supervisor/profile", permission: "profile.view" }],
  },
];

/** Keep only the items (and children) the user may see. */
export function filterMenu(sections: MenuSection[], can: (permission?: string) => boolean): MenuSection[] {
  return sections
    .map((section) => ({
      ...section,
      items: section.items
        .filter((item) => can(item.permission))
        .map((item) => ({ ...item, children: item.children?.filter((child) => can(child.permission)) }))
        .filter((item) => !item.children || item.children.length > 0),
    }))
    .filter((section) => section.items.length > 0);
}
