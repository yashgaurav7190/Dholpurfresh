import type React from "react";
import type { FC } from "react";

interface InputProps {
  type?: "text" | "number" | "email" | "password" | "date" | "time" | string;
  id?: string;
  name?: string;
  placeholder?: string;
  value?: string | number;
  onChange?: (e: React.ChangeEvent<HTMLInputElement>) => void;
  className?: string;
  min?: string;
  max?: string;
  step?: number;
  disabled?: boolean;
  success?: boolean;
  error?: boolean;
  hint?: string;
}

const Input: FC<InputProps> = ({
  type = "text",
  id,
  name,
  placeholder,
  value,
  onChange,
  className = "",
  min,
  max,
  step,
  disabled = false,
  success = false,
  error = false,
  hint,
}) => {
  // Skote form-control; validation state uses Bootstrap's is-valid/is-invalid.
  const stateClass = error ? "is-invalid" : success ? "is-valid" : "";
  const inputClasses = `form-control ${stateClass} ${className}`;

  return (
    <div className="position-relative">
      <input
        type={type}
        id={id}
        name={name}
        placeholder={placeholder}
        value={value}
        onChange={onChange}
        min={min}
        max={max}
        step={step}
        disabled={disabled}
        className={inputClasses}
        onWheel={(e) => (e.target as HTMLInputElement).blur()}
      />

      {hint && (
        <p
          className={`mt-1 mb-0 font-size-12 ${error ? "text-danger" : success ? "text-success" : "text-muted"}`}
        >
          {hint}
        </p>
      )}
    </div>
  );
};

export default Input;
