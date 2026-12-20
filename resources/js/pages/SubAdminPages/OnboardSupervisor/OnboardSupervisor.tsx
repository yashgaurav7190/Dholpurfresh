import { useMemo, useState } from "react";
import PhoneInput from "../../../components/form/group-input/PhoneInput";
import Alert from "../../../components/ui/alert/Alert";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import api from "@/lib/api";
import UserImportCard from "@/skote/UserImportCard";
import { SubAdminPicker, subAdminEmailColumn, useTeamOnboarding, type TeamArea } from "@/skote/TeamOnboarding";
import { FormField, IconInput, MaxLengthInput, Select2 } from "@/skote/form";

interface MultiSelectOption {
  label: string;
  value: number | string;
}

interface MultiSelectProps {
  options: MultiSelectOption[];
  value: (number | string)[];
  onChange: (val: (number | string)[]) => void;
  placeholder?: string;
}

// Route picker: Select2 (multiple). Keeps each option's original type
// (number or string), as the API expects.
const MultiSelect = ({ options, value, onChange, placeholder = "Select..." }: MultiSelectProps) => (
  <Select2
    multiple
    options={options.map((o) => ({ value: String(o.value), label: o.label }))}
    value={value.map(String)}
    placeholder={placeholder}
    noResultsText="No routes available"
    onChange={(selected) => onChange(selected.map((v) => options.find((o) => String(o.value) === v)?.value ?? v))}
  />
);

const countries = [
  { code: "IN", label: "+91" },
  { code: "US", label: "+1" },
  { code: "GB", label: "+44" },
  { code: "CA", label: "+1" },
  { code: "AU", label: "+61" },
];

interface AlertState {
  isEnable: boolean;
  variant: "success" | "error" | "warning" | "info";
  title: string;
  message: string;
}

