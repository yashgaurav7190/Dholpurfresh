import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import UploadedSalesDataTable from "./UploadedSalesDataTable";

const SupervisorSalesSheetView = () => {
  return (
    <div className="df-stack">
      <PageBreadcrumb pageTitle="Uploaded Sales Report" />
      <div className="df-stack">
        {/* <ComponentCard title="Excel Sheet View"> */}
        <UploadedSalesDataTable />
        {/* </ComponentCard> */}
      </div>
    </div>
  );
};

export default SupervisorSalesSheetView;
