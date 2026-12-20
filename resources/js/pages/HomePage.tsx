import { Link } from "react-router";
import PageMeta from "../components/common/PageMeta";

const panels = [
  { to: "/admin", title: "Admin", text: "Dashboards, Sub Admins, routes, assets and maintenance.", icon: "bx-shield-quarter", tone: "primary" },
  { to: "/sub-admin", title: "Sub Admin", text: "Vendors, supervisors, milk & sales reports and assets.", icon: "bx-user-pin", tone: "success" },
  // { to: "/supervisor", title: "Supervisor", text: "Vendors and reports on your assigned routes.", icon: "bx-user-check", tone: "info" },
];

const HomePage = () => {
  return (
    <>
      <PageMeta title="DholpurFresh | Dairy Management" description="Bhole Baba Milk Food Industries (Dholpur) dairy management system" />
      <div className="df-auth">
        <div className="container">
          <div className="text-center mb-5">
            <span className="df-auth-brand-sm mb-3">
              <i className="bx bx-droplet" />
            </span>
            <h1 className="display-6 fw-semibold">
              Welcome to <span className="text-primary">DholpurFresh</span>
            </h1>
            <p className="text-muted font-size-15 mb-0">
              Manage assets, track reports and streamline operations with secure role-based access.
              <br className="d-none d-md-block" />
              Choose your panel to sign in.
            </p>
          </div>

          <div className="row justify-content-center">
            {panels.map((p) => (
              <div className="col-md-6 col-lg-4 col-xl-3" key={p.to}>
                <Link to={p.to} className="card text-center df-stat-link text-body">
                  <div className="card-body p-4">
                    <div className="avatar-md mx-auto mb-3">
                      <span className={`avatar-title rounded-circle bg-${p.tone}-subtle text-${p.tone} font-size-24`}>
                        <i className={`bx ${p.icon}`} />
                      </span>
                    </div>
                    <h5 className="font-size-16 mb-1">{p.title} login</h5>
                    <p className="text-muted mb-3">{p.text}</p>
                    <span className={`btn btn-soft-${p.tone} btn-sm`}>
                      Sign in <i className="mdi mdi-arrow-right ms-1" />
                    </span>
                  </div>
                </Link>
              </div>
            ))}
          </div>

          <p className="text-center text-muted mt-4 mb-0">
            © {new Date().getFullYear()} Bhole Baba Milk Food Industries (Dholpur) Pvt Ltd ·{" "}
            <Link to="/privacy-policy" className="text-muted text-decoration-underline">
              Privacy policy
            </Link>
          </p>
        </div>
      </div>
    </>
  );
};

export default HomePage;
