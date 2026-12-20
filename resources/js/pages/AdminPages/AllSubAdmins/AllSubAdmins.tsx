import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import SubAdminList from "./SubAdminList";

const AllSubAdmins = () => {
  return (
    <div className="df-stack">
      <PageBreadcrumb pageTitle="All Sub Admin" />
      <div className="df-stack">
        {/* <ComponentCard title="Sub Admins"> */}
        <SubAdminList />
        {/* </ComponentCard> */}
      </div>
    </div>
  );
};

export default AllSubAdmins;
