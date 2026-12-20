import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import UploadedAssetsDataTable from "./UploadedAssetsDataTable";

const SupervisorAssetsSheetView = () => {
  return (
    <div className="df-stack">
      <PageBreadcrumb pageTitle="Uploaded Assets Report" />
      <div className="df-stack">
        {/* <ComponentCard title="Excel Sheet View"> */}
        <UploadedAssetsDataTable />
        {/* </ComponentCard> */}
      </div>
    </div>
  );
};

export default SupervisorAssetsSheetView;
