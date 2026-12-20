
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";

import SupervisorsList from "./SupervisorsList";

const AllSupervisors = () => {
  return (
    <div className="df-stack">
      <PageBreadcrumb pageTitle="Onboarded Supervisors" />
      <div className="df-stack">
        {/* <ComponentCard title="Sub Admins"> */}
        <SupervisorsList />
        {/* </ComponentCard> */}
      </div>
    </div>
  );
};

export default AllSupervisors;