/** Used in the Sub Admin area (own team) and the Admin area (for a chosen Sub Admin). */
const OnboardSupervisor = ({ area = "sub-admin" }: { area?: TeamArea }) => {
  const team = useTeamOnboarding(area);
  const [subAdminId, setSubAdminId] = useState("");
  const [importSubAdminId, setImportSubAdminId] = useState("");
  const [supervisorCode, setsupervisorCode] = useState<string | undefined>(
    undefined
  );

  const [email, setEmail] = useState<string | undefined>(undefined);
  const [phoneNo, setPhoneNo] = useState<string | undefined>(undefined);
  const [name, setName] = useState<string | undefined>(undefined);
  const [addressLine, setAddressLine] = useState<string | undefined>(undefined);
  const [city, setCity] = useState<string | undefined>(undefined);
  const [state, setState] = useState<string | undefined>(undefined);
  const [pinCode, setPinCode] = useState<string | undefined>(undefined);

  // Route is now an array of number or string
  const [routes, setRoutes] = useState<(number | string)[]>([]);
  const routesOptions = useMemo(
    () => team.routes.map((r) => ({ value: r.route, label: `Route ${r.route}` })),
    [team.routes],
  );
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

  // Accept and set routes as (number | string)[]
  const handleRoutesChange = (selected: (string | number)[]) => {
    setRoutes(selected);
  };

  const handleOnboardSupervisor = async () => {
    if (team.isAdmin && !subAdminId) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Sub Admin",
        message: "Please choose the Sub Admin this supervisor belongs to.",
      });
      return;
    }

    setAlert({
      isEnable: false,
      variant: "info",
      title: "",
      message: "",
    });

    // Supervisor Code validation
    if (!supervisorCode) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Supervisor Code",
        message: "Please enter the Supervisor Code.",
      });
      return;
    }

    const supervisorCodeRegex = /^\d{6}$/;
    if (!supervisorCodeRegex.test(supervisorCode)) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Invalid Supervisor Code",
        message: "Please enter a valid 6-digit Supervisor Code.",
      });
      return;
    }

    if (!name) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Name",
        message: "Please enter the Supervisor's name.",
      });
      return;
    }

    if (!email) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Email",
        message: "Please enter the Supervisor's email.",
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
        message: "Please enter the Supervisor's phone number.",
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
        message: "Please enter the Supervisor's address line.",
      });
      return;
    }

    if (!city) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing City",
        message: "Please enter the Supervisor's city.",
      });
      return;
    }

    if (!state) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing State",
        message: "Please enter the Supervisor's state.",
      });
      return;
    }

    if (!pinCode) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Pin Code",
        message: "Please enter the Supervisor's pin code.",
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

    // All validations pass
    try {

      const response = await api.post(
        `${team.base}/onboard-supervisor`,
        {
          supervisorId: supervisorCode,
          name,
          email,
          phoneNumber: phoneNo,
          addressLine,
          city,
          state,
          pincode: pinCode,
          routes, // Now an array of number | string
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
          message:
            response.data.message || "Supervisor onboarded successfully!",
        });

        setsupervisorCode("");
        setName("");
        setEmail("");
        setPhoneNo("");
        setAddressLine("");
        setCity("");
        setState("");
        setPinCode("");
        setRoutes([]); // Clear multi-select
      }
    } catch (error: any) {
      console.error("Error onboarding Supervisor:", error);

      let message =
        error.response?.data?.message ||
        error.message ||
        "An error occurred while onboarding the Supervisor.";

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
      <PageBreadcrumb pageTitle="Onboard Supervisor" />
      <div className="row">
        <div className="col-12">
          <div className="card">
            <div className="card-body">
              <h4 className="card-title">Supervisor details</h4>
              <p className="card-title-desc">Supervisors see the vendors on the routes you assign here.</p>

              {alert.isEnable && (
                <div className="mb-3">
                  <Alert variant={alert.variant as any} title={alert.title} message={alert.message} />
                </div>
              )}

              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  handleOnboardSupervisor();
                }}
              >
                {team.isAdmin && (
                  <div className="row">
                    <div className="col-md-6">
                      <SubAdminPicker team={team} id="s-sub-admin" value={subAdminId} onChange={setSubAdminId} />
                    </div>
                  </div>
                )}
                <h5 className="font-size-14 mb-3">
                  <i className="mdi mdi-account-tie-outline me-1" /> Supervisor
                </h5>
                <div className="row">
                  <div className="col-md-6">
                    <FormField label="Supervisor Code" htmlFor="s-code" required hint="Exactly 6 digits.">
                      <IconInput
                        id="s-code"
                        icon="bx-id-card"
                        inputMode="numeric"
                        maxLength={6}
                        placeholder="e.g. 123456"
                        value={supervisorCode ?? ""}
                        onChange={(e) => setsupervisorCode(e.target.value.replace(/\D/g, ""))}
                      />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Name" htmlFor="s-name" required>
                      <IconInput id="s-name" icon="bx-user" placeholder="John Doe" maxLength={80} value={name ?? ""} onChange={(e) => setName(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Email" htmlFor="s-email" required>
                      <IconInput id="s-email" icon="bx-envelope" type="email" placeholder="name@example.com" value={email ?? ""} onChange={(e) => setEmail(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Phone" required hint="10-digit mobile number.">
                      <PhoneInput selectPosition="start" countries={countries} onChange={handlePhoneNumberChange} />
                    </FormField>
                  </div>
                  <div className="col-md-12">
                    <FormField label="Routes" required hint={loadingRoutes ? "Loading routes…" : "Type to search; pick one or more routes."}>
                      <MultiSelect options={routesOptions} value={routes} onChange={handleRoutesChange} placeholder="Select route(s)..." />
                    </FormField>
                  </div>
                </div>

                <h5 className="font-size-14 mb-3 mt-2">
                  <i className="mdi mdi-map-marker-outline me-1" /> Address
                </h5>
                <div className="row">
                  <div className="col-md-12">
                    <FormField label="Address Line" htmlFor="s-address" required>
                      <MaxLengthInput id="s-address" maxLength={190} threshold={20} placeholder="Village / street" value={addressLine ?? ""} onChange={(e) => setAddressLine(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="City" htmlFor="s-city" required>
                      <input id="s-city" className="form-control" placeholder="Dholpur" value={city ?? ""} onChange={(e) => setCity(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="State" htmlFor="s-state" required>
                      <input id="s-state" className="form-control" placeholder="Rajasthan" value={state ?? ""} onChange={(e) => setState(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="Pin Code" htmlFor="s-pin" required>
                      <input id="s-pin" className="form-control" inputMode="numeric" maxLength={6} placeholder="328001" value={pinCode ?? ""} onChange={(e) => setPinCode(e.target.value.replace(/\D/g, ""))} />
                    </FormField>
                  </div>
                </div>

                <div className="d-flex justify-content-end mt-2">
                  <button type="submit" className="btn btn-primary waves-effect waves-light">
                    <i className="bx bx-user-plus me-1" /> Onboard Supervisor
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
            entity="supervisors"
            endpoint={`${team.base}/import-supervisors`}
            extraData={team.isAdmin ? { subAdminId: importSubAdminId } : undefined}
            codeLabel="Supervisor ID"
            columns={[
              { header: "Supervisor ID", required: true, example: "654321", hint: "Required, 6 digits, unique" },
              { header: "Name", required: true, example: "Mohan Lal" },
              { header: "Email", required: true, example: "supervisor@example.com", hint: "Required, unique" },
              { header: "Phone Number", required: true, example: "9876543210", hint: "Required, 10 digits (optionally +91 first)" },
              { header: "Routes", example: "7, LAKHANA", hint: "Optional, several routes separated by commas" },
              { header: "Address Line", required: true, example: "Main Road" },
              { header: "City", required: true, example: "Dholpur" },
              { header: "State", required: true, example: "Rajasthan" },
              { header: "Pincode", required: true, example: "328001", hint: "Required, 6 digits" },
              ...(team.isAdmin ? [subAdminEmailColumn] : []),
            ]}
          >
            <SubAdminPicker
              team={team}
              id="s-import-sub-admin"
              value={importSubAdminId}
              onChange={setImportSubAdminId}
              required={false}
              hint="Default owner for every row; a Sub Admin Email column overrides it per row."
            />
          </UserImportCard>
        </div>
      </div>
    </>
  );
};

export default OnboardSupervisor;
