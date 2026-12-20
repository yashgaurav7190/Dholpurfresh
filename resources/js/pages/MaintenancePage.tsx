import React from "react";
import { Link } from "react-router";
import PageMeta from "../components/common/PageMeta";

/** Skote pages-maintenance. */
const MaintenancePage: React.FC = () => {
  return (
    <>
      <PageMeta title="Under maintenance | DholpurFresh" description="DholpurFresh is undergoing scheduled maintenance." />
      <section className="my-5 pt-sm-5">
        <div className="container">
          <div className="row">
            <div className="col-12 text-center">
              <div className="home-wrapper">
                <div className="mb-5">
                  <span className="df-auth-brand-sm">
                    <i className="bx bx-droplet" />
                  </span>
                </div>

                <div className="row justify-content-center">
                  <div className="col-sm-4">
                    <div className="maintenance-img">
                      <img src="/skote/images/maintenance.svg" alt="" className="img-fluid mx-auto d-block" />
                    </div>
                  </div>
                </div>
                <h3 className="mt-5">We're under maintenance</h3>
                <p>Our software is undergoing scheduled maintenance to serve you better. Please check back later.</p>

                <div className="row justify-content-center">
                  <div className="col-md-4">
                    <div className="card mt-4 maintenance-box">
                      <div className="card-body">
                        <i className="bx bx-broadcast mb-4 h1 text-primary" />
                        <h5 className="font-size-15 text-uppercase">Why is the site down?</h5>
                        <p className="text-muted mb-0">The administrator has switched on maintenance mode while updates are applied.</p>
                      </div>
                    </div>
                  </div>
                  <div className="col-md-4">
                    <div className="card mt-4 maintenance-box">
                      <div className="card-body">
                        <i className="bx bx-time-five mb-4 h1 text-primary" />
                        <h5 className="font-size-15 text-uppercase">What is the downtime?</h5>
                        <p className="text-muted mb-0">Usually only a short while. You can sign in again as soon as it is switched off.</p>
                      </div>
                    </div>
                  </div>
                </div>

                <Link to="/" className="btn btn-primary mt-4">
                  Back to Home
                </Link>
              </div>
            </div>
          </div>
        </div>
      </section>
    </>
  );
};

export default MaintenancePage;
