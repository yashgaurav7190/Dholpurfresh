import { useState } from "react";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import { DatePicker } from "@/skote/form";
import UploadedSalesDataTable from "./UploadedSalesDataTable";

const SubAdminSalesSheetView = () => {
  const [startDate, setStartDate] = useState<string>("");
  const [endDate, setEndDate] = useState<string>("");
  const today = new Date().toISOString().slice(0, 10);

  return (
    <>
      <PageBreadcrumb pageTitle="Uploaded Sales Report" />

      {/* Date range filter */}
      <div className="card">
        <div className="card-body">
          <div className="row g-3 align-items-end">
            <div className="col-md-4">
              <label className="form-label">Start Date</label>
              <DatePicker value={startDate} max={endDate || today} onChange={setStartDate} />
            </div>
            <div className="col-md-4">
              <label className="form-label">End Date</label>
              <DatePicker value={endDate} min={startDate || undefined} max={today} onChange={setEndDate} />
            </div>
            <div className="col-md-4 text-md-end">
              {(startDate || endDate) && (
                <button
                  type="button"
                  className="btn btn-light"
                  onClick={() => {
                    setStartDate("");
                    setEndDate("");
                  }}
                >
                  <i className="bx bx-reset me-1" /> Clear dates
                </button>
              )}
            </div>
          </div>
        </div>
      </div>

      <UploadedSalesDataTable startDate={startDate} endDate={endDate} />
    </>
  );
};

export default SubAdminSalesSheetView;
