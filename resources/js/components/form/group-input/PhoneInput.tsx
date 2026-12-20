import { useState } from "react";

interface CountryCode {
  code: string;
  label: string;
}

interface PhoneInputProps {
  countries: CountryCode[];
  placeholder?: string;
  onChange?: (phoneNumber: string) => void;
  selectPosition?: "start" | "end";
  invalid?: boolean;
}

/**
 * Phone number with a country-code selector (Skote input-group). The value
 * passed to onChange is the full number including the dialling code, as
 * before ("+91…").
 */
const PhoneInput: React.FC<PhoneInputProps> = ({ countries, placeholder = "10-digit mobile number", onChange, selectPosition = "start", invalid }) => {
  const [selectedCountry, setSelectedCountry] = useState<string>("IN");
  const [phoneNumber, setPhoneNumber] = useState<string>("+91");
  const codes: Record<string, string> = countries.reduce((acc, { code, label }) => ({ ...acc, [code]: label }), {});

  const select = (
    <select
      className="form-select df-phone-country"
      value={selectedCountry}
      onChange={(e) => {
        setSelectedCountry(e.target.value);
        setPhoneNumber(codes[e.target.value]);
        onChange?.(codes[e.target.value]);
      }}
      aria-label="Country code"
    >
      {countries.map((c) => (
        <option key={c.code} value={c.code}>
          {c.code} {c.label}
        </option>
      ))}
    </select>
  );

  return (
    <div className="input-group">
      {selectPosition === "start" && select}
      <input
        type="tel"
        className={`form-control ${invalid ? "is-invalid" : ""}`}
        value={phoneNumber}
        placeholder={placeholder}
        onChange={(e) => {
          setPhoneNumber(e.target.value);
          onChange?.(e.target.value);
        }}
      />
      {selectPosition === "end" && select}
    </div>
  );
};

export default PhoneInput;
