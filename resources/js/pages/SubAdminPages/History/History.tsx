import PageMeta from "../../../components/common/PageMeta";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import HistoryTable from "@/skote/HistoryTable";

export default function SubAdminHistory() {
  return (
    <>
      <PageMeta title="Activity History | DholpurFresh" description="Activity history" />
      <PageBreadcrumb pageTitle="Activity History" />
      <div className="card">
        <div className="card-body">
          <HistoryTable endpoint="/api/sub-admin/history" tableId="sub-admin-history" />
        </div>
      </div>
    </>
  );
}
