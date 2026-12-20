
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";

import SubAdminList from "./VendorsList";

const AllVendors = () => {
  return (
    <div className="df-stack">
      <PageBreadcrumb pageTitle="Onboarded Vendors" />
      <div className="df-stack">
        {/* <ComponentCard title="Sub Admins"> */}
        <SubAdminList />
        {/* </ComponentCard> */}
      </div>
    </div>
  );
};

export default AllVendors;
