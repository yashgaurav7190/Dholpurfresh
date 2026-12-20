import PageMeta from "../../../components/common/PageMeta";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import HistoryTable from "@/skote/HistoryTable";

export default function AdminHistory() {
  return (
    <>
      <PageMeta title="System Activity History | DholpurFresh" description="Activity history" />
      <PageBreadcrumb pageTitle="System Activity History" />
      <div className="card">
        <div className="card-body">
          <HistoryTable endpoint="/api/admin/history" tableId="admin-history" />
        </div>
      </div>
    </>
  );
}
