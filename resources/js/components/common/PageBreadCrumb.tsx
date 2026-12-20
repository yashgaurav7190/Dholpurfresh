import { Link, useLocation } from "react-router";

interface BreadcrumbProps {
  pageTitle: string;
}

const AREA_HOME: { prefix: string; label: string; path: string }[] = [
  { prefix: "/sub-admin", label: "Sub Admin", path: "/sub-admin" },
  { prefix: "/supervisor", label: "Supervisor", path: "/supervisor" },
  { prefix: "/admin", label: "Admin", path: "/admin" },
];

/** Skote page title bar: heading on the left, breadcrumb on the right. */
const PageBreadcrumb: React.FC<BreadcrumbProps> = ({ pageTitle }) => {
  const { pathname } = useLocation();
  const home = AREA_HOME.find((a) => pathname.startsWith(a.prefix)) ?? { label: "Home", path: "/" };

  return (
    <div className="row df-page-title">
      <div className="col-12">
        <div className="page-title-box d-sm-flex align-items-center justify-content-between">
          <h4 className="mb-sm-0 font-size-18">{pageTitle}</h4>
          <div className="page-title-right">
            <ol className="breadcrumb m-0">
              <li className="breadcrumb-item">
                <Link to={home.path}>{home.label}</Link>
              </li>
              <li className="breadcrumb-item active">{pageTitle}</li>
            </ol>
          </div>
        </div>
      </div>
    </div>
  );
};

export default PageBreadcrumb;
