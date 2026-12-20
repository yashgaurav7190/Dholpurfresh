import { DatePicker, Select2 } from "@/skote/form";

import { useState } from "react";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import ExcelSheetsDetailedList from "./ExcelSheetDetailedList";

// ---- NEW: Bulk Delete Modal state
type BulkDeleteState = {
  open: boolean;
  date: string; // "YYYY-MM-DD"
  shift: "" | "All" | "Morning" | "Evening";
  error: string;
  confirm: boolean;
  loading: boolean;
  success: string;
};

const SubAdminExcelSheetView = () => {
    // ---- New filters ----
    const [page, setPage] = useState(1);
    const [startDate, setStartDate] = useState<string>("");
    const [endDate, setEndDate] = useState<string>("");
    const [shiftFilter, setShiftFilter] = useState<"" | "All" | "Morning" | "Evening">("All");

      // NEW: Bulk Delete state
  const [bulkDelete, setBulkDelete] = useState<BulkDeleteState>({
    open: false,
    date: "",
    shift: "",
    error: "",
    confirm: false,
    loading: false,
    success: "",
  });

      // Bulk delete modal handlers
  const openBulkDeleteModal = () => {
    setBulkDelete({
      open: true,
      date: "",
      shift: "",
      error: "",
      confirm: false,
      loading: false,
      success: "",
    });
  };

  return (
    <>
      <PageBreadcrumb pageTitle="Uploaded Milk Report" />

      {/* Filters: date range + shift */}
      <div className="card">
        <div className="card-body">
          <div className="row g-3 align-items-end">
            <div className="col-md-3">
              <label className="form-label">Start Date</label>
              <DatePicker
                value={startDate}
                max={endDate || new Date().toISOString().slice(0, 10)}
                onChange={(v) => {
                  setStartDate(v);
                  setPage(1);
                }}
              />
            </div>
            <div className="col-md-3">
              <label className="form-label">End Date</label>
              <DatePicker
                value={endDate}
                min={startDate || undefined}
                max={new Date().toISOString().slice(0, 10)}
                onChange={(v) => {
                  setEndDate(v);
                  setPage(1);
                }}
              />
            </div>
            <div className="col-md-3">
              <label className="form-label">Shift</label>
              <Select2
                searchable={false}
                options={[
                  { value: "All", label: "All shifts" },
                  { value: "Morning", label: "Morning" },
                  { value: "Evening", label: "Evening" },
                ]}
                value={shiftFilter || "All"}
                onChange={(v) => {
                  setShiftFilter(v as typeof shiftFilter);
                  setPage(1);
                }}
              />
            </div>
            <div className="col-md-3 text-md-end">
              <button type="button" className="btn btn-danger waves-effect waves-light" onClick={openBulkDeleteModal}>
                <i className="bx bx-trash me-1" /> Bulk Delete
              </button>
            </div>
          </div>
        </div>
      </div>
      <div>
        <ExcelSheetsDetailedList


          startDate={startDate}
          setStartDate={setStartDate}
          endDate={endDate}
          setEndDate={setEndDate}
          shiftFilter={shiftFilter}
          setShiftFilter={setShiftFilter}
          openBulkDeleteModal={openBulkDeleteModal}
          page={page}
          setPage={setPage}
        bulkDelete={bulkDelete}
        setBulkDelete={setBulkDelete}

       
        BulkDeleteState={{
          open: bulkDelete.open,
          date: bulkDelete.date,
          shift: bulkDelete.shift,
          error: bulkDelete.error,
          confirm: bulkDelete.confirm,
          loading: bulkDelete.loading,
          success: bulkDelete.success,
        }}
        
        />
      </div>
    </>
  );
};

export default SubAdminExcelSheetView;
