import { useState } from "react";
import { FormField, IconInput, MaxLengthInput, Select2 } from "@/skote/form";
import PhoneInput from "../../../components/form/group-input/PhoneInput";
import Alert from "../../../components/ui/alert/Alert";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import api from "@/lib/api";
import UserImportCard from "@/skote/UserImportCard";
import { SubAdminPicker, subAdminEmailColumn, useTeamOnboarding, type TeamArea } from "@/skote/TeamOnboarding";

const countries = [
  { code: "IN", label: "+91" },
  { code: "US", label: "+1" },
  { code: "GB", label: "+44" },
  { code: "CA", label: "+1" },
  { code: "AU", label: "+61" },
];

// Define the type for the error state to ensure variant is one of the allowed types
interface AlertState {
  isEnable: boolean;
  variant: "success" | "error" | "warning" | "info";
  title: string;
  message: string;
}

/** Used in the Sub Admin area (own team) and the Admin area (for a chosen Sub Admin). */
const OnboardVendor = ({ area = "sub-admin" }: { area?: TeamArea }) => {
  const team = useTeamOnboarding(area);
  const [subAdminId, setSubAdminId] = useState("");
  const [importSubAdminId, setImportSubAdminId] = useState("");
  const [vendorCode, setVendorCode] = useState<string | undefined>(undefined);

  const [email, setEmail] = useState<string | undefined>(undefined);
  const [phoneNo, setPhoneNo] = useState<string | undefined>(undefined);
  const [name, setName] = useState<string | undefined>(undefined);

  const [addressLine, setAddressLine] = useState<string | undefined>(undefined);
  const [city, setCity] = useState<string | undefined>(undefined);
  const [state, setState] = useState<string | undefined>(undefined);
  const [pinCode, setPinCode] = useState<string | undefined>(undefined);
  // Store route as string temporarily for the select value, but allow string | number
  const [route, setRoute] = useState<string | number | undefined>(undefined);

  // Sub Admin -> Supervisor -> Vendor: pick the supervisor, then one of their routes.
  const [supervisorId, setSupervisorId] = useState("");
  const supervisors = team.isAdmin ? team.supervisors.filter((s) => String(s.onboardedBy) === subAdminId) : team.supervisors;
  const routesOptions = supervisors.find((s) => String(s._id) === supervisorId)?.supervisorRoutes ?? [];
  const loadingRoutes = team.loading;

  const [alert, setAlert] = useState<AlertState>({
    isEnable: false,
    variant: "info",
    title: "",
    message: "",
  });


  const handlePhoneNumberChange = (phoneNumber: string) => {
    setPhoneNo(phoneNumber);
  };

  const handleOnboardVendor = async () => {
    setAlert({
      isEnable: false,
      variant: "info",
      title: "",
      message: "",
    });

    if (team.isAdmin && !subAdminId) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Sub Admin",
        message: "Please choose the Sub Admin this vendor belongs to.",
      });
      return;
    }

    if (!supervisorId) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Supervisor",
        message: "Please choose the supervisor this vendor is under.",
      });
      return;
    }

    if (!vendorCode) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Vendor Code",
        message: "Please enter the Vendor Code.",
      });
      return;
    }

    const vendorCodeRegex = /^\d{6}$/;
    if (!vendorCodeRegex.test(vendorCode)) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Invalid Vendor Code",
        message: "Please enter a valid 6-digit Vendor Code.",
      });
      return;
    }

    if (!name) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Name",
        message: "Please enter the Vendor's name.",
      });
      return;
    }

    if (!email) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Email",
        message: "Please enter the Vendor's email.",
      });
      return;
    }

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(email)) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Invalid Email",
        message: "Please enter a valid email address.",
      });
      return;
    }

    if (!phoneNo) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Phone Number",
        message: "Please enter the Vendor's phone number.",
      });
      return;
    }

    if (phoneNo.length !== 13) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Invalid Phone Number",
        message:
          "Phone number must be 10 digits long (excluding country code, e.g., +91XXXXXXXXXX).",
      });
      return;
    }

    if (!addressLine) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Address Line",
        message: "Please enter the Vendor's address line.",
      });
      return;
    }

    if (!city) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing City",
        message: "Please enter the Vendor's city.",
      });
      return;
    }

    if (!state) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing State",
        message: "Please enter the Vendor's state.",
      });
      return;
    }

    if (!pinCode) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Pin Code",
        message: "Please enter the Vendor's pin code.",
      });
      return;
    }

    const pinCodeRegex = /^\d{6}$/;
    if (!pinCodeRegex.test(pinCode)) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Invalid Pin Code",
        message: "Please enter a valid 6-digit pin code.",
      });
      return;
    }

    // Route field validation (must select a route from the dropdown)
    if (
      route === undefined ||
      route === "" ||
      // If route is number, fine. If string check if not empty string.
      (typeof route === "string" && route.trim() === "")
    ) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Route",
        message: "Please select the Vendor's route.",
      });
      return;
    }

    // No need to coerce to number, but if it's a string and can be represented as a number, keep it as string. Let backend handle either.
    let routeValue: string | number;
    if (typeof route === "string" && !isNaN(Number(route))) {
      // If the user selected a route that is "123", let it be as string or number as the backend accepts both
      routeValue = route;
    } else {
      routeValue = route;
    }

    try {

      const response = await api.post(
        `${team.base}/onboard-vendor`,
        {
          vendorId: vendorCode, // backend expects vendorId
          name,
          email,
          phoneNumber: phoneNo,
          addressLine,
          city,
          state,
          pincode: pinCode,
          // Pass route as string or number
          route: routeValue,
          assignedSupervisorId: Number(supervisorId),
          ...(team.isAdmin ? { subAdminId: Number(subAdminId) } : {}),
        },
        {
          headers: {
            "Content-Type": "application/json",
          },
        }
      );

      if (response.status === 201) {
        setAlert({
          isEnable: true,
          variant: "success",
          title: "Success",
          message: response.data.message || "Vendor onboarded successfully!",
        });

        // Optionally clear form after success
        setVendorCode("");
        setName("");
        setEmail("");
        setPhoneNo("");
        setAddressLine("");
        setCity("");
        setState("");
        setPinCode("");
        setRoute("");
      }
    } catch (error: any) {
      let message =
        error.response?.data?.message ||
        error.message ||
        "An error occurred while onboarding the vendor.";
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Onboarding Failed",
        message,
      });
    }
  };

  return (
    <>
      <PageBreadcrumb pageTitle="Onboard Vendor" />
      <div className="row">
        <div className="col-12">
          <div className="card">
            <div className="card-body">
              <h4 className="card-title">Vendor details</h4>
              <p className="card-title-desc">The vendor code is the 6-digit VLC code used on milk and sales reports.</p>

              {alert.isEnable && (
                <div className="mb-3">
                  <Alert variant={alert.variant as any} title={alert.title} message={alert.message} />
                </div>
              )}

              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  handleOnboardVendor();
                }}
              >
                {team.isAdmin && (
                  <div className="row">
                    <div className="col-md-6">
                      <SubAdminPicker team={team} id="v-sub-admin" value={subAdminId}
                        onChange={(value) => {
                          setSubAdminId(value);
                          setSupervisorId("");
                          setRoute("");
                        }}
                      />
                    </div>
                  </div>
                )}
                <h5 className="font-size-14 mb-3">
                  <i className="mdi mdi-store-outline me-1" /> Vendor
                </h5>
                <div className="row">
                  <div className="col-md-6">
                    <FormField label="Vendor Code" htmlFor="v-code" required hint="Exactly 6 digits.">
                      <IconInput
                        id="v-code"
                        icon="bx-barcode"
                        inputMode="numeric"
                        maxLength={6}
                        placeholder="e.g. 123456"
                        value={vendorCode ?? ""}
                        onChange={(e) => setVendorCode(e.target.value.replace(/\D/g, ""))}
                      />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Name" htmlFor="v-name" required>
                      <IconInput id="v-name" icon="bx-user" placeholder="John Doe" maxLength={80} value={name ?? ""} onChange={(e) => setName(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Email" htmlFor="v-email" required>
                      <IconInput id="v-email" icon="bx-envelope" type="email" placeholder="name@example.com" value={email ?? ""} onChange={(e) => setEmail(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Phone" required hint="10-digit mobile number.">
                      <PhoneInput selectPosition="start" countries={countries} onChange={handlePhoneNumberChange} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField
                      label="Supervisor"
                      htmlFor="v-supervisor"
                      required
                      hint={
                        loadingRoutes
                          ? "Loading supervisors…"
                          : team.isAdmin && !subAdminId
                            ? "Choose the Sub Admin first."
                            : supervisors.length
                              ? "The vendor is added under this supervisor."
                              : "This Sub Admin has no active supervisor yet. Onboard a supervisor first."
                      }
                    >
                      <Select2
                        id="v-supervisor"
                        options={supervisors.map((s) => ({ value: String(s._id), label: `${s.name} (${s.supervisorId})` }))}
                        value={supervisorId}
                        onChange={(value) => {
                          setSupervisorId(value);
                          setRoute("");
                        }}
                        placeholder="Select a supervisor"
                        disabled={loadingRoutes || supervisors.length === 0}
                      />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Route" required hint={supervisorId ? "Routes of the chosen supervisor." : "Choose the supervisor first."}>
                      <Select2
                        options={routesOptions.map((r) => ({ value: String(r), label: `Route ${r}` }))}
                        value={route === undefined ? "" : String(route)}
                        onChange={(val) => setRoute(val)}
                        placeholder="Select a route"
                        disabled={!supervisorId}
                      />
                    </FormField>
                  </div>
                </div>

                <h5 className="font-size-14 mb-3 mt-2">
                  <i className="mdi mdi-map-marker-outline me-1" /> Address
                </h5>
                <div className="row">
                  <div className="col-md-12">
                    <FormField label="Address Line" htmlFor="v-address" required>
                      <MaxLengthInput id="v-address" maxLength={190} threshold={20} placeholder="Village / street" value={addressLine ?? ""} onChange={(e) => setAddressLine(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="City" htmlFor="v-city" required>
                      <input id="v-city" className="form-control" placeholder="Dholpur" value={city ?? ""} onChange={(e) => setCity(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="State" htmlFor="v-state" required>
                      <input id="v-state" className="form-control" placeholder="Rajasthan" value={state ?? ""} onChange={(e) => setState(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="Pin Code" htmlFor="v-pin" required>
                      <input id="v-pin" className="form-control" inputMode="numeric" maxLength={6} placeholder="328001" value={pinCode ?? ""} onChange={(e) => setPinCode(e.target.value.replace(/\D/g, ""))} />
                    </FormField>
                  </div>
                </div>

                <div className="d-flex justify-content-end mt-2">
                  <button type="submit" className="btn btn-primary waves-effect waves-light">
                    <i className="bx bx-store me-1" /> Onboard Vendor
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>

      <div className="row">
        <div className="col-12">
          <UserImportCard
            entity="vendors"
            endpoint={`${team.base}/import-vendors`}
            extraData={team.isAdmin ? { subAdminId: importSubAdminId } : undefined}
            codeLabel="Vendor ID"
            columns={[
              { header: "Vendor ID", required: true, example: "123456", hint: "Required, 6-digit VLC code, unique" },
              { header: "Name", required: true, example: "Sangeeta Devi" },
              { header: "Email", required: true, example: "vendor@example.com", hint: "Required, unique" },
              { header: "Phone Number", required: true, example: "9876543210", hint: "Required, 10 digits (optionally +91 first)" },
              { header: "Supervisor ID", required: true, example: "654321", hint: "Required, the supervisor this vendor is under" },
              { header: "Route", required: true, example: "7", hint: "Required, one of that supervisor's routes" },
              { header: "Address Line", required: true, example: "Main Road" },
              { header: "City", required: true, example: "Dholpur" },
              { header: "State", required: true, example: "Rajasthan" },
              { header: "Pincode", required: true, example: "328001", hint: "Required, 6 digits" },
              ...(team.isAdmin
                ? [{ ...subAdminEmailColumn, hint: "Optional, checks that the supervisor belongs to this Sub Admin" }]
                : []),
            ]}
          >
            <SubAdminPicker
              team={team}
              id="v-import-sub-admin"
              value={importSubAdminId}
              onChange={setImportSubAdminId}
              required={false}
              hint="Optional. When blank, each vendor goes to the Sub Admin of its supervisor."
            />
          </UserImportCard>
        </div>
      </div>
    </>
  );
};

export default OnboardVendor;
