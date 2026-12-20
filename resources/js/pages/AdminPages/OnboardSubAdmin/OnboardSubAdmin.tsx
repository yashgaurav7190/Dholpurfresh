import { useState } from "react";
import { FormField, IconInput, MaxLengthInput } from "@/skote/form";
import PhoneInput from "../../../components/form/group-input/PhoneInput";
import Alert from "../../../components/ui/alert/Alert";
import PageBreadcrumb from "../../../components/common/PageBreadCrumb";
import api from "@/lib/api";
import UserImportCard from "@/skote/UserImportCard";
import ZonePicker from "@/skote/ZonePicker";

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

const OnboardSubAdmin = () => {
  const [nickName, setNickName] = useState<string | undefined>(undefined);
  const [email, setEmail] = useState<string | undefined>(undefined);
  const [phoneNo, setPhoneNo] = useState<string | undefined>(undefined);
  const [name, setName] = useState<string | undefined>(undefined);
  // New state variables for address fields
  const [addressLine, setAddressLine] = useState<string | undefined>(undefined);
  const [city, setCity] = useState<string | undefined>(undefined);
  const [state, setState] = useState<string | undefined>(undefined);
  const [pinCode, setPinCode] = useState<string | undefined>(undefined);
  const [zoneIds, setZoneIds] = useState<string[]>([]);

  const [alert, setAlert] = useState<AlertState>({
    isEnable: false, // Initially disabled, only show when an alert occurs
    variant: "info", // Default variant, will be overridden on alert
    title: "",
    message: "",
  });

  const handlePhoneNumberChange = (phoneNumber: string) => {
    console.log("Updated phone number:", phoneNumber);
    setPhoneNo(phoneNumber);
  };

  const handleOnboardVendor = async () => {
    // Clear any previous alert messages at the start of a new submission attempt
    setAlert({
      isEnable: false,
      variant: "info",
      title: "",
      message: "",
    });

    // Vendor Code validation
    if (!nickName) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Nick Name",
        message: "Please enter the Nick Name.",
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

    // Basic email validation regex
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

    // Assuming phoneNo includes country code and is 13 chars long, e.g., +911234567890
    // This validation might need adjustment based on the PhoneInput component's output format
    // For now, keeping the existing logic.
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

    // Address field validations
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

    // Validate zone
    if (zoneIds.length === 0) {
      setAlert({
        isEnable: true,
        variant: "error",
        title: "Missing Zone",
        message: "Please choose at least one zone.",
      });
      return;
    }

    // Basic pin code validation (e.g., 6 digits for India, adjust as needed)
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

    // If all validations pass

    console.log("NickName:", nickName);
    console.log("Name:", name);
    console.log("Email:", email);
    console.log("Phone No:", phoneNo);
    console.log("Address Line:", addressLine);
    console.log("City:", city);
    console.log("State:", state);
    console.log("Pin Code:", pinCode);

    try {

      const response = await api.post(
        `/api/admin/onboard-sub-admin`,
        {
          nickName: nickName, // backend expects vendorId, not nickName
          name,
          email,
          phoneNumber: phoneNo, // backend expects phoneNumber
          addressLine,
          city,
          state,
          pincode: pinCode, // backend expects pincode, not pinCode
          zoneIds: zoneIds.map(Number),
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
        setNickName("");
        setName("");
        setEmail("");
        setPhoneNo("");
        setAddressLine("");
        setCity("");
        setState("");
        setPinCode("");
        setZoneIds([]);
      }
    } catch (error: any) {
      console.error("Error onboarding vendor:", error);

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
      <PageBreadcrumb pageTitle="Onboard Sub Admin" />
      <div className="row">
        <div className="col-12">
          <div className="card">
            <div className="card-body">
              <h4 className="card-title">Sub Admin details</h4>
              <p className="card-title-desc">The new Sub Admin signs in with a one-time code sent to this email.</p>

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
                <h5 className="font-size-14 mb-3">
                  <i className="mdi mdi-account-circle-outline me-1" /> Account
                </h5>
                <div className="row">
                  <div className="col-md-6">
                    <FormField label="Name" htmlFor="sa-name" required>
                      <IconInput id="sa-name" icon="bx-user" placeholder="John Doe" value={name ?? ""} onChange={(e) => setName(e.target.value)} maxLength={80} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Nick Name" htmlFor="sa-nick" required hint="Short name shown in lists.">
                      <MaxLengthInput id="sa-nick" maxLength={30} threshold={10} placeholder="e.g. Sub Admin A" value={nickName ?? ""} onChange={(e) => setNickName(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Email" htmlFor="sa-email" required>
                      <IconInput id="sa-email" icon="bx-envelope" type="email" placeholder="name@example.com" value={email ?? ""} onChange={(e) => setEmail(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <FormField label="Phone" required hint="10-digit mobile number.">
                      <PhoneInput selectPosition="start" countries={countries} onChange={handlePhoneNumberChange} />
                    </FormField>
                  </div>
                  <div className="col-md-6">
                    <ZonePicker id="sa-zone" value={zoneIds} onChange={setZoneIds} />
                  </div>
                </div>

                <h5 className="font-size-14 mb-3 mt-2">
                  <i className="mdi mdi-map-marker-outline me-1" /> Address
                </h5>
                <div className="row">
                  <div className="col-md-12">
                    <FormField label="Address Line" htmlFor="sa-address" required>
                      <MaxLengthInput id="sa-address" maxLength={190} threshold={20} placeholder="123 Main St" value={addressLine ?? ""} onChange={(e) => setAddressLine(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="City" htmlFor="sa-city" required>
                      <input id="sa-city" className="form-control" placeholder="Dholpur" value={city ?? ""} onChange={(e) => setCity(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="State" htmlFor="sa-state" required>
                      <input id="sa-state" className="form-control" placeholder="Rajasthan" value={state ?? ""} onChange={(e) => setState(e.target.value)} />
                    </FormField>
                  </div>
                  <div className="col-md-4">
                    <FormField label="Pin Code" htmlFor="sa-pin" required>
                      <input
                        id="sa-pin"
                        className="form-control"
                        inputMode="numeric"
                        maxLength={6}
                        placeholder="328001"
                        value={pinCode ?? ""}
                        onChange={(e) => setPinCode(e.target.value.replace(/\D/g, ""))}
                      />
                    </FormField>
                  </div>
                </div>

                <div className="d-flex flex-wrap gap-2 justify-content-end mt-2">
                  <button type="submit" className="btn btn-primary waves-effect waves-light">
                    <i className="bx bx-user-plus me-1" /> Onboard Sub Admin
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
            entity="sub-admins"
            endpoint="/api/admin/import-sub-admins"
            codeLabel="Zones"
            columns={[
              { header: "Name", required: true, example: "Ramesh Kumar" },
              { header: "Nick Name", required: true, example: "Ramesh" },
              { header: "Email", required: true, example: "subadmin@example.com", hint: "Required, unique" },
              { header: "Phone Number", required: true, example: "9876543210", hint: "Required, 10 digits (optionally +91 first)" },
              { header: "Zones", required: true, example: "1, 2", hint: "Required, at least one zone from Manage Zones; separate several with commas" },
              { header: "Address Line", required: true, example: "Main Road" },
              { header: "City", required: true, example: "Dholpur" },
              { header: "State", required: true, example: "Rajasthan" },
              { header: "Pincode", required: true, example: "328001", hint: "Required, 6 digits" },
            ]}
          />
        </div>
      </div>
    </>
  );
};

export default OnboardSubAdmin;
