import { BrowserRouter as Router, Navigate, Routes, Route } from "react-router";

import SignIn from "./pages/AdminPages/AuthPages/SignIn";

import NotFound from "./pages/AdminPages/OtherPage/NotFound";
import AppLayout from "./layout/AppLayout";
import { ScrollToTop } from "./components/common/ScrollToTop";
import Home from "./pages/AdminPages/Dashboard/Home";
import SubAdminSignIn from "./pages/AdminPages/AuthPages/SubAdmin/SignIn";
import OnboardSubAdmin from "./pages/AdminPages/OnboardSubAdmin/OnboardSubAdmin";
import AllSubAdmins from "./pages/AdminPages/AllSubAdmins/AllSubAdmins";
import SubAdminAppLayout from "./layout/SubAdmin/AppLayout";
import SubAdminHome from "./pages/SubAdminPages/Dashboard/Home";
import UserProfiles from "./pages/AdminPages/UserProfiles";
import SubAdminProfiles from "./pages/SubAdminPages/UserProfiles";
import AllVendors from "./pages/SubAdminPages/AllVendors/AllVendors";
import VendorsByRoute from "./pages/SubAdminPages/AllVendors/VendorsByRoute";
import OnboardVendor from "./pages/SubAdminPages/OnboardVendor/OnboardVendor";
// import UploadedExcelSheets from "./pages/SubAdminPages/UploadedExcelSheets/UploadedExcelSheets";
import SubAdminExcelSheetView from "./pages/SubAdminPages/MilkReport/ExcelSheetView";
import UploadExcelSheet from "./pages/SubAdminPages/UploadData/UploadExcelSheet";
import UploadSalesSheet from "./pages/SubAdminPages/UploadData/UploadSalesReport";
import ManageAssets from "./pages/SubAdminPages/UploadData/ManageAssets";
import HomePage from "./pages/HomePage";

import SubAdminAssetsSheetView from "./pages/SubAdminPages/AssetsReport/AssetsReportView";
import SubAdminSalesSheetView from "./pages/SubAdminPages/SalesReport/SalesReportView";
import AdminIssuedAssetsSheetView from "./pages/AdminPages/IssuedAssets/IssuedAssetsView";
import IssueAssetsToSubAdmin from "./pages/AdminPages/IssuedAssets/IssueAssetsToSubAdmin";
import AssetsInInventory from "./pages/SubAdminPages/AssetsReport/AssetsInInventory";
import OnboardSupervisor from "./pages/SubAdminPages/OnboardSupervisor/OnboardSupervisor";
import ManageZones from "./pages/AdminPages/Zones/ManageZones";
import AdminAllVendors from "./pages/AdminPages/Team/AdminAllVendors";
import AdminAllSupervisors from "./pages/AdminPages/Team/AdminAllSupervisors";
import AllSupervisors from "./pages/SubAdminPages/AllSupervisors/AllSupervisors";
import TreeFormation from "./pages/SubAdminPages/TreeFormation/TreeFormation";
import AdminTreeFormation from "./pages/AdminPages/TreeFormation/TreeFormation";
import PrivacyPolicy from "./pages/PrivacyPolicy";
import HandleRoutes from "./pages/AdminPages/HandleRoutes/HandleRoutes";
import Maintenance from "./pages/AdminPages/Maintenance/Maintenance";
import MaintenancePage from "./pages/MaintenancePage";
import AdminHistory from "./pages/AdminPages/History/History";
import SubAdminHistory from "./pages/SubAdminPages/History/History";
import AdminFixedInventory from "./pages/AdminPages/FixedInventory/FixedInventory";
import SubAdminFixedInventory from "./pages/SubAdminPages/FixedInventory/FixedInventory";
import MilkVanTimetable from "./pages/SubAdminPages/MilkVanTimetable/MilkVanTimetable";
import ActingSubAdmin from "./skote/ActingSubAdmin";
import AssetPageGuard from "./components/common/AssetPageGuard";
import SuperAdminAdmins from "./pages/SuperAdmin/Admins";
import SuperAdminPermissions from "./pages/SuperAdmin/Permissions";
import SuperAdminLoginSettings from "./pages/SuperAdmin/LoginSettings";
import SuperAdminSystemLogs from "./pages/SuperAdmin/SystemLogs";
import QueueMonitor from "./pages/AdminPages/Queue/QueueMonitor";

