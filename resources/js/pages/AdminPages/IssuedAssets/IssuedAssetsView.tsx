import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import IssuedAssetsDataTable from "./IssuedAssetsDataTable";

const AdminIssuedAssetsSheetView = () => {
  return (
    <div className="df-stack">
      <PageBreadcrumb pageTitle="Issued Assets Report" />
      <IssuedAssetsDataTable />
    </div>
  );
};

export default AdminIssuedAssetsSheetView;
