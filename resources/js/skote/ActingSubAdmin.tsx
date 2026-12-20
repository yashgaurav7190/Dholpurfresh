import { Fragment, useEffect, useState, type ReactNode } from "react";
import api, { apiErrorMessage, getActingSubAdmin, setActingSubAdmin } from "@/lib/api";
import { Select2 } from "./form";

/**
 * Admin area: runs a Sub Admin page for the Sub Admin chosen at the top. The
 * API client sends the choice as X-Sub-Admin-Id with every /api/sub-admin
 * call. `required` pages (uploads, inventory, timetable) need a choice; lists
 * show every Sub Admin when none is chosen.
 */
export default function ActingSubAdmin({ required = false, children }: { required?: boolean; children: ReactNode }) {
  const [subAdmins, setSubAdmins] = useState<{ _id: number; name: string; email: string; disabled?: boolean }[] | null>(null);
  const [selected, setSelected] = useState(getActingSubAdmin);
  const [error, setError] = useState("");

  const choose = (id: string) => {
    setActingSubAdmin(id);
    setSelected(id);
  };

  useEffect(() => {
    api
      .get("/api/admin/get-all-sub-admins")
      .then((res) => {
        const list = res.data.subadmins ?? [];
        setSubAdmins(list);
        // Forget a remembered Sub Admin who has been deleted since.
        if (!list.some((s: { _id: number }) => String(s._id) === getActingSubAdmin())) choose("");
      })
      .catch((err) => setError(apiErrorMessage(err, "Could not load the Sub Admins.")));
  }, []);

  const options = (subAdmins ?? []).map((s) => ({ value: String(s._id), label: `${s.name} (${s.email})${s.disabled ? " – disabled" : ""}` }));

  return (
    <>
      <div className="card">
        <div className="card-body">
          <div className="row g-2 align-items-center">
            <div className="col-md-auto">
              <label className="form-label mb-0" htmlFor="acting-sub-admin">
                <i className="bx bx-user-pin me-1" />
                Sub Admin
              </label>
            </div>
            <div className="col-md-6 col-xl-4">
              <Select2
                id="acting-sub-admin"
                options={required ? options : [{ value: "", label: "All Sub Admins" }, ...options]}
                value={selected}
                onChange={choose}
                placeholder={required ? "Select a Sub Admin" : "All Sub Admins"}
              />
            </div>
          </div>
          {error && <div className="alert alert-danger mt-3 mb-0">{error}</div>}
        </div>
      </div>
      {required && !selected ? (
        <div className="card">
          <div className="card-body text-center text-muted df-empty">
            <i className="bx bx-user-pin display-6 d-block mb-2" />
            Choose the Sub Admin you want to work for.
          </div>
        </div>
      ) : (
        subAdmins && <Fragment key={selected || "all"}>{children}</Fragment>
      )}
    </>
  );
}
