import { Link } from "react-router";
import PageMeta from "../../../components/common/PageMeta";

/** Skote pages-404. */
export default function NotFound() {
  return (
    <>
      <PageMeta title="Page not found | DholpurFresh" description="The page you are looking for does not exist." />
      <div className="account-pages my-5 pt-5">
        <div className="container">
          <div className="row">
            <div className="col-lg-12">
              <div className="text-center mb-5">
                <h1 className="display-2 fw-medium">
                  4<i className="bx bx-buoy bx-spin text-primary display-3" />4
                </h1>
                <h4 className="text-uppercase">Sorry, page not found</h4>
                <div className="mt-5 text-center">
                  <Link className="btn btn-primary" to="/">
                    Back to Home
                  </Link>
                </div>
              </div>
            </div>
          </div>
          <div className="row justify-content-center">
            <div className="col-md-8 col-xl-6">
              <img src="/skote/images/error-img.png" alt="" className="img-fluid" />
            </div>
          </div>
        </div>
      </div>
    </>
  );
}
