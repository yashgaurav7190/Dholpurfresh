
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import ExcelSheetsDetailedList from "./ExcelSheetDetailedList";

const SupervisorExcelSheetView = () => {
  return (
    <div className="df-stack">
      <PageBreadcrumb pageTitle="Uploaded Milk Report" />
      <div className="df-stack">
        {/* <ComponentCard title="Excel Sheet View"> */}
        <ExcelSheetsDetailedList />
        {/* </ComponentCard> */}
      </div>
    </div>
  );
};

export default SupervisorExcelSheetView;