export default function App() {
  return (
    <>
      <Router>
        <ScrollToTop />
        <Routes>
          <Route index path="/" element={<HomePage />} />
          {/* Dashboard Layout */}
          <Route element={<AppLayout />}>
            <Route index path="/admin" element={<Home />} />
            <Route index path="/admin/maintenance" element={<Maintenance />} />


            <Route path="/admin/manage-zones" element={<ManageZones />} />
            <Route index path="/admin/manage-routes" element={<HandleRoutes />} />

            <Route
              index
              path="/admin/onboard-sub-admin"
              element={<OnboardSubAdmin />}
            />
            <Route
              index
              path="/admin/all-sub-admins"
              element={<AllSubAdmins />}
            />
            <Route path="/admin/onboard-vendor" element={<OnboardVendor area="admin" />} />
            <Route path="/admin/onboard-supervisor" element={<OnboardSupervisor area="admin" />} />
            <Route path="/admin/all-vendors" element={<AdminAllVendors />} />
            <Route path="/admin/all-supervisors" element={<AdminAllSupervisors />} />

            <Route
              index
              path="/admin/tree-formation"
              element={<AdminTreeFormation />}
            />

            <Route
              index
              path="/admin/issued-assets-report"
              element={<AdminIssuedAssetsSheetView />}
            />

            <Route
              index
              path="/admin/issue-assets-to-sub-admin"
              element={<IssueAssetsToSubAdmin />}
            />
            <Route path="/admin/history" element={<AdminHistory />} />
            <Route path="/admin/fixed-inventory" element={<AdminFixedInventory />} />
            <Route path="/admin/admins" element={<SuperAdminAdmins />} />
            <Route path="/admin/permissions" element={<SuperAdminPermissions />} />
            <Route path="/admin/login-settings" element={<SuperAdminLoginSettings />} />
            <Route path="/admin/system-logs" element={<SuperAdminSystemLogs />} />
            <Route path="/admin/queue" element={<QueueMonitor />} />

            {/* Sub Admin screens, run by an Admin for the chosen Sub Admin */}
            <Route
              path="/admin/upload-milk-report"
              element={
                <ActingSubAdmin required>
                  <UploadExcelSheet />
                </ActingSubAdmin>
              }
            />
            <Route
              path="/admin/milk-reports"
              element={
                <ActingSubAdmin>
                  <SubAdminExcelSheetView />
                </ActingSubAdmin>
              }
            />
            <Route
              path="/admin/milk-van-timetable"
              element={
                <ActingSubAdmin required>
                  <MilkVanTimetable />
                </ActingSubAdmin>
              }
            />
            <Route
              path="/admin/upload-sales-report"
              element={
                <ActingSubAdmin required>
                  <UploadSalesSheet />
                </ActingSubAdmin>
              }
            />
            <Route
              path="/admin/sales-reports"
              element={
                <ActingSubAdmin>
                  <SubAdminSalesSheetView />
                </ActingSubAdmin>
              }
            />
            <Route
              path="/admin/assets-inventory"
              element={
                <ActingSubAdmin required>
                  <AssetsInInventory />
                </ActingSubAdmin>
              }
            />
            <Route
              path="/admin/manage-assets"
              element={
                <ActingSubAdmin required>
                  <AssetPageGuard>
                    <ManageAssets />
                  </AssetPageGuard>
                </ActingSubAdmin>
              }
            />
            <Route
              path="/admin/assets-reports"
              element={
                <ActingSubAdmin>
                  <SubAdminAssetsSheetView />
                </ActingSubAdmin>
              }
            />
            <Route
              path="/admin/fixed-inventory-usage"
              element={
                <ActingSubAdmin required>
                  <SubAdminFixedInventory />
                </ActingSubAdmin>
              }
            />

            {/* Others Page */}
            <Route path="/admin/profile" element={<UserProfiles />} />




          </Route>

          <Route element={<SubAdminAppLayout />}>
            <Route index path="/sub-admin" element={<SubAdminHome />} />
            <Route path="/sub-admin/fixed-inventory" element={<SubAdminFixedInventory />} />
            <Route path="/sub-admin/fixed-inventory/manage" element={<SubAdminFixedInventory />} />
            <Route path="/sub-admin/fixed-inventory/report" element={<SubAdminFixedInventory />} />
            <Route
              index
              path="/sub-admin/onboard-vendor"
              element={<OnboardVendor />}
            />
            <Route path="/sub-admin/all-vendors" element={<AllVendors />} />
            <Route path="/sub-admin/vendors-by-route" element={<VendorsByRoute />} />

            <Route
              index
              path="/sub-admin/onboard-supervisor"
              element={<OnboardSupervisor />}
            />
            <Route
              path="/sub-admin/all-supervisors"
              element={<AllSupervisors />}
            />
            <Route
              index
              path="/sub-admin/tree-formation"
              element={<TreeFormation />}
            />
            <Route
              index
              path="/sub-admin/upload-excel-sheet"
              element={<UploadExcelSheet />}
            />
            <Route
              path="/sub-admin/milk-van-timetable"
              element={<MilkVanTimetable />}
            />
            <Route
              index
              path="/sub-admin/upload-sales-report"
              element={<UploadSalesSheet />}
            />
            <Route
              index
              path="/sub-admin/assets-inventory"
              element={<AssetsInInventory />}
            />
            <Route
              index
              path="/sub-admin/manage-assets"
              element={
                <AssetPageGuard>
                  <ManageAssets />
                </AssetPageGuard>
              }
            />
            {/* <Route
              index
              path="/sub-admin/all-excel-sheet/:id"
              element={<UploadedExcelSheets />}
            /> */}
            <Route
              index
              path="/sub-admin/excel-sheet-view"
              element={<SubAdminExcelSheetView />}
            />
            <Route
              index
              path="/sub-admin/history"
              element={<SubAdminHistory />}
            />
            <Route
              index
              path="/sub-admin/sales-report-view"
              element={<SubAdminSalesSheetView />}
            />

            <Route
              index
              path="/sub-admin/asstes-report-view"
              element={<SubAdminAssetsSheetView />}
            />

            {/* Others Page */}
            <Route path="/sub-admin/profile" element={<SubAdminProfiles />} />
          </Route>

          {/* Supervisors use the mobile app; they have no website sign-in. */}
          <Route path="/supervisor/*" element={<Navigate to="/" replace />} />

          {/* Auth Layout */}
          <Route path="/admin/signin" element={<SignIn />} />
          {/* <Route path="/signup" element={<SignUp />} /> */}
          <Route path="/sub-admin/signin" element={<SubAdminSignIn />} />
          <Route path="/privacy-policy" element={<PrivacyPolicy />} />

          <Route path="/maintenance" element={<MaintenancePage />} />

          {/* <Route path="/sub-admin/signup" element={<SubAdminSignUpForm />} /> */}

          {/* Fallback Route */}
          <Route path="*" element={<NotFound />} />
        </Routes>
      </Router>
    </>
  );
}
